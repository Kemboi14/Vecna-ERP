<?php

namespace Modules\Core\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;
use Modules\Core\Payments\BillingManager;
use Modules\Core\Payments\Daraja;
use Modules\Core\Services\UsageTrackingService;

/**
 * The workspace's Vecna subscription: plan, status, usage and payments.
 * Always reachable (also while read-only) so that owners can pay.
 */
class Subscription extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 9;

    protected static ?string $title = 'Subscription & billing';

    protected static string $view = 'core::filament.pages.subscription';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isOwner() || $user->can('settings.manage'));
    }

    public function getViewData(): array
    {
        /** @var Tenant $tenant */
        $tenant = tenant();

        return [
            'tenant' => $tenant,
            'plan' => $tenant->plan,
            'plans' => SubscriptionPlan::query()->active()->ordered()->get(),
            'usage' => app(UsageTrackingService::class)->summary(),
            'payments' => SubscriptionPayment::query()->where('tenant_id', $tenant->id)->latest()->limit(12)->get(),
            'limitLabels' => config('vecna.plan_limits'),
        ];
    }

    protected function getHeaderActions(): array
    {
        $planOptions = fn () => SubscriptionPlan::query()->active()->ordered()->get()
            ->mapWithKeys(fn (SubscriptionPlan $p) => [$p->id => "{$p->name} — KES " . number_format((float) $p->price, 0) . ' / month']);

        return [
            Action::make('payMpesa')
                ->label('Pay with M-Pesa')
                ->icon('heroicon-o-device-phone-mobile')
                ->color('success')
                ->form([
                    Forms\Components\Select::make('plan_id')->label('Plan')->options($planOptions)
                        ->default(fn () => tenant('plan_id'))->required(),
                    Forms\Components\TextInput::make('phone')->label('M-Pesa phone number')->tel()->required()
                        ->default(fn () => auth()->user()?->phone)
                        ->rule(fn () => function ($attribute, $value, $fail) {
                            try {
                                Daraja::normalizePhone((string) $value);
                            } catch (\Throwable) {
                                $fail('Enter a valid Safaricom number, e.g. 0712 345 678.');
                            }
                        }),
                ])
                ->modalDescription('You will receive an M-Pesa prompt on your phone. Enter your PIN to complete payment.')
                ->action(function (array $data) {
                    $this->charge('mpesa', (int) $data['plan_id'], ['phone' => $data['phone']]);
                }),
            Action::make('payCard')
                ->label('Pay by card')
                ->icon('heroicon-o-credit-card')
                ->color('gray')
                ->visible(fn () => filled(config('services.stripe.secret')))
                ->form([
                    Forms\Components\Select::make('plan_id')->label('Plan')->options($planOptions)
                        ->default(fn () => tenant('plan_id'))->required(),
                ])
                ->action(function (array $data) {
                    $payment = $this->charge('stripe', (int) $data['plan_id'], [
                        'email' => auth()->user()?->email,
                        'success_url' => static::getUrl(['paid' => 1]),
                        'cancel_url' => static::getUrl(),
                    ]);

                    if ($payment && ($url = $payment->payload['checkout_url'] ?? null)) {
                        $this->redirect($url);
                    }
                }),
        ];
    }

    protected function charge(string $provider, int $planId, array $options): ?SubscriptionPayment
    {
        $plan = SubscriptionPlan::query()->active()->find($planId);

        if (! $plan) {
            Notification::make()->danger()->title('That plan is not available.')->send();

            return null;
        }

        try {
            $payment = app(BillingManager::class)->provider($provider)->charge(tenant(), $plan, $options);
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->danger()->title('Payment could not be started')
                ->body('The payment service did not respond. Please try again in a moment.')->send();

            return null;
        }

        if ($provider === 'mpesa') {
            Notification::make()->success()->title('Check your phone')
                ->body('Approve the M-Pesa prompt. Your subscription updates automatically once payment is confirmed.')
                ->persistent()->send();
        }

        return $payment;
    }
}

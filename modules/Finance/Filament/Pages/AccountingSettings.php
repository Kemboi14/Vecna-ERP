<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Core\Models\Setting;
use Modules\Core\Services\Settings;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\MpesaReconciliationService;

class AccountingSettings extends Page
{
    use ChecksPageAccess;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Accounting';
    protected static ?int $navigationSort = 20;
    protected static ?string $title = 'Accounting settings';
    protected static string $view = 'finance::filament.pages.accounting-settings';

    public ?array $data = [];

    protected static function requiredPermission(): string
    {
        return 'settings.manage';
    }

    public function mount(): void
    {
        $s = app(Settings::class);

        $this->form->fill([
            'vat_registered' => (bool) $s->get('company.vat_registered', true),
            'prices_include_vat' => (bool) $s->get('finance.prices_include_vat', true),
            'fiscal_year_start_month' => (int) $s->get('finance.fiscal_year_start_month', 1),
            'books_locked_until' => $s->get('finance.books_locked_until'),
            'mpesa_environment' => $s->get('mpesa.environment', 'sandbox'),
            'mpesa_shortcode_type' => $s->get('mpesa.shortcode_type', 'paybill'),
            'mpesa_shortcode' => $s->get('mpesa.shortcode'),
            'mpesa_consumer_key' => $s->get('mpesa.consumer_key'),
            'mpesa_consumer_secret' => null,
            'mpesa_passkey' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        $s = app(Settings::class);

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('VAT')->columns(2)->schema([
                Forms\Components\Toggle::make('vat_registered')->label('Registered for VAT with KRA')
                    ->helperText('Registration is compulsory once taxable turnover exceeds KES 5 million a year.'),
                Forms\Components\Toggle::make('prices_include_vat')->label('Selling prices include VAT by default'),
            ]),
            Forms\Components\Section::make('Books')->columns(2)->schema([
                Forms\Components\Select::make('fiscal_year_start_month')->label('Financial year starts in')->required()
                    ->options(collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(2000, $m, 1)->format('F')])),
                Forms\Components\DatePicker::make('books_locked_until')->label('Books locked up to and including')->native(false)->displayFormat('d M Y')
                    ->maxDate(today())
                    ->helperText('Nothing can be posted on or before this date. Set it after closing a month or filing a VAT return.'),
            ]),
            Forms\Components\Section::make('M-Pesa (Daraja) credentials')->columns(2)
                ->description('Your own paybill or till, used to receive customer payments. Secrets are stored encrypted.')
                ->schema([
                    Forms\Components\Select::make('mpesa_environment')->label('Environment')->options(['sandbox' => 'Sandbox (testing)', 'production' => 'Production'])->required(),
                    Forms\Components\Select::make('mpesa_shortcode_type')->label('Shortcode type')->options(['paybill' => 'Paybill', 'till' => 'Till (Buy Goods)'])->required(),
                    Forms\Components\TextInput::make('mpesa_shortcode')->label('Shortcode')->maxLength(20)->regex('/^\d{5,8}$/'),
                    Forms\Components\TextInput::make('mpesa_consumer_key')->label('Consumer key')->maxLength(255),
                    Forms\Components\TextInput::make('mpesa_consumer_secret')->label('Consumer secret')->password()->revealable()->maxLength(255)
                        ->placeholder(fn () => filled($s->get('mpesa.consumer_secret')) ? '•••••••• (saved — leave blank to keep)' : null),
                    Forms\Components\TextInput::make('mpesa_passkey')->label('Lipa na M-Pesa passkey')->password()->revealable()->maxLength(255)
                        ->placeholder(fn () => filled($s->get('mpesa.passkey')) ? '•••••••• (saved — leave blank to keep)' : null),
                    Forms\Components\Placeholder::make('c2b_urls')->label('C2B callback URLs')->columnSpanFull()
                        ->content(function () use ($s) {
                            if (blank($s->get('mpesa.c2b_token'))) {
                                return 'No C2B token yet: use "Generate C2B token".';
                            }

                            $urls = app(MpesaReconciliationService::class)->c2bUrls();

                            return "Confirmation: {$urls['confirmation']}  ·  Validation: {$urls['validation']}";
                        }),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $settings = app(Settings::class);
        $oldLock = $settings->booksLockedUntil();
        $newLock = $data['books_locked_until'] ? Carbon::parse($data['books_locked_until'])->toDateString() : null;

        $settings->setMany([
            'company.vat_registered' => (bool) $data['vat_registered'],
            'finance.prices_include_vat' => (bool) $data['prices_include_vat'],
            'finance.fiscal_year_start_month' => (int) $data['fiscal_year_start_month'],
            'finance.books_locked_until' => $newLock,
            'mpesa.environment' => $data['mpesa_environment'],
            'mpesa.shortcode_type' => $data['mpesa_shortcode_type'],
            'mpesa.shortcode' => $data['mpesa_shortcode'] ?: null,
            'mpesa.consumer_key' => $data['mpesa_consumer_key'] ?: null,
        ]);

        foreach (['mpesa_consumer_secret' => 'mpesa.consumer_secret', 'mpesa_passkey' => 'mpesa.passkey'] as $field => $key) {
            if (filled($data[$field] ?? null)) {
                $settings->set($key, $data[$field]);
            }
        }

        if ($oldLock !== $newLock && ($row = Setting::query()->where('key', 'finance.books_locked_until')->first())) {
            app(AuditService::class)->record($row, $newLock && (! $oldLock || $newLock > $oldLock) ? 'books_locked' : 'books_reopened',
                'Books lock changed from ' . ($oldLock ?: 'none') . ' to ' . ($newLock ?: 'none'), ['value' => $oldLock], ['value' => $newLock]);
        }

        $this->mount();
        Notification::make()->success()->title('Accounting settings saved')->send();
    }

    protected function getHeaderActions(): array
    {
        $hasToken = fn () => filled(app(Settings::class)->get('mpesa.c2b_token'));

        return [
            Action::make('token')
                ->label(fn () => $hasToken() ? 'Rotate C2B token' : 'Generate C2B token')
                ->icon('heroicon-o-key')->color('gray')
                ->requiresConfirmation()
                ->modalDescription(fn () => $hasToken()
                    ? 'The current callback URLs stop working immediately. Register the new URLs with Safaricom afterwards.'
                    : 'Creates the secret token used in your M-Pesa callback URLs.')
                ->action(function () {
                    app(MpesaReconciliationService::class)->c2bToken(rotate: true);
                    Notification::make()->success()->title('New C2B token generated')->body('Now register the C2B URLs with Safaricom.')->send();
                }),
            Action::make('registerUrls')->label('Register C2B URLs')->icon('heroicon-o-link')
                ->visible($hasToken)
                ->requiresConfirmation()
                ->action(function () {
                    try {
                        $response = app(MpesaReconciliationService::class)->registerC2bUrls();
                        Notification::make()->success()->title('C2B URLs registered')->body($response['ResponseDescription'] ?? null)->send();
                    } catch (AccountingException $e) {
                        Notification::make()->danger()->title('Registration failed')->body($e->getMessage())->send();
                    }
                }),
        ];
    }
}

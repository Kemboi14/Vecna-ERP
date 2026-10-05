<?php

namespace Modules\Finance\Filament\Resources;

use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Resources\MpesaTransactionResource\Pages;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Services\MpesaReconciliationService;

/**
 * Customer M-Pesa payments received on the paybill / till (C2B), to be applied to customers.
 */
class MpesaTransactionResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = MpesaTransaction::class;
    protected static ?string $navigationIcon = 'heroicon-o-device-phone-mobile';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'M-Pesa payments';
    protected static ?string $modelLabel = 'M-Pesa payment';
    protected static ?int $navigationSort = 52;

    public const STATUS_COLOURS = ['unmatched' => 'warning', 'matched' => 'success', 'ignored' => 'gray'];

    protected static function module(): string
    {
        return 'finance';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = MpesaTransaction::query()->unmatched()->count();
        } catch (\Throwable) {
            return null;
        }

        return $count ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        $service = fn () => app(MpesaReconciliationService::class);

        return $table
            ->defaultSort('transaction_time', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('transaction_time')->label('Received')->dateTime('d M Y H:i', 'Africa/Nairobi')->sortable(),
                Tables\Columns\TextColumn::make('trans_id')->label('M-Pesa code')->searchable()->copyable(),
                Tables\Columns\TextColumn::make('payer_name')->label('Paid by')->searchable()->description(fn (MpesaTransaction $r) => $r->msisdn),
                Tables\Columns\TextColumn::make('bill_ref_number')->label('Account no.')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('amount')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\TextColumn::make('suggestion')->label('Suggested customer')
                    ->state(fn (MpesaTransaction $r) => $r->status === MpesaTransaction::STATUS_UNMATCHED ? $service()->suggest($r)['customer']?->name : null)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => static::STATUS_COLOURS[$state] ?? 'gray'),
                Tables\Columns\TextColumn::make('notes')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['unmatched' => 'Unmatched', 'matched' => 'Matched', 'ignored' => 'Ignored'])->default('unmatched'),
                Tables\Filters\SelectFilter::make('source')->options(['c2b' => 'Paybill / till (C2B)', 'stk' => 'STK push', 'manual' => 'Manual']),
            ])
            ->actions([
                Tables\Actions\Action::make('apply')->label('Apply to customer')->icon('heroicon-o-user-plus')->color('success')
                    ->visible(fn (MpesaTransaction $r) => $r->status === MpesaTransaction::STATUS_UNMATCHED && (bool) auth()->user()?->can('finance.manage'))
                    ->modalDescription(fn (MpesaTransaction $r) => sprintf('%s · %s from %s. A customer receipt (method M-Pesa, reference %s) will be recorded.',
                        $r->trans_id, Money::format($r->amount), $r->payer_name ?: $r->msisdn, $r->trans_id))
                    ->form(function (MpesaTransaction $record) use ($service) {
                        $suggestion = $service()->suggest($record);

                        return [
                            Forms\Components\Placeholder::make('why')->label('Suggestion')->content($suggestion['reason'] ?? 'No match found from the account number or phone.'),
                            Forms\Components\Select::make('customer_id')->label('Customer')->required()->searchable()
                                ->default($suggestion['customer']?->id)
                                ->getSearchResultsUsing(fn (string $search) => Customer::query()
                                    ->where(fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                                    ->limit(50)->pluck('name', 'id'))
                                ->getOptionLabelUsing(fn ($value) => Customer::query()->find($value)?->name),
                            Forms\Components\Hidden::make('invoice_id')->default($suggestion['invoice']?->getKey()),
                            Forms\Components\Placeholder::make('invoice')->label('Allocate to invoice')
                                ->content($suggestion['invoice']?->number ?? 'Unallocated (on account)'),
                            Forms\Components\Textarea::make('notes')->rows(2),
                        ];
                    })
                    ->action(function (MpesaTransaction $record, array $data) {
                        try {
                            $invoice = null;

                            if (! empty($data['invoice_id']) && class_exists(MpesaReconciliationService::INVOICE_MODEL)) {
                                $invoice = (MpesaReconciliationService::INVOICE_MODEL)::query()->find($data['invoice_id']);
                            }

                            $receipt = app(MpesaReconciliationService::class)->applyToCustomer($record, Customer::query()->findOrFail($data['customer_id']), $invoice, $data['notes'] ?? null);
                            Notification::make()->success()->title('Receipt ' . ($receipt->number ?? '') . ' recorded')->send();
                        } catch (AccountingException $e) {
                            Notification::make()->danger()->title('Could not apply the payment')->body($e->getMessage())->send();
                        }
                    }),
                Tables\Actions\Action::make('ignore')->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (MpesaTransaction $r) => $r->status === MpesaTransaction::STATUS_UNMATCHED && (bool) auth()->user()?->can('finance.manage'))
                    ->form([Forms\Components\Textarea::make('note')->label('Why is this not a customer payment?')->required()->maxLength(500)])
                    ->action(function (MpesaTransaction $record, array $data) {
                        try {
                            app(MpesaReconciliationService::class)->ignore($record, $data['note']);
                            Notification::make()->success()->title('Payment set aside')->send();
                        } catch (AccountingException $e) {
                            Notification::make()->danger()->title('Action failed')->body($e->getMessage())->send();
                        }
                    }),
                Tables\Actions\Action::make('restore')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (MpesaTransaction $r) => $r->status === MpesaTransaction::STATUS_IGNORED && (bool) auth()->user()?->can('finance.manage'))
                    ->requiresConfirmation()
                    ->action(fn (MpesaTransaction $record) => app(MpesaReconciliationService::class)->restore($record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListMpesaTransactions::route('/')];
    }
}

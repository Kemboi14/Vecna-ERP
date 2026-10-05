<?php

namespace Modules\Finance\Filament\Resources\MpesaTransactionResource\Pages;

use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Pages\AccountingSettings;
use Modules\Finance\Filament\Resources\MpesaTransactionResource;
use Modules\Finance\Services\MpesaReconciliationService;

class ListMpesaTransactions extends ListRecords
{
    protected static string $resource = MpesaTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('registerUrls')->label('Register C2B URLs')->icon('heroicon-o-link')->color('gray')
                ->visible(fn () => (bool) auth()->user()?->can('settings.manage'))
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Safaricom will send paybill/till payments to: ' . app(MpesaReconciliationService::class)->c2bUrls()['confirmation'])
                ->action(function () {
                    try {
                        app(MpesaReconciliationService::class)->registerC2bUrls();
                        Notification::make()->success()->title('C2B URLs registered with Safaricom')->send();
                    } catch (AccountingException $e) {
                        Notification::make()->danger()->title('Registration failed')->body($e->getMessage())->send();
                    }
                }),
            Actions\Action::make('settings')->label('M-Pesa settings')->icon('heroicon-o-cog-6-tooth')->color('gray')
                ->url(fn () => AccountingSettings::getUrl())
                ->visible(fn () => AccountingSettings::canAccess()),
        ];
    }
}

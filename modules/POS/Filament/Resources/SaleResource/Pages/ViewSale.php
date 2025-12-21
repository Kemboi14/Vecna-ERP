<?php

namespace Modules\POS\Filament\Resources\SaleResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Modules\POS\Filament\Resources\SaleResource;

class ViewSale extends ViewRecord
{
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('print_receipt')
                ->label('Print Receipt')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->url(fn (): string => route('pos.receipt', $this->record))
                ->openUrlInNewTab(),

            Actions\Action::make('refund')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('Refund Sale')
                ->modalDescription('Are you sure you want to refund this sale? Stock will be restored.')
                ->visible(fn (): bool => $this->record->payment_status === 'paid')
                ->action(function () {
                    $this->record->update(['payment_status' => 'refunded']);
                    
                    // Restore stock
                    foreach ($this->record->items as $item) {
                        $stock = \Modules\Inventory\Models\Stock::where('product_id', $item->product_id)
                            ->where('location_id', $this->record->location_id)
                            ->first();
                        
                        if ($stock) {
                            $stock->increment('quantity', $item->quantity);
                        }
                    }
                })
                ->successNotificationTitle('Sale refunded successfully')
                ->after(fn () => $this->redirect(route('filament.app.resources.sales.index'))),

            Actions\DeleteAction::make()
                ->visible(fn (): bool => auth()->user()->hasRole('Super Admin')),
        ];
    }
}

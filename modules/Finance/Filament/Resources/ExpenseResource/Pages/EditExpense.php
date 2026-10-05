<?php

namespace Modules\Finance\Filament\Resources\ExpenseResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Resources\ExpenseResource;
use Modules\Finance\Services\ExpenseService;

class EditExpense extends EditRecord
{
    protected static string $resource = ExpenseResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['amount'] = ($data['amounts_include_vat'] ?? true) ? $data['total_amount'] : $data['net_amount'];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $data['payee_kra_pin'] = filled($data['payee_kra_pin'] ?? null) ? strtoupper($data['payee_kra_pin']) : null;

        try {
            return app(ExpenseService::class)->update($record, $data);
        } catch (AccountingException $e) {
            Notification::make()->danger()->title('Expense not saved')->body($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getHeaderActions(): array
    {
        return ExpenseResource::workflowActions(\Filament\Actions\Action::class);
    }

    protected function getRedirectUrl(): string
    {
        return ExpenseResource::getUrl('view', ['record' => $this->record]);
    }
}

<?php

namespace Modules\Finance\Filament\Resources\ExpenseResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Resources\ExpenseResource;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\ExpenseService;

class CreateExpense extends CreateRecord
{
    protected static string $resource = ExpenseResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $payNow = (bool) ($data['pay_now'] ?? false) && auth()->user()?->can('finance.approve');
        $accountId = $data['paid_from_account_id'] ?? null;
        $reference = $data['payment_reference'] ?? null;
        unset($data['pay_now'], $data['paid_from_account_id'], $data['payment_reference']);
        $data['payee_kra_pin'] = filled($data['payee_kra_pin'] ?? null) ? strtoupper($data['payee_kra_pin']) : null;

        try {
            return DB::transaction(function () use ($data, $payNow, $accountId, $reference) {
                $service = app(ExpenseService::class);
                $expense = $service->create($data);

                if ($payNow) {
                    $account = Account::query()->findOrFail($accountId);
                    $service->recordPaid($expense, $account, $reference, ExpenseResource::methodFor($account));
                }

                return $expense->refresh();
            });
        } catch (AccountingException $e) {
            Notification::make()->danger()->title('Expense not saved')->body($e->getMessage())->persistent()->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return ExpenseResource::getUrl('view', ['record' => $this->record]);
    }
}

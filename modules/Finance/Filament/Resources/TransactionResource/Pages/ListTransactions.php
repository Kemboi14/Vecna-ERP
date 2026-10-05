<?php

namespace Modules\Finance\Filament\Resources\TransactionResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Pages\BankReconciliation;
use Modules\Finance\Filament\Resources\TransactionResource;
use Modules\Finance\Models\Account;
use Modules\Finance\Services\BankReconciliationService;

class ListTransactions extends ListRecords
{
    protected static string $resource = TransactionResource::class;

    protected function getHeaderActions(): array
    {
        $accounts = fn () => Account::query()->cashAccounts()->orderBy('code')->pluck('name', 'id');
        $defaultAccount = fn () => Account::query()->where('system_key', 'bank')->value('id');
        $canManage = fn () => (bool) auth()->user()?->can('finance.manage');

        return [
            Actions\Action::make('import')->label('Import statement')->icon('heroicon-o-arrow-up-tray')
                ->visible($canManage)
                ->modalDescription('CSV with columns: date, description, reference, money in, money out (and optionally balance). Common bank and M-Pesa headings are recognised; lines already imported are skipped.')
                ->form([
                    Forms\Components\Select::make('account_id')->label('Account')->options($accounts)->default($defaultAccount)->required(),
                    Forms\Components\FileUpload::make('file')->label('Statement CSV')->disk('local')->directory('statement-imports')->visibility('private')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'])->maxSize(5120)->required(),
                    Forms\Components\Select::make('date_format')->label('Date format')->default('auto')->required()->options([
                        'auto' => 'Detect (day first, e.g. 31/01/2026)', 'd/m/Y' => 'DD/MM/YYYY', 'Y-m-d' => 'YYYY-MM-DD', 'm/d/Y' => 'MM/DD/YYYY', 'd-M-Y' => 'DD-Mon-YYYY',
                    ]),
                ])
                ->action(function (array $data) {
                    $disk = Storage::disk('local');

                    try {
                        $result = app(BankReconciliationService::class)->import(Account::query()->findOrFail($data['account_id']), (string) $disk->get($data['file']), $data['date_format']);
                        $note = Notification::make()->title("Imported {$result['imported']} line(s), skipped {$result['skipped']}");
                        $result['errors'] ? $note->warning()->body(implode("\n", array_slice($result['errors'], 0, 10)))->persistent() : $note->success();
                        $note->send();
                    } catch (AccountingException $e) {
                        Notification::make()->danger()->title('Import failed')->body($e->getMessage())->send();
                    } finally {
                        $disk->delete($data['file']);
                    }
                }),
            Actions\Action::make('autoMatch')->label('Auto-match')->icon('heroicon-o-sparkles')->color('gray')
                ->visible($canManage)
                ->form([
                    Forms\Components\Select::make('account_id')->label('Account')->options($accounts)->default($defaultAccount)->required(),
                    Forms\Components\TextInput::make('days')->label('Date window (± days)')->numeric()->minValue(0)->maxValue(31)->default(3)->required(),
                ])
                ->action(function (array $data) {
                    $count = app(BankReconciliationService::class)->autoMatch(Account::query()->findOrFail($data['account_id']), (int) $data['days']);
                    Notification::make()->success()->title("{$count} statement line(s) matched")->send();
                }),
            Actions\Action::make('reconciliation')->label('Reconciliation summary')->icon('heroicon-o-check-circle')->color('gray')
                ->url(BankReconciliation::getUrl()),
        ];
    }
}

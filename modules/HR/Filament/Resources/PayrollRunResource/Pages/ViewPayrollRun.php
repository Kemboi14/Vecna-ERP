<?php

namespace Modules\HR\Filament\Resources\PayrollRunResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Account;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Filament\Resources\PayrollRunResource;
use Modules\HR\Models\PayrollRun;
use Modules\HR\Services\PayrollService;
use Modules\HR\Services\StatutoryReportService;

class ViewPayrollRun extends ViewRecord
{
    protected static string $resource = PayrollRunResource::class;

    protected function attempt(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->success()->title($success)->send();
            $this->record->refresh();
            $this->dispatch('$refresh');
        } catch (HRException|AccountingException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        $can = fn () => (bool) auth()->user()?->can('payroll.process');
        $status = fn (string ...$statuses) => fn () => $can() && in_array($this->record->status, $statuses, true);

        return [
            Actions\Action::make('recalculate')->icon('heroicon-o-arrow-path')->color('gray')
                ->visible($status(PayrollRun::STATUS_DRAFT))
                ->requiresConfirmation()
                ->modalDescription('All payslips are rebuilt from current employee, allowance and deduction records.')
                ->action(fn () => $this->attempt(fn () => app(PayrollService::class)->recalculate($this->record), 'Payroll recalculated')),

            Actions\Action::make('approve')->icon('heroicon-o-check-badge')->color('success')
                ->visible($status(PayrollRun::STATUS_DRAFT))
                ->requiresConfirmation()
                ->modalHeading('Approve and post payroll')
                ->modalDescription('Posts salaries, employer contributions and statutory liabilities to the general ledger. Payslips can no longer be changed; corrections require voiding the run.')
                ->action(fn () => $this->attempt(fn () => app(PayrollService::class)->approve($this->record), 'Payroll approved and posted')),

            Actions\Action::make('markPaid')->label('Mark paid')->icon('heroicon-o-banknotes')->color('primary')
                ->visible($status(PayrollRun::STATUS_APPROVED))
                ->form([
                    Forms\Components\Select::make('account_id')->label('Paid from')->required()
                        ->options(fn () => Account::query()->cashAccounts()->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]))
                        ->default(fn () => Account::query()->where('system_key', 'bank')->value('id')),
                    Forms\Components\DatePicker::make('date')->label('Payment date')->required()->native(false)->displayFormat('d M Y')
                        ->default(fn () => $this->record->pay_date),
                    Forms\Components\TextInput::make('reference')->label('Bank / M-Pesa batch reference')->maxLength(255),
                ])
                ->action(fn (array $data) => $this->attempt(
                    fn () => app(PayrollService::class)->markPaid($this->record, (int) $data['account_id'], $data['date'], $data['reference'] ?? null),
                    'Net salaries recorded as paid',
                )),

            Actions\Action::make('void')->icon('heroicon-o-no-symbol')->color('danger')
                ->visible($status(PayrollRun::STATUS_DRAFT, PayrollRun::STATUS_APPROVED, PayrollRun::STATUS_PAID))
                ->requiresConfirmation()
                ->modalDescription('Every journal posted by this payroll is reversed. A new run can then be created for the month.')
                ->form([Forms\Components\TextInput::make('reason')->required()->maxLength(255)])
                ->action(fn (array $data) => $this->attempt(fn () => app(PayrollService::class)->void($this->record, $data['reason']), 'Payroll voided')),

            Actions\ActionGroup::make([
                Actions\Action::make('payslips')->label('All payslips (PDF)')->icon('heroicon-o-document-arrow-down')
                    ->url(fn () => route('hr.payroll-runs.payslips', $this->record), shouldOpenInNewTab: true),
                ...collect(StatutoryReportService::REPORTS)->map(fn ($label, $key) => Actions\Action::make("report_{$key}")
                    ->label("{$label} (CSV)")->icon('heroicon-o-table-cells')
                    ->url(fn () => route('hr.payroll-runs.report', ['run' => $this->record, 'report' => $key]))
                )->values()->all(),
            ])->label('Downloads')->icon('heroicon-o-arrow-down-tray')->button()->color('gray')
                ->visible(fn () => $can() && $this->record->status !== PayrollRun::STATUS_VOID),
        ];
    }
}

<?php

namespace Modules\HR\Filament\Resources\PayrollRunResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\Core\Services\Settings;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Filament\Resources\PayrollRunResource;
use Modules\HR\Services\PayrollService;

class ListPayrollRuns extends ListRecords
{
    protected static string $resource = PayrollRunResource::class;

    protected function getHeaderActions(): array
    {
        $months = collect(range(-12, 2))
            ->mapWithKeys(fn ($offset) => [now()->startOfMonth()->addMonths($offset)->format('Y-m') => now()->startOfMonth()->addMonths($offset)->format('F Y')])
            ->reverse()->all();

        return [
            Actions\Action::make('create')
                ->label('New payroll run')->icon('heroicon-o-plus')
                ->visible(fn () => auth()->user()?->can('payroll.process'))
                ->modalDescription('Payslips are calculated for every employee in service during the month using the statutory rates in force for that month.')
                ->form([
                    Forms\Components\Select::make('period')->options($months)->default(now()->format('Y-m'))->required(),
                    Forms\Components\DatePicker::make('pay_date')->native(false)->displayFormat('d M Y')
                        ->helperText('Defaults to day ' . app(Settings::class)->get('payroll.pay_day', 28) . ' of the month (setting payroll.pay_day).'),
                    Forms\Components\Textarea::make('notes')->rows(2),
                ])
                ->action(function (array $data) {
                    try {
                        $run = app(PayrollService::class)->createRun($data['period'], $data['pay_date'] ?? null, $data['notes'] ?? null);
                        Notification::make()->success()->title("Payroll {$run->number} created")->body("{$run->employee_count} payslips calculated.")->send();
                        $this->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                    } catch (HRException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
        ];
    }
}

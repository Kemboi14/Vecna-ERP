<?php

namespace Modules\HR\Filament\Resources\EmployeeResource\Pages;

use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Filament\Resources\EmployeeResource;
use Modules\HR\Models\Employee;
use Modules\HR\Services\EmployeeService;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('terminate')
                ->label('Terminate')->icon('heroicon-o-user-minus')->color('danger')
                ->visible(fn (Employee $record) => $record->status !== Employee::STATUS_TERMINATED && auth()->user()?->can('hr.manage'))
                ->requiresConfirmation()
                ->modalDescription('The employee will be paid pro-rata up to the termination date in that month\'s payroll and excluded afterwards.')
                ->form([
                    Forms\Components\DatePicker::make('date')->label('Last day of employment')->required()->default(today())->native(false)->displayFormat('d M Y'),
                    Forms\Components\Select::make('reason')->options(Employee::TERMINATION_REASONS)->required(),
                ])
                ->action(function (Employee $record, array $data) {
                    try {
                        app(EmployeeService::class)->terminate($record, $data['date'], $data['reason']);
                        Notification::make()->success()->title("{$record->full_name} terminated")->send();
                        $this->refreshFormData(['status']);
                    } catch (HRException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
            Actions\DeleteAction::make()->action(function (Employee $record) {
                try {
                    $record->delete();
                    Notification::make()->success()->title('Employee deleted')->send();
                    $this->redirect(EmployeeResource::getUrl('index'));
                } catch (HRException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                }
            }),
        ];
    }
}

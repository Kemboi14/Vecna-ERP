<?php

namespace Modules\HR\Filament\Resources\LeaveRequestResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Filament\Resources\LeaveRequestResource;
use Modules\HR\Models\Employee;
use Modules\HR\Models\LeaveType;
use Modules\HR\Services\LeaveService;

class CreateLeaveRequest extends CreateRecord
{
    protected static string $resource = LeaveRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(LeaveService::class)->request(
                Employee::query()->findOrFail($data['employee_id']),
                LeaveType::query()->findOrFail($data['leave_type_id']),
                $data['start_date'],
                $data['end_date'],
                $data['reason'] ?? null,
            );
        } catch (HRException $e) {
            Notification::make()->danger()->title('Leave request not submitted')->body($e->getMessage())->persistent()->send();

            throw new Halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return LeaveRequestResource::getUrl('index');
    }
}

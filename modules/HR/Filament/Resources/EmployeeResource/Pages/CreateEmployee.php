<?php

namespace Modules\HR\Filament\Resources\EmployeeResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Modules\HR\Exceptions\HRException;
use Modules\HR\Filament\Resources\EmployeeResource;
use Modules\HR\Services\EmployeeService;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(EmployeeService::class)->create($data);
        } catch (HRException $e) {
            Notification::make()->danger()->title('Employee not saved')->body($e->getMessage())->persistent()->send();

            throw new Halt();
        }
    }
}

<?php

namespace Modules\Core\Filament\Resources\RoleResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Resources\RoleResource;
use Spatie\Permission\PermissionRegistrar;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (isset($data['name'])) {
            $record->update(['name' => $data['name']]);
        }

        $record->syncPermissions(RoleResource::selectedPermissions($data));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

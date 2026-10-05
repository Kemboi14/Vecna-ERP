<?php

namespace Modules\Core\Filament\Resources\UserResource\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;
use Modules\Core\Filament\Resources\UserResource;
use Modules\Core\Support\Permissions;
use Spatie\Permission\Models\Role;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected ?string $previousEmail = null;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->previousEmail = $this->getRecord()->email;
        $data['email'] = strtolower(trim($data['email']));

        return $data;
    }

    protected function beforeSave(): void
    {
        $user = $this->getRecord();
        $ownerRoleId = Role::query()->where('name', Permissions::ROLE_OWNER)->value('id');
        $keepsOwner = in_array($ownerRoleId, array_map('intval', $this->data['roles'] ?? []), true);

        if ($user->isOwner() && ! $keepsOwner && UserResource::activeOwnerCount() <= 1) {
            Notification::make()->danger()->title('The workspace needs at least one owner.')->send();

            throw ValidationException::withMessages(['data.roles' => 'Keep the Owner role on at least one active user.']);
        }

        if ($user->is(auth()->user()) && ! ($this->data['is_active'] ?? true)) {
            throw ValidationException::withMessages(['data.is_active' => 'You cannot deactivate your own account.']);
        }
    }

    protected function afterSave(): void
    {
        UserResource::syncDirectory($this->getRecord()->refresh(), $this->previousEmail);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

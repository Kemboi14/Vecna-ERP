<?php

namespace App\Filament\Resources\TenantResource\Pages;

use App\Filament\Resources\TenantResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Hash;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        $domain = $data['domain'];
        $ownerName = $data['owner_name'];
        $ownerEmail = $data['owner_email'];
        $ownerPassword = $data['owner_password'];

        unset($data['domain']);
        unset($data['owner_name'], $data['owner_email'], $data['owner_password']);

        $tenant = static::getModel()::create($data);

        $tenant->createDomain(['domain' => $domain]);

        tenancy()->initialize($tenant);
        try {
            $user = \App\Models\User::create([
                'name' => $ownerName,
                'email' => $ownerEmail,
                'password' => Hash::make($ownerPassword),
            ]);

            $user->assignRole('Tenant Owner');
        } finally {
            tenancy()->end();
        }

        return $tenant;
    }
}

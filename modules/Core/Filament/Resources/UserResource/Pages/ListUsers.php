<?php

namespace Modules\Core\Filament\Resources\UserResource\Pages;

use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Core\Filament\Resources\UserResource;
use Modules\Core\Support\Plan;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getSubheading(): ?string
    {
        $limit = Plan::limit('max_users');
        $used = User::query()->where('is_active', true)->count();

        return $limit === null || $limit < 0 ? "{$used} active users" : "{$used} of {$limit} users on your plan";
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add user')];
    }
}

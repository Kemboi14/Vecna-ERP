<?php

namespace Modules\HR\Filament\Resources\JobTitleResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Modules\HR\Filament\Resources\JobTitleResource;

class ManageJobTitles extends ManageRecords
{
    protected static string $resource = JobTitleResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}

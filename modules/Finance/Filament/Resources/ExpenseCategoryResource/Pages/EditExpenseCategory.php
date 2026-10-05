<?php

namespace Modules\Finance\Filament\Resources\ExpenseCategoryResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Modules\Finance\Filament\Resources\ExpenseCategoryResource;

class EditExpenseCategory extends EditRecord
{
    protected static string $resource = ExpenseCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()->visible(fn () => ExpenseCategoryResource::canDelete($this->record))];
    }

    protected function getRedirectUrl(): string
    {
        return ExpenseCategoryResource::getUrl('index');
    }
}

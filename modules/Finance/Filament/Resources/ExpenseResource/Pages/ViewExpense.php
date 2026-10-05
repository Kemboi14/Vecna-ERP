<?php

namespace Modules\Finance\Filament\Resources\ExpenseResource\Pages;

use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Storage;
use Modules\Finance\Filament\Resources\ExpenseResource;

class ViewExpense extends ViewRecord
{
    protected static string $resource = ExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return array_merge([
            Actions\EditAction::make()->visible(fn () => ExpenseResource::canEdit($this->record)),
            Actions\Action::make('download')->label('Attachments')->icon('heroicon-o-paper-clip')->color('gray')
                ->visible(fn () => ! empty($this->record->attachments))
                ->form([Select::make('path')->label('File')->required()
                    ->options(fn () => collect($this->record->attachments ?? [])->mapWithKeys(fn ($p) => [$p => basename($p)]))])
                ->action(function (array $data) {
                    abort_unless(in_array($data['path'], $this->record->attachments ?? [], true), 404);

                    return Storage::disk('local')->download($data['path']);
                }),
        ], ExpenseResource::workflowActions(Actions\Action::class));
    }
}

<?php

namespace Modules\HR\Filament\Resources\EmployeeResource\RelationManagers;

use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\HR\Models\LeaveBalance;
use Modules\HR\Services\LeaveService;

class LeaveBalancesRelationManager extends RelationManager
{
    protected static string $relationship = 'leaveBalances';
    protected static ?string $title = 'Leave balances';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $days = fn ($state) => rtrim(rtrim(number_format((float) $state, 2), '0'), '.');

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('year')->sortable(),
                Tables\Columns\TextColumn::make('leaveType.name')->label('Leave type'),
                Tables\Columns\TextColumn::make('entitled')->label('Entitled (year)')->formatStateUsing($days),
                Tables\Columns\TextColumn::make('carried_forward')->label('Carried fwd')->formatStateUsing($days),
                Tables\Columns\TextColumn::make('taken')->formatStateUsing($days),
                Tables\Columns\TextColumn::make('pending')->formatStateUsing($days),
                Tables\Columns\TextColumn::make('available')->label('Balance')->weight('bold')
                    ->state(fn (LeaveBalance $record) => $record->available())->formatStateUsing($days),
                Tables\Columns\TextColumn::make('accrued')->label('Available today')
                    ->state(fn (LeaveBalance $record) => $record->year === now()->year
                        ? app(LeaveService::class)->available($this->getOwnerRecord(), $record->leaveType, now())
                        : null)
                    ->formatStateUsing($days)->placeholder('—'),
            ])
            ->defaultSort('year', 'desc')
            ->headerActions([
                Tables\Actions\Action::make('refresh')->label('Refresh ' . now()->year . ' balances')->icon('heroicon-o-arrow-path')
                    ->visible(fn () => auth()->user()?->can('hr.manage'))
                    ->action(function () {
                        app(LeaveService::class)->initialiseBalances($this->getOwnerRecord(), now()->year);
                        Notification::make()->success()->title('Leave balances updated')->send();
                    }),
            ]);
    }
}

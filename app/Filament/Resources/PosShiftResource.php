<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PosShiftResource\Pages;
use Modules\POS\Models\PosShift;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Support\Enums\Alignment;
use Illuminate\Database\Eloquent\Builder;

class PosShiftResource extends Resource
{
    protected static ?string $model = PosShift::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';
    
    protected static ?string $navigationLabel = 'Shifts';
    
    protected static ?string $navigationGroup = 'POS';
    
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Shift Information')
                    ->schema([
                        Forms\Components\Select::make('user_id')
                            ->label('Cashier')
                            ->relationship('user', 'name')
                            ->required()
                            ->searchable()
                            ->preload(),
                        
                        Forms\Components\Select::make('location_id')
                            ->label('Location')
                            ->relationship('location', 'name')
                            ->required()
                            ->searchable()
                            ->preload(),
                        
                        Forms\Components\DateTimePicker::make('started_at')
                            ->label('Shift Start')
                            ->required()
                            ->default(now()),
                        
                        Forms\Components\DateTimePicker::make('ended_at')
                            ->label('Shift End')
                            ->after('started_at'),
                    ])->columns(2),
                
                Forms\Components\Section::make('Cash Management')
                    ->schema([
                        Forms\Components\TextInput::make('opening_cash')
                            ->label('Opening Cash (KES)')
                            ->numeric()
                            ->required()
                            ->default(0)
                            ->prefix('KES')
                            ->step(0.01),
                        
                        Forms\Components\TextInput::make('closing_cash')
                            ->label('Closing Cash (KES)')
                            ->numeric()
                            ->prefix('KES')
                            ->step(0.01)
                            ->disabled(fn (string $operation): bool => $operation === 'create'),
                        
                        Forms\Components\TextInput::make('expected_cash')
                            ->label('Expected Cash (KES)')
                            ->numeric()
                            ->prefix('KES')
                            ->disabled(),
                        
                        Forms\Components\TextInput::make('cash_difference')
                            ->label('Cash Difference (KES)')
                            ->numeric()
                            ->prefix('KES')
                            ->disabled(),
                    ])->columns(2),
                
                Forms\Components\Section::make('Shift Summary')
                    ->schema([
                        Forms\Components\TextInput::make('total_sales')
                            ->label('Total Sales (KES)')
                            ->numeric()
                            ->prefix('KES')
                            ->disabled(),
                        
                        Forms\Components\TextInput::make('transactions_count')
                            ->label('Number of Transactions')
                            ->numeric()
                            ->disabled(),
                        
                        Forms\Components\Textarea::make('notes')
                            ->label('Shift Notes')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])->columns(2),
                
                Forms\Components\Select::make('status')
                    ->label('Status')
                    ->options([
                        'open' => 'Open',
                        'closed' => 'Closed',
                    ])
                    ->required()
                    ->default('open'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Cashier')
                    ->searchable()
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('location.name')
                    ->label('Location')
                    ->searchable()
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('started_at')
                    ->label('Start Time')
                    ->dateTime('M d, Y H:i')
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('ended_at')
                    ->label('End Time')
                    ->dateTime('M d, Y H:i')
                    ->placeholder('Still open')
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('opening_cash')
                    ->label('Opening Cash')
                    ->money('KES')
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('closing_cash')
                    ->label('Closing Cash')
                    ->money('KES')
                    ->placeholder('—')
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('cash_difference')
                    ->label('Difference')
                    ->money('KES')
                    ->placeholder('—')
                    ->color(fn ($state) => match (true) {
                        $state > 0 => 'success',
                        $state < 0 => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('total_sales')
                    ->label('Total Sales')
                    ->money('KES')
                    ->sortable()
                    ->alignment(Alignment::End),
                
                Tables\Columns\TextColumn::make('transactions_count')
                    ->label('Trans.')
                    ->numeric()
                    ->sortable()
                    ->alignment(Alignment::Center),
                
                Tables\Columns\BadgeColumn::make('status')
                    ->label('Status')
                    ->colors([
                        'success' => 'closed',
                        'warning' => 'open',
                    ])
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'open' => 'Open',
                        'closed' => 'Closed',
                    ]),
                
                Tables\Filters\SelectFilter::make('user_id')
                    ->label('Cashier')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload(),
                
                Tables\Filters\Filter::make('created_at')
                    ->form([
                        Forms\Components\DatePicker::make('from')
                            ->label('From Date'),
                        Forms\Components\DatePicker::make('to')
                            ->label('To Date'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('started_at', '>=', $date),
                            )
                            ->when(
                                $data['to'],
                                fn (Builder $query, $date): Builder => $query->whereDate('started_at', '<=', $date),
                            );
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('close_shift')
                    ->label('Close Shift')
                    ->icon('heroicon-o-lock-closed')
                    ->color('success')
                    ->visible(fn (PosShift $record) => $record->status === 'open')
                    ->form([
                        Forms\Components\TextInput::make('closing_cash')
                            ->label('Closing Cash (KES)')
                            ->numeric()
                            ->required()
                            ->prefix('KES')
                            ->step(0.01),
                        
                        Forms\Components\Textarea::make('notes')
                            ->label('Closing Notes')
                            ->rows(3),
                    ])
                    ->action(function (PosShift $record, array $data) {
                        $record->closeShift($data['closing_cash'], $data['notes'] ?? null);
                    })
                    ->successNotificationTitle('Shift closed successfully'),
                
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('started_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPosShifts::route('/'),
            'create' => Pages\CreatePosShift::route('/create'),
            'view' => Pages\ViewPosShift::route('/{record}'),
            'edit' => Pages\EditPosShift::route('/{record}/edit'),
        ];
    }
}

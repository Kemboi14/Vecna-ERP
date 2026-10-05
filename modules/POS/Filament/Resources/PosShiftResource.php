<?php

namespace Modules\POS\Filament\Resources;

use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Filament\Resources\PosShiftResource\Pages;
use Modules\POS\Models\PosRegister;
use Modules\POS\Models\PosShift;
use Modules\POS\Services\ShiftService;

class PosShiftResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = PosShift::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Point of Sale';

    protected static ?string $navigationLabel = 'Shifts';

    protected static ?string $modelLabel = 'shift';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'number';

    protected static function module(): string
    {
        return 'pos';
    }

    public static function canCreate(): bool
    {
        return false; // opened through the "Open shift" action / terminal
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $money = fn ($state) => $state === null ? '—' : Money::format($state);

        return $table
            ->defaultSort('opened_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->weight('bold'),
                Tables\Columns\TextColumn::make('register.name')->label('Till'),
                Tables\Columns\TextColumn::make('cashier.name')->label('Cashier')->searchable(),
                Tables\Columns\TextColumn::make('opened_at')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('closed_at')->dateTime('d M Y H:i')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('opening_float')->label('Float')->formatStateUsing($money)->alignEnd()->toggleable(),
                Tables\Columns\TextColumn::make('expected_cash')->label('Expected')->formatStateUsing($money)->alignEnd(),
                Tables\Columns\TextColumn::make('counted_cash')->label('Counted')->formatStateUsing($money)->alignEnd(),
                Tables\Columns\TextColumn::make('variance')->formatStateUsing($money)->alignEnd()
                    ->color(fn ($state) => $state === null || (float) $state == 0.0 ? null : ((float) $state < 0 ? 'danger' : 'warning')),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => PosShift::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => $state === PosShift::STATUS_OPEN ? 'success' : 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(PosShift::STATUSES),
                Tables\Filters\SelectFilter::make('register_id')->label('Till')->relationship('register', 'name'),
                Tables\Filters\Filter::make('opened_at')
                    ->form([
                        Forms\Components\DatePicker::make('from')->native(false)->displayFormat('d M Y'),
                        Forms\Components\DatePicker::make('until')->native(false)->displayFormat('d M Y'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('opened_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('opened_at', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Z-report'),
                self::closeAction(Tables\Actions\Action::class),
            ]);
    }

    public static function openAction(string $class)
    {
        return $class::make('openShift')
            ->label('Open shift')
            ->icon('heroicon-o-lock-open')
            ->visible(fn () => auth()->user()?->can('pos.manage') && ! PosShift::openFor(auth()->id()))
            ->form([
                Forms\Components\Select::make('register_id')->label('Register')->required()
                    ->options(fn () => PosRegister::query()->active()->whereDoesntHave('openShift')->orderBy('name')->pluck('name', 'id')),
                Forms\Components\TextInput::make('opening_float')->label('Opening float (KES)')->numeric()->minValue(0)->default(0)->required(),
                Forms\Components\Textarea::make('notes')->rows(2),
            ])
            ->action(function (array $data) {
                try {
                    $shift = app(ShiftService::class)->open(PosRegister::query()->findOrFail($data['register_id']), (float) $data['opening_float'], null, $data['notes'] ?? null);
                    Notification::make()->success()->title("Shift {$shift->number} opened")->send();
                } catch (PosException $e) {
                    Notification::make()->danger()->title('Could not open the shift')->body($e->getMessage())->send();
                }
            });
    }

    public static function closeAction(string $class)
    {
        return $class::make('close')
            ->label('Close shift')
            ->icon('heroicon-o-lock-closed')
            ->color('warning')
            ->visible(fn (PosShift $record) => $record->isOpen()
                && ((int) $record->user_id === (int) auth()->id() || auth()->user()?->can('pos.void')))
            ->modalHeading(fn (PosShift $record) => "Close shift {$record->number}")
            ->modalDescription(fn (PosShift $record) => 'Count the cash in the drawer (including the float). Expected: '
                . Money::format(app(ShiftService::class)->expectedCash($record)) . '. Any difference is posted as cash over/short.')
            ->form([
                Forms\Components\TextInput::make('counted_cash')->label('Counted cash (KES)')->numeric()->minValue(0)->required(),
                Forms\Components\Textarea::make('notes')->label('Closing notes')->rows(2),
            ])
            ->action(function (PosShift $record, array $data) {
                try {
                    $shift = app(ShiftService::class)->close($record, (float) $data['counted_cash'], $data['notes'] ?? null);
                    Notification::make()
                        ->{(float) $shift->variance == 0.0 ? 'success' : 'warning'}()
                        ->title("Shift {$shift->number} closed")
                        ->body('Variance: ' . Money::format($shift->variance))
                        ->send();
                } catch (PosException|AccountingException $e) {
                    Notification::make()->danger()->title('Could not close the shift')->body($e->getMessage())->send();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPosShifts::route('/'),
            'view' => Pages\ViewPosShift::route('/{record}'),
        ];
    }
}

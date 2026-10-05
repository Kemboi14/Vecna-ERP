<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SubscriptionPaymentResource\Pages;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Models\SubscriptionPayment;

/** Read-only log of subscription payments (M-Pesa and card). */
class SubscriptionPaymentResource extends Resource
{
    protected static ?string $model = SubscriptionPayment::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Billing';

    protected static ?string $navigationLabel = 'Payments';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['tenant', 'plan']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Date')->dateTime('d M Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('tenant.name')->label('Workspace')->searchable(),
                Tables\Columns\TextColumn::make('plan.name')->label('Plan'),
                Tables\Columns\TextColumn::make('provider')->badge()->formatStateUsing(fn ($state) => $state === 'mpesa' ? 'M-Pesa' : 'Card'),
                Tables\Columns\TextColumn::make('receipt_number')->label('Receipt')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('amount')->alignEnd()->formatStateUsing(fn ($state, $record) => $record->currency . ' ' . number_format((float) $state, 2)),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn ($state) => match ($state) { 'succeeded' => 'success', 'failed' => 'danger', default => 'warning' }),
                Tables\Columns\TextColumn::make('failure_reason')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['pending' => 'Pending', 'succeeded' => 'Succeeded', 'failed' => 'Failed']),
                Tables\Filters\SelectFilter::make('provider')->options(['mpesa' => 'M-Pesa', 'stripe' => 'Card']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSubscriptionPayments::route('/')];
    }
}

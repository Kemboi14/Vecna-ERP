<?php

namespace Modules\CRM\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Filament\Concerns\ChecksModuleAccess;
use Modules\Core\Support\Money;
use Modules\CRM\Filament\Resources\LeadResource\Pages;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\LeadActivity;

class LeadResource extends Resource
{
    use ChecksModuleAccess;

    protected static ?string $model = Lead::class;

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationGroup = 'Customers & CRM';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    protected static function module(): string
    {
        return 'crm';
    }

    public static function getNavigationBadge(): ?string
    {
        $due = Lead::query()->whereNotIn('status', ['won', 'lost'])->whereDate('next_follow_up', '<=', today())->count();

        return $due > 0 ? (string) $due : null;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\TextInput::make('name')->label('Contact name')->required()->maxLength(255),
                Forms\Components\TextInput::make('company_name')->maxLength(255),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(30),
                Forms\Components\TextInput::make('email')->email()->maxLength(255),
                Forms\Components\Select::make('source')->options(Lead::SOURCES)->default('walk_in')->required(),
                Forms\Components\Select::make('status')->options(Lead::STATUSES)->default('new')->required()->live(),
                Forms\Components\TextInput::make('estimated_value')->numeric()->minValue(0)->prefix('KES'),
                Forms\Components\DatePicker::make('next_follow_up'),
                Forms\Components\Select::make('assigned_to')->relationship('assignee', 'name')->default(fn () => auth()->id())->searchable()->preload(),
                Forms\Components\TextInput::make('lost_reason')->visible(fn (Forms\Get $get) => $get('status') === 'lost')->required(fn (Forms\Get $get) => $get('status') === 'lost'),
                Forms\Components\Textarea::make('notes')->rows(3)->columnSpanFull(),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->searchable()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('name')->searchable()->description(fn (Lead $record) => $record->company_name),
                Tables\Columns\TextColumn::make('phone')->searchable(),
                Tables\Columns\TextColumn::make('source')->formatStateUsing(fn ($state) => Lead::SOURCES[$state] ?? $state)->toggleable(),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Lead::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'won' => 'success', 'lost' => 'danger', 'new' => 'gray', default => 'info' }),
                Tables\Columns\TextColumn::make('estimated_value')->label('Value')->alignEnd()->formatStateUsing(fn ($state) => Money::format($state)),
                Tables\Columns\TextColumn::make('next_follow_up')->date('d M Y')->sortable()
                    ->color(fn (Lead $record) => $record->isOpen() && $record->next_follow_up?->isPast() ? 'danger' : null),
                Tables\Columns\TextColumn::make('assignee.name')->label('Owner')->toggleable(),
            ])
            ->defaultSort('next_follow_up')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Lead::STATUSES)->multiple(),
                Tables\Filters\SelectFilter::make('source')->options(Lead::SOURCES),
                Tables\Filters\Filter::make('open')->label('Open only')->default()->query(fn (Builder $q) => $q->whereNotIn('status', ['won', 'lost'])),
                Tables\Filters\Filter::make('mine')->label('Assigned to me')->query(fn (Builder $q) => $q->where('assigned_to', auth()->id())),
            ])
            ->actions([
                Tables\Actions\Action::make('log')
                    ->label('Log activity')->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->form([
                        Forms\Components\Select::make('type')->options(LeadActivity::TYPES)->default('call')->required(),
                        Forms\Components\Textarea::make('summary')->required()->rows(3),
                        Forms\Components\DatePicker::make('next_follow_up')->label('Next follow-up'),
                    ])
                    ->action(function (Lead $record, array $data) {
                        $record->activities()->create(['type' => $data['type'], 'summary' => $data['summary'], 'occurred_at' => now()]);
                        $record->forceFill([
                            'next_follow_up' => $data['next_follow_up'] ?? $record->next_follow_up,
                            'status' => $record->status === 'new' ? 'contacted' : $record->status,
                        ])->save();
                        Notification::make()->success()->title('Activity logged')->send();
                    })
                    ->visible(fn (Lead $record) => $record->isOpen() && static::canEdit($record)),
                Tables\Actions\Action::make('convert')
                    ->label('Convert to customer')->icon('heroicon-o-user-plus')->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Lead $record) => ! $record->customer_id && $record->status !== 'lost' && static::canEdit($record))
                    ->action(function (Lead $record) {
                        $customer = $record->convert();
                        Notification::make()->success()->title("Customer {$customer->code} created")->send();
                    }),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeads::route('/'),
            'create' => Pages\CreateLead::route('/create'),
            'edit' => Pages\EditLead::route('/{record}/edit'),
        ];
    }
}

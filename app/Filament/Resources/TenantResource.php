<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TenantResource\Pages;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;

/**
 * Customer workspaces. Each has its own database; deleting a workspace deletes its data,
 * so it is guarded by a typed confirmation and normally a workspace is cancelled instead.
 */
class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office';

    protected static ?string $navigationGroup = 'Customers';

    protected static ?string $navigationLabel = 'Workspaces';

    protected static ?string $modelLabel = 'workspace';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Workspace')->schema([
                Forms\Components\TextInput::make('name')->label('Business name')->required()->maxLength(150),
                Forms\Components\TextInput::make('id')->label('Workspace address')
                    ->disabledOn('edit')->dehydrated(fn (string $operation) => $operation === 'create')
                    ->maxLength(40)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->suffix('.' . config('tenancy.tenant_domain_suffix'))
                    ->helperText('Leave blank to generate from the business name.'),
                Forms\Components\Select::make('plan_id')->label('Plan')
                    ->options(fn () => SubscriptionPlan::query()->ordered()->pluck('name', 'id'))->required(),
                Forms\Components\Toggle::make('is_active')->label('Active')->default(true)->inline(false)
                    ->helperText('Inactive workspaces are read-only for their users.'),
            ])->columns(2),
            Forms\Components\Section::make('Subscription')->schema([
                Forms\Components\Select::make('subscription_status')->options(Tenant::STATUSES)->default(Tenant::STATUS_TRIALING)->required(),
                Forms\Components\DateTimePicker::make('trial_ends_at'),
                Forms\Components\DateTimePicker::make('current_period_ends_at')->label('Paid until'),
                Forms\Components\DateTimePicker::make('grace_ends_at'),
            ])->columns(4)->visibleOn('edit'),
            Forms\Components\Section::make('Owner account')->schema([
                Forms\Components\TextInput::make('owner_name')->required()->maxLength(150),
                Forms\Components\TextInput::make('owner_email')->email()->required()->maxLength(190),
                Forms\Components\TextInput::make('owner_password')->password()->revealable()->required()->minLength(8),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(20),
            ])->columns(2)->visibleOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['plan', 'domains']))
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()
                    ->description(fn (Tenant $record) => $record->primaryDomain()),
                Tables\Columns\TextColumn::make('plan.name')->label('Plan')->badge(),
                Tables\Columns\TextColumn::make('subscription_status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => Tenant::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'active' => 'success', 'trialing' => 'info', 'past_due' => 'warning', 'suspended' => 'danger', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('renews')->label('Trial / paid until')
                    ->state(fn (Tenant $record) => ($record->subscription_status === Tenant::STATUS_TRIALING ? $record->trial_ends_at : $record->current_period_ends_at)?->format('d M Y')),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
                Tables\Columns\TextColumn::make('created_at')->label('Signed up')->date('d M Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('subscription_status')->label('Status')->options(Tenant::STATUSES),
                Tables\Filters\SelectFilter::make('plan_id')->label('Plan')->relationship('plan', 'name'),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->label('Open')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Tenant $record) => $record->url('/app'), shouldOpenInNewTab: true),
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('activate')->label('Record manual payment / activate')->icon('heroicon-o-check-circle')->color('success')
                        ->form([Forms\Components\DatePicker::make('until')->label('Paid until')->default(now()->addMonth())->required()])
                        ->action(fn (Tenant $record, array $data) => $record->activate(\Illuminate\Support\Carbon::parse($data['until'])->endOfDay())),
                    Tables\Actions\Action::make('extendTrial')->label('Extend trial')->icon('heroicon-o-clock')
                        ->form([Forms\Components\TextInput::make('days')->numeric()->minValue(1)->maxValue(90)->default(7)->required()])
                        ->action(fn (Tenant $record, array $data) => $record->forceFill([
                            'subscription_status' => Tenant::STATUS_TRIALING,
                            'trial_ends_at' => max(now(), $record->trial_ends_at ?? now())->copy()->addDays((int) $data['days']),
                        ])->save()),
                    Tables\Actions\Action::make('suspend')->icon('heroicon-o-pause-circle')->color('warning')->requiresConfirmation()
                        ->modalDescription('Users can still sign in and view or export data, but cannot make changes.')
                        ->action(fn (Tenant $record) => $record->suspend()),
                    Tables\Actions\Action::make('cancel')->label('Cancel subscription')->icon('heroicon-o-x-circle')->color('gray')->requiresConfirmation()
                        ->action(fn (Tenant $record) => $record->cancel()),
                    Tables\Actions\DeleteAction::make()->label('Delete workspace and data')
                        ->modalDescription('This permanently deletes the workspace database. It cannot be undone.')
                        ->form([Forms\Components\TextInput::make('confirm')->label('Type the workspace address to confirm')->required()])
                        ->before(function (Tenant $record, array $data, Tables\Actions\DeleteAction $action) {
                            if (($data['confirm'] ?? '') !== $record->id) {
                                Notification::make()->danger()->title('The address did not match. Nothing was deleted.')->send();
                                $action->cancel();
                            }
                        }),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}

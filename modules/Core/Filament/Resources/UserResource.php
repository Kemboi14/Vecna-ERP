<?php

namespace Modules\Core\Filament\Resources;

use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;
use Modules\Core\Filament\Resources\UserResource\Pages;
use Modules\Core\Models\TenantUser;
use Modules\Core\Support\Permissions;
use Modules\Core\Support\Plan;
use Modules\Inventory\Models\Location;
use Spatie\Permission\Models\Role;

/**
 * Workspace staff accounts. Users are deactivated rather than deleted so that every
 * document keeps its author for the audit trail.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Users';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('users.manage');
    }

    public static function canCreate(): bool
    {
        return static::canViewAny() && Plan::withinLimit('max_users', User::query()->where('is_active', true)->count());
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Account')->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(255),
                Forms\Components\TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(30),
                Forms\Components\TextInput::make('password')
                    ->password()->revealable()
                    ->rule(Password::min(8)->letters()->numbers())
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $operation) => $operation === 'create')
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave blank to keep the current password.' : 'At least 8 characters with letters and numbers.'),
            ])->columns(2),
            Forms\Components\Section::make('Access')->schema([
                Forms\Components\Select::make('roles')
                    ->multiple()
                    ->relationship('roles', 'name')
                    ->preload()
                    ->required()
                    ->options(fn () => Role::query()
                        ->when(! auth()->user()?->isOwner(), fn ($q) => $q->where('name', '!=', Permissions::ROLE_OWNER))
                        ->orderBy('name')->pluck('name', 'id')),
                Forms\Components\Select::make('branch_id')
                    ->label('Branch')
                    ->options(fn () => Location::query()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id'))
                    ->placeholder('All branches')
                    ->helperText('Branch staff only see their branch’s sales, stock and documents.'),
                Forms\Components\Toggle::make('is_active')->label('Active')->default(true)->inline(false)
                    ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                    ->helperText('Inactive users cannot sign in.'),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['roles', 'branch']))
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('roles.name')->badge(),
                Tables\Columns\TextColumn::make('branch.name')->label('Branch')->placeholder('All branches'),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
                Tables\Columns\TextColumn::make('last_login_at')->label('Last sign-in')->since()->placeholder('Never'),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('roles')->relationship('roles', 'name'),
                Tables\Filters\TernaryFilter::make('is_active')->label('Active'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('toggle')
                    ->label(fn (User $record) => $record->is_active ? 'Deactivate' : 'Reactivate')
                    ->icon(fn (User $record) => $record->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-arrow-path')
                    ->color(fn (User $record) => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->hidden(fn (User $record) => $record->is(auth()->user()))
                    ->action(function (User $record) {
                        if ($record->is_active && $record->isOwner() && static::activeOwnerCount() <= 1) {
                            Notification::make()->danger()->title('The workspace needs at least one active owner.')->send();

                            return;
                        }

                        if (! $record->is_active && ! Plan::withinLimit('max_users', User::query()->where('is_active', true)->count())) {
                            Notification::make()->danger()->title('Your plan’s user limit is reached.')->body('Upgrade the plan or deactivate another user.')->send();

                            return;
                        }

                        $record->forceFill(['is_active' => ! $record->is_active])->save();
                        static::syncDirectory($record);
                        Notification::make()->success()->title($record->is_active ? 'User reactivated' : 'User deactivated')->send();
                    }),
            ]);
    }

    public static function activeOwnerCount(): int
    {
        return User::role(Permissions::ROLE_OWNER)->where('is_active', true)->count();
    }

    /** Keep the central "find my workspace" directory in step with tenant users. */
    public static function syncDirectory(User $user, ?string $previousEmail = null): void
    {
        $tenantId = (string) tenant('id');

        if ($previousEmail && strcasecmp($previousEmail, $user->email) !== 0) {
            TenantUser::forget($tenantId, $previousEmail);
        }

        if ($user->is_active) {
            TenantUser::record($tenantId, $user->email, $user->isOwner() ? 'owner' : 'user');
        } else {
            TenantUser::forget($tenantId, $user->email);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}

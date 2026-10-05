<?php

namespace Modules\Core\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Filament\Resources\RoleResource\Pages;
use Modules\Core\Support\Permissions;
use Spatie\Permission\Models\Role;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Roles & permissions';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('users.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny() && $record->name !== Permissions::ROLE_OWNER;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record) && ! array_key_exists($record->name, Permissions::defaultRoles());
    }

    /** @return array<string, array<string, string>> group label => [permission => label] */
    public static function permissionGroups(): array
    {
        $groups = [];

        foreach (Permissions::all() as $name => $label) {
            $module = explode('.', $name)[0];
            $groupLabel = config("vecna.modules.{$module}") ?? match ($module) {
                'payroll' => 'HR & Payroll',
                'users' => 'Users',
                'settings' => 'Settings',
                default => ucfirst($module),
            };
            $groups[$groupLabel][$name] = $label;
        }

        return $groups;
    }

    public static function form(Form $form): Form
    {
        $sections = [];

        foreach (static::permissionGroups() as $group => $permissions) {
            $sections[] = Forms\Components\Fieldset::make($group)->schema([
                Forms\Components\CheckboxList::make('permission_names')
                    ->hiddenLabel()
                    ->options($permissions)
                    ->bulkToggleable()
                    ->columns(1)
                    ->afterStateHydrated(fn (Forms\Components\CheckboxList $component, ?Role $record) => $component->state(
                        $record ? $record->permissions->pluck('name')->intersect(array_keys($permissions))->values()->all() : []
                    ))
                    ->statePath('permission_groups.' . \Illuminate\Support\Str::slug($group, '_'))
                    ->dehydrated(),
            ])->columnSpan(1);
        }

        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(100)->unique(ignoreRecord: true)
                ->disabled(fn (?Role $record) => $record && array_key_exists($record->name, Permissions::defaultRoles())),
            Forms\Components\Section::make('Permissions')->schema($sections)->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['permissions', 'users']))
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('permissions_count')->label('Permissions')->alignEnd(),
                Tables\Columns\TextColumn::make('users_count')->label('Users')->alignEnd(),
                Tables\Columns\IconColumn::make('default')->label('Built-in')->boolean()
                    ->state(fn (Role $record) => array_key_exists($record->name, Permissions::defaultRoles())),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->before(function (Role $record, Tables\Actions\DeleteAction $action) {
                        if ($record->users()->exists()) {
                            Notification::make()->danger()->title('This role is assigned to users.')->send();
                            $action->cancel();
                        }
                    }),
            ]);
    }

    /** Flatten the grouped checkbox state into permission names. */
    public static function selectedPermissions(array $data): array
    {
        return collect($data['permission_groups'] ?? [])->flatten()->filter()->values()->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoles::route('/'),
            'create' => Pages\CreateRole::route('/create'),
            'edit' => Pages\EditRole::route('/{record}/edit'),
        ];
    }
}

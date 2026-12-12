<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Groups;

use App\Admin\AccessControl\GroupAdmin;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AuthorizesWithAdminGate;
use App\Admin\Filament\Resources\Groups\Pages\CreateAccessGroup;
use App\Admin\Filament\Resources\Groups\Pages\EditAccessGroup;
use App\Admin\Filament\Resources\Groups\Pages\ListAccessGroups;
use App\Admin\Filament\Resources\Groups\RelationManagers\MembersRelationManager;
use App\Authorization\Models\AccessGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Roles and groups (access_groups) and their members. */
class AccessGroupResource extends Resource
{
    use AuthorizesWithAdminGate;

    protected static ?string $model = AccessGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Access control';

    protected static ?string $navigationLabel = 'Roles & groups';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $slug = 'groups';

    protected static ?int $navigationSort = 21;

    protected static function adminPermissions(): array
    {
        return [
            'viewAny' => 'groups.view',
            'view' => 'groups.view',
            'create' => 'groups.manage',
            'update' => ['groups.manage', 'groups.view'],
            'delete' => 'groups.manage',
        ];
    }

    /**
     * @return Builder<AccessGroup>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<AccessGroup> $query */
        $query = parent::getEloquentQuery()->withCount('users');
        $gate = app(AdminGate::class);
        $admin = $gate->admin();
        if ($admin !== null && ! $gate->crossTenant($admin)) {
            $tenant = $gate->tenantOf($admin);
            $tenant === null ? $query->whereNull('tenant_id') : $query->where('tenant_id', $tenant);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $gate = app(AdminGate::class);
        $readOnly = fn (?AccessGroup $record): bool => ! $gate->can('groups.manage', $record);

        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('kind')->options(['role' => 'Role (job function)', 'group' => 'Group (team/project)'])->required()->default('group')->disabled($readOnly),
                TextInput::make('slug')->required()->maxLength(64)->regex('/^[a-z0-9][a-z0-9_-]{0,63}$/')->disabled($readOnly),
                TextInput::make('name')->required()->maxLength(255)->disabled($readOnly),
                TextInput::make('tenant_id')->label('Tenant id')->integer()->minValue(1)
                    ->visible(fn (): bool => $gate->crossTenant($gate->admin()))->disabled($readOnly),
            ]),
            Section::make()->schema([AdminActions::reasonField()])->visible(fn (?AccessGroup $record): bool => ! $readOnly($record)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('slug')
            ->columns([
                TextColumn::make('kind')->badge(),
                TextColumn::make('slug')->searchable()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('users_count')->label('Members')->sortable(),
                TextColumn::make('tenant_id')->label('Tenant')->placeholder('none'),
            ])
            ->filters([SelectFilter::make('kind')->options(['role' => 'Role', 'group' => 'Group'])])
            ->recordActions([
                EditAction::make(),
                Action::make('delete')->color('danger')->icon(Heroicon::OutlinedTrash)->requiresConfirmation()
                    ->modalDescription('Removes the group, its memberships, and with them any access granted to it.')
                    ->schema([AdminActions::reasonField()])
                    ->visible(fn (AccessGroup $record): bool => app(AdminGate::class)->can('groups.manage', $record))
                    ->action(fn (AccessGroup $record, array $data) => AdminActions::attempt(
                        fn () => app(GroupAdmin::class)->delete(AdminActions::admin(), AdminActions::reason($data), $record),
                        'Group deleted',
                    )),
            ]);
    }

    public static function getRelations(): array
    {
        return [MembersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccessGroups::route('/'),
            'create' => CreateAccessGroup::route('/create'),
            'edit' => EditAccessGroup::route('/{record}/edit'),
        ];
    }
}

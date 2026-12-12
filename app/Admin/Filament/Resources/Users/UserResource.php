<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Users;

use App\Admin\Accounts\AccountManager;
use App\Admin\Accounts\Impersonation;
use App\Admin\Authorization\AdminGate;
use App\Admin\Contracts\AdminManageable;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AuthorizesWithAdminGate;
use App\Admin\Filament\Resources\Users\Pages\EditUser;
use App\Admin\Filament\Resources\Users\Pages\ListUsers;
use App\Admin\Filament\Resources\Users\RelationManagers\SessionsRelationManager;
use App\Admin\Filament\Resources\Users\RelationManagers\TokensRelationManager;
use App\Authorization\Models\AccessGroup;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use UnitEnum;

/**
 * Accounts: list/search/filter, edit profile and ABAC attributes, and the
 * account actions (suspend, unlock, force reset, reset MFA, sessions,
 * impersonate). Every action re-checks its ABAC permission in the service.
 */
class UserResource extends Resource
{
    use AuthorizesWithAdminGate;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Accounts';

    protected static ?string $recordTitleAttribute = 'email';

    protected static ?string $slug = 'users';

    protected static ?int $navigationSort = 10;

    public static function getModel(): string
    {
        /** @var class-string<Model> $model */
        $model = config('admin-panel.user_model', User::class);

        return $model;
    }

    protected static function adminPermissions(): array
    {
        return [
            'viewAny' => 'users.view',
            'view' => 'users.view',
            'update' => ['users.update', 'users.attributes'],
        ];
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $gate = app(AdminGate::class);
        $admin = $gate->admin();
        if ($admin !== null && ! $gate->crossTenant($admin)) {
            $tenant = $gate->tenantOf($admin);
            $column = (string) config('abac.tenancy.subject_attribute', 'tenant_id');
            $tenant === null ? $query->whereNull($column) : $query->where($column, $tenant);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $gate = app(AdminGate::class);

        return $schema->components([
            Section::make('Profile')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255)
                    ->disabled(fn (?Model $record): bool => ! $gate->can('users.update', $record)),
                TextInput::make('email')->email()->required()->maxLength(255)
                    ->disabled(fn (?Model $record): bool => ! $gate->can('users.update', $record)),
            ]),
            Section::make('Access attributes (ABAC)')
                ->description('Used by access policies. Admin roles can only be changed by a super-admin.')
                ->columns(2)
                ->schema([
                    Select::make('roles')->multiple()
                        ->options(fn (?Model $record): array => self::roleOptions($record))
                        ->disabled(fn (?Model $record): bool => ! $gate->can('users.attributes', $record)),
                    TextInput::make('department')->maxLength(64)->regex('/^[A-Za-z0-9 _.-]*$/')
                        ->disabled(fn (?Model $record): bool => ! $gate->can('users.attributes', $record)),
                    TextInput::make('clearance')->integer()->minValue(0)->maxValue(10)
                        ->disabled(fn (?Model $record): bool => ! $gate->can('users.attributes', $record)),
                    TextInput::make('tenant_id')->label('Tenant id')->integer()->minValue(1)
                        ->visible(fn (): bool => $gate->crossTenant($gate->admin()))
                        ->disabled(fn (?Model $record): bool => ! $gate->can('users.attributes', $record)),
                ]),
            Section::make()->schema([AdminActions::reasonField()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $gate = app(AdminGate::class);
        $tenantColumn = (string) config('abac.tenancy.subject_attribute', 'tenant_id');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('accessGroups'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('roles')->badge()
                    ->state(fn (Model $record): array => $record instanceof AdminManageable ? array_values((array) ($record->accessSubjectAttributes()['roles'] ?? [])) : []),
                TextColumn::make('department')->toggleable()->sortable(),
                TextColumn::make($tenantColumn)->label('Tenant')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->badge()
                    ->state(fn (Model $record): string => self::status($record))
                    ->color(fn (string $state): string => match ($state) {
                        'suspended' => 'danger', 'locked' => 'warning', 'reset required' => 'info', default => 'success',
                    }),
                IconColumn::make('mfa')->label('MFA')->boolean()
                    ->state(fn (Model $record): bool => $record instanceof AdminManageable && $record->adminHasMultiFactor()),
                TextColumn::make('last_login_at')->dateTime()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'active' => 'Active', 'suspended' => 'Suspended', 'locked' => 'Locked', 'reset' => 'Password reset required',
                ])->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'suspended' => $query->whereNotNull('suspended_at'),
                    'locked' => $query->where('locked_until', '>', now()),
                    'reset' => $query->whereNotNull('password_reset_required_at'),
                    'active' => $query->whereNull('suspended_at')->where(fn (Builder $q) => $q->whereNull('locked_until')->orWhere('locked_until', '<=', now())),
                    default => $query,
                }),
                SelectFilter::make('role')
                    ->options(fn (): array => AccessGroup::query()->where('kind', 'role')->orderBy('slug')->pluck('slug', 'slug')->all())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query
                        : $query->whereHas('accessGroups', fn (Builder $q) => $q->where('kind', 'role')->where('slug', $data['value']))),
                SelectFilter::make('department')
                    ->options(fn (): array => self::getModel()::query()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department', 'department')->all()),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make(self::accountActions($gate)),
            ]);
    }

    /**
     * @return list<Action>
     */
    public static function accountActions(AdminGate $gate): array
    {
        $manager = fn (): AccountManager => app(AccountManager::class);

        return [
            Action::make('suspend')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->requiresConfirmation()->modalDescription('Signs the user out everywhere and blocks sign-in until reactivated.')
                ->schema([AdminActions::reasonField()])
                ->visible(fn (Model $record): bool => $record instanceof AdminManageable && ! $record->isSuspended() && $gate->can('users.suspend', $record))
                ->action(fn (Model&AdminManageable $record, array $data) => AdminActions::attempt(fn () => $manager()->suspend(AdminActions::admin(), $record, AdminActions::reason($data)), 'Account suspended')),
            Action::make('reactivate')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->requiresConfirmation()->schema([AdminActions::reasonField()])
                ->visible(fn (Model $record): bool => $record instanceof AdminManageable && $record->isSuspended() && $gate->can('users.suspend', $record))
                ->action(fn (Model&AdminManageable $record, array $data) => AdminActions::attempt(fn () => $manager()->reactivate(AdminActions::admin(), $record, AdminActions::reason($data)), 'Account reactivated')),
            Action::make('unlock')->icon(Heroicon::OutlinedLockOpen)
                ->requiresConfirmation()->schema([AdminActions::reasonField()])
                ->visible(fn (Model $record): bool => $record instanceof AdminManageable && ($record->isLocked() || (int) $record->getAttribute('failed_login_count') > 0) && $gate->can('users.unlock', $record))
                ->action(fn (Model&AdminManageable $record, array $data) => AdminActions::attempt(fn () => $manager()->unlock(AdminActions::admin(), $record, AdminActions::reason($data)), 'Account unlocked')),
            Action::make('forcePasswordReset')->label('Force password reset')->icon(Heroicon::OutlinedKey)->color('warning')
                ->requiresConfirmation()->modalDescription('Signs the user out and requires a new password at next sign-in.')
                ->schema([Toggle::make('send_link')->label('Email a reset link')->default(true), AdminActions::reasonField()])
                ->visible(fn (Model $record): bool => $gate->can('users.password-reset', $record))
                ->action(fn (Model&AdminManageable $record, array $data) => AdminActions::attempt(fn () => $manager()->forcePasswordReset(AdminActions::admin(), $record, AdminActions::reason($data), (bool) ($data['send_link'] ?? true)), 'Password reset required')),
            Action::make('resetMfa')->label('Reset MFA')->icon(Heroicon::OutlinedDevicePhoneMobile)->color('danger')
                ->requiresConfirmation()->modalDescription('Removes every second factor. Verify the user\'s identity out of band first.')
                ->schema([AdminActions::reasonField()])
                ->visible(fn (Model $record): bool => $gate->can('users.mfa-reset', $record))
                ->action(fn (Model&AdminManageable $record, array $data) => AdminActions::attempt(fn () => $manager()->resetMfa(AdminActions::admin(), $record, AdminActions::reason($data)), 'MFA reset')),
            Action::make('revokeSessions')->label('Sign out everywhere')->icon(Heroicon::OutlinedArrowRightStartOnRectangle)->color('danger')
                ->requiresConfirmation()->schema([AdminActions::reasonField()])
                ->visible(fn (Model $record): bool => $gate->can('users.sessions', $record))
                ->action(fn (Model&AdminManageable $record, array $data) => AdminActions::attempt(fn () => $manager()->revokeSessions(AdminActions::admin(), $record, AdminActions::reason($data)), 'Sessions revoked')),
            Action::make('impersonate')->label('Log in as')->icon(Heroicon::OutlinedEye)->color('warning')
                ->requiresConfirmation()->modalDescription('You will browse the app as this user. The session is time-limited and fully audited.')
                ->schema([
                    TextInput::make('minutes')->integer()->minValue(1)->maxValue((int) config('admin-panel.impersonation.max_minutes', 30))->default(15)->required(),
                    AdminActions::reasonField(),
                ])
                ->visible(fn (Model $record): bool => $record instanceof AdminManageable && $gate->classify($record) === 'standard' && ! $record->isSuspended() && $gate->can('users.impersonate', $record))
                ->action(function (Model&AdminManageable $record, array $data, Component $livewire): void {
                    $ok = AdminActions::attempt(fn () => app(Impersonation::class)->start(AdminActions::admin(), $record, AdminActions::reason($data), (int) ($data['minutes'] ?? 15), session()->driver()));
                    if ($ok) {
                        $livewire->redirect((string) config('admin-panel.impersonation.redirect_to', '/'));
                    }
                }),
        ];
    }

    public static function status(Model $record): string
    {
        return match (true) {
            ! $record instanceof AdminManageable => 'active',
            $record->isSuspended() => 'suspended',
            $record->isLocked() => 'locked',
            $record->mustResetPassword() => 'reset required',
            default => 'active',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function roleOptions(?Model $record): array
    {
        $tenant = $record?->getAttribute((string) config('abac.tenancy.subject_attribute', 'tenant_id'));

        return AccessGroup::query()->where('kind', 'role')
            ->when($tenant === null, fn ($q) => $q->whereNull('tenant_id'), fn ($q) => $q->where('tenant_id', $tenant))
            ->orderBy('slug')->pluck('name', 'slug')->all();
    }

    public static function getRelations(): array
    {
        return [SessionsRelationManager::class, TokensRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}

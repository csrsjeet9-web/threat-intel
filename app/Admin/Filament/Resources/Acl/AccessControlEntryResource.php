<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Acl;

use App\Admin\AccessControl\AclAdmin;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AuthorizesWithAdminGate;
use App\Admin\Filament\Resources\Acl\Pages\ListAccessControlEntries;
use App\Authorization\Models\AccessControlEntry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Browse ACL entries by resource or principal; grant and revoke through AccessControl. */
class AccessControlEntryResource extends Resource
{
    use AuthorizesWithAdminGate;

    protected static ?string $model = AccessControlEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Access control';

    protected static ?string $navigationLabel = 'ACL entries';

    protected static ?string $slug = 'acl-entries';

    protected static ?int $navigationSort = 22;

    protected static function adminPermissions(): array
    {
        return ['viewAny' => 'acl.view', 'view' => 'acl.view'];
    }

    /**
     * @return Builder<AccessControlEntry>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<AccessControlEntry> $query */
        $query = parent::getEloquentQuery();
        $gate = app(AdminGate::class);
        $admin = $gate->admin();
        if ($admin !== null && ! $gate->crossTenant($admin)) {
            $tenant = $gate->tenantOf($admin);
            $tenant === null ? $query->whereNull('tenant_id') : $query->where('tenant_id', $tenant);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('resource_type')->label('Resource')->formatStateUsing(fn (AccessControlEntry $record): string => "{$record->resource_type}#{$record->resource_id}")->searchable(['resource_type', 'resource_id']),
                TextColumn::make('principal_type')->label('Principal')->formatStateUsing(fn (AccessControlEntry $record): string => "{$record->principal_type}:{$record->principal_id}")->searchable(['principal_id']),
                TextColumn::make('effect')->badge()->color(fn (string $state): string => $state === 'deny' ? 'danger' : 'success'),
                TextColumn::make('permissions')->badge()->state(fn (AccessControlEntry $record): array => $record->permissionNames()),
                TextColumn::make('expires_at')->dateTime()->placeholder('never')->sortable()
                    ->color(fn (AccessControlEntry $record): ?string => $record->expires_at?->isPast() ? 'gray' : null),
                TextColumn::make('granted_by'),
                TextColumn::make('reason')->limit(40)->toggleable(),
                TextColumn::make('tenant_id')->label('Tenant')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('resource')
                    ->schema([TextInput::make('resource_type'), TextInput::make('resource_id')])
                    ->query(fn (Builder $q, array $data): Builder => $q
                        ->when(filled($data['resource_type'] ?? null), fn (Builder $q) => $q->where('resource_type', $data['resource_type']))
                        ->when(filled($data['resource_id'] ?? null), fn (Builder $q) => $q->where('resource_id', (string) $data['resource_id']))),
                Filter::make('principal')
                    ->schema([TextInput::make('principal_type'), TextInput::make('principal_id')])
                    ->query(fn (Builder $q, array $data): Builder => $q
                        ->when(filled($data['principal_type'] ?? null), fn (Builder $q) => $q->where('principal_type', $data['principal_type']))
                        ->when(filled($data['principal_id'] ?? null), fn (Builder $q) => $q->where('principal_id', (string) $data['principal_id']))),
                SelectFilter::make('effect')->options(['allow' => 'Allow', 'deny' => 'Deny']),
                TernaryFilter::make('active')->label('Active (not expired)')
                    ->queries(
                        true: fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                        false: fn (Builder $q) => $q->where('expires_at', '<=', now()),
                    ),
            ])
            ->recordActions([
                Action::make('revoke')->color('danger')->icon(Heroicon::OutlinedXMark)->requiresConfirmation()
                    ->modalDescription('Removes the whole entry. Access granted by policies is not affected.')
                    ->schema([AdminActions::reasonField()])
                    ->visible(fn (): bool => app(AdminGate::class)->can('acl.manage'))
                    ->action(fn (AccessControlEntry $record, array $data) => AdminActions::attempt(
                        fn () => app(AclAdmin::class)->revoke(AdminActions::admin(), AdminActions::reason($data), $record),
                        'Entry revoked',
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAccessControlEntries::route('/')];
    }
}

<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Features;

use App\Admin\Authorization\AdminGate;
use App\Admin\Features\FeatureFlags;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AuthorizesWithAdminGate;
use App\Admin\Filament\Resources\Features\Pages\ListFeatureFlags;
use App\Admin\Models\FeatureFlagOverride;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Feature-flag overrides (global / tenant / user) on top of Pennant. */
class FeatureFlagResource extends Resource
{
    use AuthorizesWithAdminGate;

    protected static ?string $model = FeatureFlagOverride::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Configuration';

    protected static ?string $navigationLabel = 'Feature flags';

    protected static ?string $slug = 'feature-flags';

    protected static ?int $navigationSort = 32;

    protected static function adminPermissions(): array
    {
        return ['viewAny' => 'features.manage'];
    }

    /**
     * @return Builder<FeatureFlagOverride>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<FeatureFlagOverride> $query */
        $query = parent::getEloquentQuery();
        $gate = app(AdminGate::class);
        $admin = $gate->admin();
        if ($admin !== null && ! $gate->crossTenant($admin)) {
            // Tenant admins see global flags and their own tenant's overrides (user overrides are tenant-checked on write).
            $tenant = $gate->tenantOf($admin);
            $query->where(fn (Builder $q) => $q->where('scope_type', 'global')->orWhere('scope_type', 'user')
                ->orWhere(fn (Builder $q) => $q->where('scope_type', 'tenant')->where('scope_id', is_scalar($tenant) ? (string) $tenant : '')));
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        $definitions = app(FeatureFlags::class)->definitions();

        return $table
            ->defaultSort('feature')
            ->columns([
                TextColumn::make('feature')->searchable()->sortable()
                    ->description(fn (FeatureFlagOverride $record): string => $definitions[$record->feature]['description'] ?? 'not declared in config'),
                TextColumn::make('scope_type')->label('Scope')->badge(),
                TextColumn::make('scope_id')->label('Tenant / user id')->placeholder('everyone'),
                IconColumn::make('active')->boolean(),
                TextColumn::make('updated_by'),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('feature')->options(array_combine(array_keys($definitions), array_keys($definitions))),
                SelectFilter::make('scope_type')->options(array_combine(FeatureFlagOverride::SCOPES, FeatureFlagOverride::SCOPES)),
            ])
            ->recordActions([
                Action::make('remove')->color('danger')->requiresConfirmation()
                    ->modalDescription('The flag falls back to the next level (user > tenant > global > default).')
                    ->schema([AdminActions::reasonField()])
                    ->action(fn (FeatureFlagOverride $record, array $data) => AdminActions::attempt(
                        fn () => app(FeatureFlags::class)->clear(AdminActions::admin(), AdminActions::reason($data), $record),
                        'Override removed',
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListFeatureFlags::route('/')];
    }
}

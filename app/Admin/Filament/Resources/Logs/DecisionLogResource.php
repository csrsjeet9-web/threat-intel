<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Logs;

use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AuthorizesWithAdminGate;
use App\Admin\Filament\Resources\Logs\Pages\ListDecisionLogs;
use App\Authorization\Models\AccessDecisionLog;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Read-only view of access_decision_logs (sampled; denials on sensitive records always). */
class DecisionLogResource extends Resource
{
    use AuthorizesWithAdminGate;

    protected static ?string $model = AccessDecisionLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Monitoring';

    protected static ?string $navigationLabel = 'Access decisions';

    protected static ?string $slug = 'access-decisions';

    protected static ?int $navigationSort = 41;

    protected static function adminPermissions(): array
    {
        return ['viewAny' => 'decisions.view'];
    }

    /**
     * @return Builder<AccessDecisionLog>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<AccessDecisionLog> $query */
        $query = parent::getEloquentQuery();
        $gate = app(AdminGate::class);
        $admin = $gate->admin();
        if ($admin !== null && ! $gate->crossTenant($admin)) {
            $tenant = $gate->tenantOf($admin);
            $tenant === null ? $query->whereNull('tenant_id') : $query->where('tenant_id', (string) $tenant);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('user_id')->label('Subject')->searchable(),
                TextColumn::make('action')->searchable(),
                TextColumn::make('resource_type')->label('Resource')->formatStateUsing(fn (AccessDecisionLog $record): string => $record->resource_type.($record->resource_id !== null ? '#'.$record->resource_id : '')),
                IconColumn::make('allowed')->boolean(),
                TextColumn::make('reason')->badge(),
                TextColumn::make('matched')->badge()->toggleable(),
                IconColumn::make('sensitive')->boolean()->toggleable(),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters(self::filters());
    }

    /**
     * @return list<Filter|SelectFilter|TernaryFilter>
     */
    public static function filters(): array
    {
        return [
            TernaryFilter::make('allowed'),
            TernaryFilter::make('sensitive'),
            SelectFilter::make('reason')->options(fn (): array => AccessDecisionLog::query()->distinct()->orderBy('reason')->pluck('reason', 'reason')->all()),
            Filter::make('subject')->schema([TextInput::make('user_id')->label('Subject id'), TextInput::make('action'), TextInput::make('resource_type')])
                ->query(fn (Builder $q, array $data): Builder => $q
                    ->when(filled($data['user_id'] ?? null), fn (Builder $q) => $q->where('user_id', (string) $data['user_id']))
                    ->when(filled($data['action'] ?? null), fn (Builder $q) => $q->where('action', $data['action']))
                    ->when(filled($data['resource_type'] ?? null), fn (Builder $q) => $q->where('resource_type', $data['resource_type']))),
            AuditLogResource::dateFilter(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListDecisionLogs::route('/')];
    }
}

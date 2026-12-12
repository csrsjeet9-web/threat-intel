<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Policies;

use App\Admin\AccessControl\ConditionBuilder;
use App\Admin\AccessControl\PolicyAdmin;
use App\Admin\AccessControl\Simulator;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AuthorizesWithAdminGate;
use App\Admin\Filament\Resources\Policies\Pages\CreateAccessPolicy;
use App\Admin\Filament\Resources\Policies\Pages\EditAccessPolicy;
use App\Admin\Filament\Resources\Policies\Pages\ListAccessPolicies;
use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Models\AccessPolicy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Database ABAC policies (access_policies). Conditions are built with the
 * structured builder or typed as JSON; either way they pass the module's
 * ConditionValidator before saving, and AccessPolicy bumps the version.
 */
class AccessPolicyResource extends Resource
{
    use AuthorizesWithAdminGate;

    protected static ?string $model = AccessPolicy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Access control';

    protected static ?string $navigationLabel = 'Policies';

    protected static ?string $recordTitleAttribute = 'key';

    protected static ?string $slug = 'policies';

    protected static ?int $navigationSort = 20;

    protected static function adminPermissions(): array
    {
        return [
            'viewAny' => 'policies.view',
            'view' => 'policies.view',
            'create' => 'policies.manage',
            'update' => 'policies.manage',
            'delete' => 'policies.manage',
        ];
    }

    /**
     * @return Builder<AccessPolicy>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<AccessPolicy> $query */
        $query = parent::getEloquentQuery();
        $gate = app(AdminGate::class);
        $admin = $gate->admin();
        if ($admin !== null && ! $gate->crossTenant($admin)) {
            $tenant = $gate->tenantOf($admin);
            // A tenant admin sees their tenant's policies and the global ones (read-only for them).
            $query->where(fn (Builder $q) => $tenant === null ? $q->whereNull('tenant_id') : $q->where('tenant_id', $tenant)->orWhereNull('tenant_id'));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        $gate = app(AdminGate::class);

        return $schema->components([
            Section::make('Rule')->columns(2)->schema([
                TextInput::make('key')->required()->maxLength(128)->regex('/^[a-z0-9][a-z0-9._-]{0,127}$/')
                    ->helperText('Lowercase slug. Shown in decisions as policy:<key>@v<version>.')
                    ->disabledOn('edit'),
                Select::make('effect')->options(['allow' => 'Allow', 'deny' => 'Deny'])->required()->default('allow'),
                TagsInput::make('actions')->required()->placeholder('view, update, or *')
                    ->helperText('Ability names, or * for all.'),
                TextInput::make('resource_type')->required()->default('*')->maxLength(128)
                    ->datalist(fn (): array => ['*', ...array_keys(app(Simulator::class)->resourceTypes())])
                    ->helperText("A morph-map alias, or *. '*' and 'admin-panel' need policies.manage-global."),
                TextInput::make('priority')->integer()->default(0)->minValue(-1000)->maxValue(1000),
                Toggle::make('enabled')->default(true)->inline(false),
                TextInput::make('tenant_id')->label('Tenant id (empty = every tenant)')->integer()->minValue(1)
                    ->visible(fn (): bool => $gate->crossTenant($gate->admin())),
                Textarea::make('description')->maxLength(500)->columnSpanFull(),
            ]),
            Section::make('Condition')->schema([
                ToggleButtons::make('condition_mode')->label('Editor')->inline()->live()
                    ->options(['builder' => 'Builder', 'json' => 'JSON'])->default('builder')->required(),
                Select::make('combinator')->label('Match')->options(['all' => 'All clauses (AND)', 'any' => 'Any clause (OR)'])->default('all')
                    ->visible(fn (Get $get): bool => $get('condition_mode') === 'builder'),
                Repeater::make('clauses')->label('Clauses (empty = always)')->default([])
                    ->visible(fn (Get $get): bool => $get('condition_mode') === 'builder')
                    ->columns(4)
                    ->schema([
                        Select::make('attr')->label('Attribute')->options(fn (): array => self::attributeOptions())->required()->searchable(),
                        Select::make('op')->label('Operator')->options(array_combine(ConditionBuilder::OPERATORS, ConditionBuilder::OPERATORS))->required(),
                        Select::make('kind')->label('Value is')->options([
                            'string' => 'text', 'number' => 'number', 'bool' => 'true/false', 'null' => 'null',
                            'list' => 'list (comma-separated)', 'attr' => 'another attribute',
                        ])->default('string')->required(),
                        TextInput::make('value')->maxLength(500),
                    ]),
                Textarea::make('condition_json')->label('Condition (JSON DSL)')->rows(10)
                    ->visible(fn (Get $get): bool => $get('condition_mode') === 'json')
                    ->helperText('e.g. {"all":[{"eq":[{"attr":"resource.department"},{"attr":"subject.department"}]}]}. Validated against abac.attributes.')
                    ->rule('json'),
            ]),
            Section::make()->schema([AdminActions::reasonField()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('key')
            ->columns([
                TextColumn::make('key')->searchable()->sortable(),
                TextColumn::make('effect')->badge()->color(fn (string $state): string => $state === 'deny' ? 'danger' : 'success'),
                TextColumn::make('actions')->badge(),
                TextColumn::make('resource_type')->sortable(),
                IconColumn::make('enabled')->boolean(),
                TextColumn::make('version')->prefix('v'),
                TextColumn::make('priority')->sortable(),
                TextColumn::make('tenant_id')->label('Tenant')->placeholder('all'),
                TextColumn::make('updated_by')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('effect')->options(['allow' => 'Allow', 'deny' => 'Deny']),
                TernaryFilter::make('enabled'),
                SelectFilter::make('resource_type')->options(fn (): array => AccessPolicy::query()->distinct()->orderBy('resource_type')->pluck('resource_type', 'resource_type')->all()),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('toggle')
                    ->label(fn (AccessPolicy $record): string => $record->enabled ? 'Disable' : 'Enable')
                    ->color(fn (AccessPolicy $record): string => $record->enabled ? 'warning' : 'success')
                    ->requiresConfirmation()->schema([AdminActions::reasonField()])
                    ->visible(fn (AccessPolicy $record): bool => app(AdminGate::class)->can('policies.manage', $record))
                    ->action(fn (AccessPolicy $record, array $data) => AdminActions::attempt(
                        fn () => app(PolicyAdmin::class)->setEnabled(AdminActions::admin(), AdminActions::reason($data), $record, ! $record->enabled),
                        'Policy updated',
                    )),
                Action::make('delete')->color('danger')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()->modalDescription('Deleting a policy changes access immediately. Disabling it is reversible.')
                    ->schema([AdminActions::reasonField()])
                    ->visible(fn (AccessPolicy $record): bool => app(AdminGate::class)->can('policies.manage', $record))
                    ->action(fn (AccessPolicy $record, array $data) => AdminActions::attempt(
                        fn () => app(PolicyAdmin::class)->delete(AdminActions::admin(), AdminActions::reason($data), $record),
                        'Policy deleted',
                    )),
            ]);
    }

    /**
     * attr paths from the abac.attributes catalog.
     *
     * @return array<string, string>
     */
    public static function attributeOptions(): array
    {
        $options = ['action' => 'action'];
        foreach ((array) config('abac.attributes', []) as $root => $names) {
            foreach ((array) $names as $name) {
                $path = $root.'.'.$name;
                $options[$path] = $path;
            }
        }

        return $options;
    }

    /**
     * Form state -> PolicyAdmin data (condition assembled from the active editor).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toPolicyData(array $data): array
    {
        if (($data['condition_mode'] ?? 'builder') === 'json') {
            $condition = json_decode((string) ($data['condition_json'] ?? 'null'), true);
        } else {
            /** @var list<array<string, mixed>> $clauses */
            $clauses = array_values((array) ($data['clauses'] ?? []));
            $condition = ConditionBuilder::toCondition((string) ($data['combinator'] ?? 'all'), $clauses);
        }

        return [
            'key' => $data['key'] ?? null,
            'description' => $data['description'] ?? null,
            'effect' => $data['effect'] ?? null,
            'actions' => array_values((array) ($data['actions'] ?? [])),
            'resource_type' => $data['resource_type'] ?? '*',
            'condition' => $condition,
            'priority' => (int) ($data['priority'] ?? 0),
            'enabled' => (bool) ($data['enabled'] ?? true),
            'tenant_id' => isset($data['tenant_id']) && $data['tenant_id'] !== '' ? (int) $data['tenant_id'] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function toFormData(AccessPolicy $policy): array
    {
        $builder = ConditionBuilder::fromCondition($policy->condition);

        return [
            'condition_mode' => $builder === null ? 'json' : 'builder',
            'combinator' => $builder['combinator'] ?? 'all',
            'clauses' => $builder['clauses'] ?? [],
            'condition_json' => json_encode(ConditionEvaluator::normalize($policy->condition), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccessPolicies::route('/'),
            'create' => CreateAccessPolicy::route('/create'),
            'edit' => EditAccessPolicy::route('/{record}/edit'),
        ];
    }
}

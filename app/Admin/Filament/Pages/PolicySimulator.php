<?php

declare(strict_types=1);

namespace App\Admin\Filament\Pages;

use App\Admin\AccessControl\Simulator;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminPageAccess;
use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Contracts\AccessSubject;
use BackedEnum;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use UnitEnum;

/**
 * "Why was this allowed/denied?": pick a subject, an action and a resource;
 * the real PDP decides (without logging) and every applicable policy is listed
 * with whether its condition matched.
 *
 * @property-read Schema $form
 */
class PolicySimulator extends Page
{
    use AdminPageAccess;

    protected static string $adminPermission = 'policies.simulate';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = 'Access control';

    protected static ?string $navigationLabel = 'Policy simulator';

    protected static ?int $navigationSort = 23;

    protected string $view = 'admin-panel.filament.policy-simulator';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->form->fill(['action' => 'view', 'resource_type' => null, 'mfa_level' => null, 'attributes' => []]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->columns(3)->schema([
                Select::make('subject_id')->label('Subject (user)')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->users($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => $this->userLabel($value)),
                TextInput::make('action')->required()->maxLength(64),
                Select::make('resource_type')->options(fn (): array => app(Simulator::class)->resourceTypes())->required(),
                TextInput::make('resource_id')->label('Resource id (empty = type-level check)')->maxLength(64),
                Select::make('mfa_level')->label('env.mfa_level')->options([0 => '0 none', 1 => '1 password', 2 => '2 second factor', 3 => '3 phishing-resistant'])
                    ->placeholder('as in this request'),
                KeyValue::make('attributes')->label('Resource attributes (type-level only)')->columnSpanFull(),
            ]),
        ]);
    }

    public function simulate(): void
    {
        $state = $this->form->getState();
        $this->error = null;
        $this->result = null;
        /** @var class-string<Model> $model */
        $model = config('admin-panel.user_model', 'App\\Models\\User');
        $subject = $model::query()->find($state['subject_id'] ?? null);
        $gate = app(AdminGate::class);
        $admin = $gate->admin();
        if (! $subject instanceof AccessSubject
            || ($admin !== null && ! $gate->crossTenant($admin) && ! ConditionEvaluator::same($gate->tenantOf($subject), $gate->tenantOf($admin)))) {
            $this->error = 'Unknown user.';

            return;
        }
        /** @var array<string, mixed> $attributes */
        $attributes = array_map(fn (mixed $v): mixed => is_string($v) && is_numeric($v) ? $v + 0 : $v, (array) ($state['attributes'] ?? []));
        try {
            $explained = app(Simulator::class)->explain(
                $subject,
                (string) $state['action'],
                (string) $state['resource_type'],
                filled($state['resource_id'] ?? null) ? (string) $state['resource_id'] : null,
                $attributes,
                isset($state['mfa_level']) && $state['mfa_level'] !== '' ? (int) $state['mfa_level'] : null,
            );
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->result = [
            'decision' => $explained['decision']->toArray(),
            'tenant_guard' => $explained['tenant_guard'],
            'policies' => $explained['policies'],
            'acl' => $explained['acl'],
            'context' => json_encode($explained['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @return array<int|string, string>
     */
    private function users(string $search): array
    {
        /** @var class-string<Model> $model */
        $model = config('admin-panel.user_model', 'App\\Models\\User');
        $gate = app(AdminGate::class);
        $admin = $gate->admin();

        return $model::query()
            ->when($admin !== null && ! $gate->crossTenant($admin), function ($q) use ($gate, $admin): void {
                $tenant = $admin === null ? null : $gate->tenantOf($admin);
                $tenant === null ? $q->whereNull('tenant_id') : $q->where('tenant_id', $tenant);
            })
            ->where(fn ($q) => $q->where('email', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->limit(20)->pluck('email', 'id')->all();
    }

    private function userLabel(mixed $id): ?string
    {
        /** @var class-string<Model> $model */
        $model = config('admin-panel.user_model', 'App\\Models\\User');
        $email = is_scalar($id) ? $model::query()->whereKey($id)->value('email') : null;

        return is_string($email) ? $email : null;
    }
}

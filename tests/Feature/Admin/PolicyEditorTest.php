<?php

use App\Admin\AccessControl\ConditionBuilder;
use App\Admin\AccessControl\PolicyAdmin;
use App\Admin\Filament\Resources\Policies\Pages\CreateAccessPolicy;
use App\Admin\Filament\Resources\Policies\Pages\EditAccessPolicy;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use App\Authorization\Models\AccessPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    $this->admin = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
});

function policyForm(array $overrides = []): array
{
    return array_merge([
        'key' => 'sales-reads-internal',
        'description' => 'Sales reads internal documents',
        'effect' => 'allow',
        'actions' => ['view'],
        'resource_type' => 'document',
        'priority' => 10,
        'enabled' => true,
        'condition_mode' => 'json',
        'condition_json' => '{"all":[{"eq":[{"attr":"resource.classification"},"internal"]},{"eq":[{"attr":"subject.department"},"sales"]}]}',
        'reason' => 'Ticket SEC-1: sales access',
    ], $overrides);
}

it('rejects conditions the module validator rejects', function (string $json) {
    Livewire::test(CreateAccessPolicy::class)
        ->fillForm(policyForm(['condition_json' => $json]))
        ->call('create')
        ->assertHasFormErrors(['condition_json']);

    expect(AccessPolicy::query()->count())->toBe(0);
})->with([
    'unknown attribute' => '{"eq":[{"attr":"subject.salary"},1]}',
    'unknown operator' => '{"regex":[{"attr":"subject.department"},".*"]}',
    'wrong arity' => '{"eq":[{"attr":"subject.department"}]}',
    'not json' => '{"eq": [',
]);

it('rejects a key that belongs to a config policy', function () {
    Livewire::test(CreateAccessPolicy::class)
        ->fillForm(policyForm(['key' => 'owner-full-access']))
        ->call('create')
        ->assertHasFormErrors(['condition_json']);
});

it('requires a reason', function () {
    Livewire::test(CreateAccessPolicy::class)
        ->fillForm(policyForm(['reason' => '']))
        ->call('create')
        ->assertHasFormErrors(['reason' => 'required']);
});

it('creates a policy from the builder, audited with actor and reason', function () {
    Livewire::test(CreateAccessPolicy::class)
        ->fillForm(policyForm([
            'condition_mode' => 'builder',
            'combinator' => 'all',
            'clauses' => [
                ['attr' => 'resource.classification', 'op' => 'eq', 'kind' => 'string', 'value' => 'internal'],
                ['attr' => 'subject.clearance', 'op' => 'gte', 'kind' => 'number', 'value' => '2'],
            ],
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $policy = AccessPolicy::query()->sole();
    expect($policy->condition)->toBe(['all' => [
        ['eq' => [['attr' => 'resource.classification'], 'internal']],
        ['gte' => [['attr' => 'subject.clearance'], 2]],
    ]])->and($policy->version)->toBe(1);

    $audit = AccessAuditLog::query()->where('event', 'policy.created')->sole();
    expect($audit->actor_id)->toBe((string) $this->admin->id)->and($audit->reason)->toBe('Ticket SEC-1: sales access');
});

it('bumps the version when the rule changes and round-trips the builder', function () {
    $policy = app(PolicyAdmin::class)->save($this->admin, 'Initial version', null, [
        'key' => 'p1', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
        'condition' => ['eq' => [['attr' => 'resource.status'], 'active']], 'priority' => 0, 'enabled' => true,
    ]);

    $page = Livewire::test(EditAccessPolicy::class, ['record' => $policy->getRouteKey()])
        ->assertSchemaStateSet(['condition_mode' => 'builder']);
    expect(array_values($page->get('data.clauses')))->toBe([['attr' => 'resource.status', 'op' => 'eq', 'kind' => 'string', 'value' => 'active']]);

    $page->fillForm(['condition_mode' => 'json', 'condition_json' => '{"eq":[{"attr":"resource.status"},"draft"]}', 'reason' => 'Drafts only now'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($policy->fresh()->version)->toBe(2)
        ->and(AccessAuditLog::query()->where('event', 'policy.updated')->value('reason'))->toBe('Drafts only now');
});

it('enables and disables with a reason and refuses "*" policies without manage-global', function () {
    $policy = app(PolicyAdmin::class)->save($this->admin, 'Initial version', null, [
        'key' => 'p2', 'effect' => 'deny', 'actions' => ['delete'], 'resource_type' => 'document', 'condition' => true,
    ]);
    app(PolicyAdmin::class)->setEnabled($this->admin, 'Pause during audit', $policy, false);
    expect($policy->fresh()->enabled)->toBeFalse()->and($policy->fresh()->version)->toBe(2);

    expect(fn () => app(PolicyAdmin::class)->save($this->admin, 'Global lock', null, [
        'key' => 'lock-all', 'effect' => 'deny', 'actions' => ['*'], 'resource_type' => '*', 'condition' => true,
    ]))->toThrow(AccessControlException::class);
    expect(fn () => app(PolicyAdmin::class)->save($this->admin, 'Self-promotion', null, [
        'key' => 'me-admin', 'effect' => 'allow', 'actions' => ['*'], 'resource_type' => 'admin-panel', 'condition' => true,
    ]))->toThrow(AccessControlException::class);
});

it('validates before saving even outside the form', function () {
    expect(fn () => app(PolicyAdmin::class)->save($this->admin, 'Bad one', null, [
        'key' => 'bad', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document', 'condition' => ['eq' => [['attr' => 'env.secret'], 1]],
    ]))->toThrow(ValidationException::class);
});

it('converts builder clauses to the DSL and back', function () {
    $condition = ConditionBuilder::toCondition('any', [
        ['attr' => 'subject.roles', 'op' => 'contains', 'kind' => 'string', 'value' => 'editor'],
        ['attr' => 'resource.status', 'op' => 'in', 'kind' => 'list', 'value' => 'draft, review'],
        ['attr' => 'resource.owner_id', 'op' => 'eq', 'kind' => 'attr', 'value' => 'subject.id'],
    ]);

    expect($condition)->toBe(['any' => [
        ['contains' => [['attr' => 'subject.roles'], 'editor']],
        ['in' => [['attr' => 'resource.status'], ['draft', 'review']]],
        ['eq' => [['attr' => 'resource.owner_id'], ['attr' => 'subject.id']]],
    ]])->and(ConditionBuilder::fromCondition($condition)['clauses'][1]['value'])->toBe('draft, review')
        ->and(ConditionBuilder::fromCondition(['not' => true]))->toBeNull();
});

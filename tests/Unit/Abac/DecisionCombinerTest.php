<?php

use App\Authorization\AclEntry;
use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Conditions\ConditionValidator;
use App\Authorization\Decision;
use App\Authorization\DecisionCombiner;
use App\Authorization\Effect;
use App\Authorization\Policy;

const ABAC_VIEW_BIT = 1;

function combinerCtx(): array
{
    return [
        'subject' => ['id' => 5, 'clearance' => 1, 'roles' => ['editor']],
        'resource' => ['owner_id' => 5, 'classification' => 'secret'],
        'env' => [],
        'action' => 'view',
    ];
}

function abacPolicy(string $key, Effect $effect, mixed $condition, int $priority = 0): Policy
{
    return new Policy($key, $effect, ['view'], '*', $condition, $priority);
}

function abacAce(int $id, Effect $effect, string $type = 'user', string $principal = '5', int $permissions = ABAC_VIEW_BIT, ?string $expires = null): AclEntry
{
    return new AclEntry((string) $id, $type, $principal, $permissions, $effect, $expires === null ? null : new DateTimeImmutable($expires));
}

function abacDecide(array $entries, array $policies): Decision
{
    $principals = ['user' => ['5'], 'role' => ['editor'], 'group' => []];

    return (new DecisionCombiner(new ConditionEvaluator))
        ->combine(combinerCtx(), $principals, ABAC_VIEW_BIT, $entries, $policies, new DateTimeImmutable('2026-11-22 12:00:00'));
}

it('denies by default when nothing matches', function () {
    expect(abacDecide([], [])->toArray())->toBe(['allowed' => false, 'reason' => Decision::DEFAULT_DENY, 'matched' => []]);
});

it('follows the documented evaluation order', function (array $entries, array $policies, bool $allowed, string $reason) {
    $decision = abacDecide($entries, $policies);

    expect($decision->allowed)->toBe($allowed)->and($decision->reason)->toBe($reason);
})->with([
    'ACL deny beats everything' => [
        [abacAce(1, Effect::Deny), abacAce(2, Effect::Allow)],
        [abacPolicy('owner', Effect::Allow, true)],
        false, Decision::ACL_DENY,
    ],
    'ABAC deny beats ACL allow' => [
        [abacAce(2, Effect::Allow)],
        [abacPolicy('clearance', Effect::Deny, ['lt' => [['attr' => 'subject.clearance'], 3]])],
        false, Decision::POLICY_DENY,
    ],
    'ABAC deny beats ABAC allow regardless of priority' => [
        [],
        [abacPolicy('owner', Effect::Allow, true, 1000), abacPolicy('freeze', Effect::Deny, true, -5)],
        false, Decision::POLICY_DENY,
    ],
    'ACL allow is reported before ABAC allow' => [
        [abacAce(2, Effect::Allow)],
        [abacPolicy('owner', Effect::Allow, true)],
        true, Decision::ACL_ALLOW,
    ],
    'ABAC allow alone' => [
        [],
        [abacPolicy('owner', Effect::Allow, ['eq' => [['attr' => 'resource.owner_id'], ['attr' => 'subject.id']]])],
        true, Decision::POLICY_ALLOW,
    ],
    'a broken policy fails closed even next to an allow' => [
        [abacAce(2, Effect::Allow)],
        [abacPolicy('owner', Effect::Allow, true), abacPolicy('broken', Effect::Allow, ['nope' => [1]])],
        false, Decision::POLICY_ERROR,
    ],
]);

it('ignores ACL entries that are expired, for other principals or other permissions', function () {
    $decision = abacDecide([
        abacAce(1, Effect::Allow, expires: '2026-11-22 11:59:59'),  // expired a second ago
        abacAce(2, Effect::Allow, principal: '6'),                  // someone else
        abacAce(3, Effect::Allow, permissions: 2),                  // update only
        abacAce(4, Effect::Deny, type: 'group', principal: 'finance'), // not a member
    ], []);

    expect($decision->reason)->toBe(Decision::DEFAULT_DENY);
});

it('honours role principals and future expiry', function () {
    $decision = abacDecide([abacAce(9, Effect::Allow, type: 'role', principal: 'editor', expires: '2026-11-23 00:00:00')], []);

    expect($decision->allowed)->toBeTrue()->and($decision->matched)->toBe(['acl:9']);
});

it('reports every matched rule id with its version', function () {
    $decision = abacDecide([], [
        new Policy('a', Effect::Deny, ['view'], '*', true, 0, 3),
        new Policy('b', Effect::Deny, ['view'], '*', true, 0, 1),
    ]);

    expect($decision->matched)->toBe(['policy:a@v3', 'policy:b@v1']);
});

it('matches policies on resource type, action and tenant', function () {
    $p = new Policy('x', Effect::Allow, ['view', 'update'], 'document', true, tenantId: '7');

    expect($p->appliesTo('document', 'view', '7'))->toBeTrue()
        ->and($p->appliesTo('invoice', 'view', '7'))->toBeFalse()
        ->and($p->appliesTo('document', 'delete', '7'))->toBeFalse()
        ->and($p->appliesTo('document', 'view', '8'))->toBeFalse();
});

it('validates policies against the attribute catalog', function () {
    $catalog = ['subject' => ['id'], 'resource' => ['owner_id'], 'env' => []];
    $validator = new ConditionValidator;

    expect($validator->validatePolicy([
        'key' => 'ok', 'effect' => 'allow', 'actions' => ['view'],
        'condition' => ['eq' => [['attr' => 'resource.owner_id'], ['attr' => 'subject.id']]],
    ], $catalog))->toBe([])
        ->and($validator->validatePolicy([
            'key' => 'typo', 'effect' => 'allow', 'actions' => ['view'],
            'condition' => ['eq' => [['attr' => 'resource.ownr_id'], ['attr' => 'subject.id']]],
        ], $catalog))->toHaveCount(1)
        ->and($validator->validatePolicy([
            'key' => 'Bad Key', 'effect' => 'permit', 'actions' => [], 'condition' => true,
        ], $catalog))->not->toBe([])
        ->and($validator->validatePolicy([
            'key' => 'in-scalar', 'effect' => 'deny', 'actions' => ['*'],
            'condition' => ['in' => [['attr' => 'subject.id'], 5]],
        ], $catalog))->toHaveCount(1);
});

it('applies list resource types exactly and treats an empty list as inert', function () {
    $listed = new Policy('admins', Effect::Allow, ['*'], ['document', 'invoice'], true);
    $none = new Policy('admins-none', Effect::Allow, ['*'], [], true);
    $wild = new Policy('lock', Effect::Deny, ['*'], '*', true);

    expect($listed->appliesTo('invoice', 'view', null))->toBeTrue()
        ->and($listed->appliesTo('admin-panel', 'view', null))->toBeFalse()   // a type added later is not covered
        ->and($listed->isWildcardType())->toBeFalse()
        ->and($none->appliesTo('document', 'view', null))->toBeFalse()
        ->and($wild->isWildcardType())->toBeTrue()
        ->and(Policy::fromArray(['key' => 'x', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => ['document'], 'condition' => true], 'config')->resourceTypes)
        ->toBe(['document']);
});

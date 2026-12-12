<?php

use App\Authorization\AccessControl;
use App\Authorization\Decision;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use App\Authorization\Models\AccessDecisionLog;
use App\Authorization\Models\AccessGroup;
use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;

uses(RefreshDatabase::class);

beforeEach(fn () => AbacFixtures::boot());

// Null tenants: null never equals null.

it('does not let a tenant-less admin reach tenant-less records while tenancy is on', function () {
    $admin = AbacFixtures::user()->forceFill(['tenant_id' => null]);
    $admin->save();
    $role = AccessGroup::query()->create(['tenant_id' => null, 'kind' => 'role', 'slug' => 'admin', 'name' => 'Admin']);
    $role->users()->attach($admin->id); // addMember refuses tenant-less members while tenancy is on
    $admin->forgetAccessAttributes();
    $owner = AbacFixtures::user();
    $orphan = AbacFixtures::document($owner, ['tenant_id' => null]);

    $decision = app(PolicyDecisionPoint::class)->decide($admin, 'view', $orphan);

    expect($admin->accessSubjectAttributes()['roles'])->toBe(['admin'])
        ->and($decision->reason)->toBe(Decision::TENANT_MISMATCH)
        ->and($owner->can('view', $orphan))->toBeFalse()             // owner in tenant 1, record has none
        ->and(Document::query()->whereAccessible($admin, 'view')->count())->toBe(0)
        ->and(fn () => app(AccessControl::class)->addMember($role, $admin))->toThrow(AccessControlException::class);
});

it('works for single-tenant apps once tenancy is switched off', function () {
    config(['abac.tenancy.enabled' => false]);
    $owner = AbacFixtures::user()->forceFill(['tenant_id' => null]);
    $owner->save();
    $doc = AbacFixtures::document($owner, ['tenant_id' => null]);

    expect($owner->can('update', $doc))->toBeTrue()
        ->and(AbacFixtures::user()->can('view', $doc))->toBeFalse()
        ->and(Document::query()->whereAccessible($owner, 'view')->pluck('id')->all())->toBe([$doc->id]);
});

it('never matches an unset owner against an unset subject attribute, in PHP or SQL', function () {
    config(['abac.policies' => [[
        'key' => 'unowned-public', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
        'condition' => ['all' => [
            ['is_null' => [['attr' => 'resource.owner_id']]],
            ['eq' => [['attr' => 'resource.classification'], 'public']],
        ]],
    ], [
        'key' => 'department-match', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
        'condition' => ['eq' => [['attr' => 'resource.department'], ['attr' => 'subject.department']]],
    ]]]);
    app(PolicyRepository::class)->flush();
    $noDept = AbacFixtures::user(attributes: ['department' => null]);
    $creator = AbacFixtures::user();
    $public = AbacFixtures::document($creator, ['owner_id' => null, 'classification' => 'public']);
    $noDeptDoc = AbacFixtures::document($creator, ['department' => null]);

    expect($noDept->can('view', $public))->toBeTrue()          // is_null is the explicit way
        ->and($noDept->can('view', $noDeptDoc))->toBeFalse()   // null department != null department
        ->and(Document::query()->whereAccessible($noDept, 'view')->pluck('id')->all())->toBe([$public->id]);
});

// Stock tenant-admin policy lists explicit resource types.

it('ships tenant-admin-full-access without a wildcard resource type', function () {
    $shipped = require config_path('abac.php');
    $policy = collect($shipped['policies'])->firstWhere('key', 'tenant-admin-full-access');

    expect($policy['resource_type'])->toBeArray()->not->toContain('*');
});

it('keeps a listed-types admin policy away from resource types added later', function () {
    $admin = AbacFixtures::user();
    $role = AccessGroup::query()->create(['tenant_id' => 1, 'kind' => 'role', 'slug' => 'admin', 'name' => 'Admin']);
    app(AccessControl::class)->addMember($role, $admin);
    $doc = AbacFixtures::document(AbacFixtures::user());

    expect($admin->can('delete', $doc))->toBeTrue()  // 'document' is listed in the fixture policy
        ->and($admin->can('manage', Document::class))->toBeTrue()
        ->and(collect(app(PolicyRepository::class)->applicable('invoice', 'view', '1'))->pluck('key')->all())
        ->toBe(['owner-full-access']);   // only the owner rule (reviewed wildcard) reaches a new type
});

it('warns about wildcard allow policies in abac:validate', function () {
    config(['abac.policies' => [[
        'key' => 'too-broad', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => '*', 'condition' => true,
    ]]]);
    app(PolicyRepository::class)->flush();

    $this->artisan('abac:validate')
        ->expectsOutputToContain("allow policy 'too-broad'")
        ->assertSuccessful();
});

// Environment overrides for simulators.

it('lets check() take an environment override without touching enforcement or the memo', function () {
    config(['abac.policies' => array_merge(AbacFixtures::basePolicies(), [[
        'key' => 'confidential-needs-mfa', 'effect' => 'deny', 'actions' => ['view'], 'resource_type' => 'document',
        'condition' => ['all' => [
            ['eq' => [['attr' => 'resource.classification'], 'confidential']],
            ['lt' => [['attr' => 'env.mfa_level'], 2]],
        ]],
    ]])]);
    app(PolicyRepository::class)->flush();
    $owner = AbacFixtures::user();
    $doc = AbacFixtures::document($owner, ['classification' => 'confidential']);
    $pdp = app(PolicyDecisionPoint::class);

    expect($pdp->decide($owner, 'view', $doc)->reason)->toBe(Decision::POLICY_DENY)        // memoised deny
        ->and($pdp->check($owner, 'view', $doc, [], ['mfa_level' => 2])->allowed)->toBeTrue()
        ->and($pdp->check($owner, 'view', $doc, [], ['mfa_level' => 1])->allowed)->toBeFalse()
        ->and($pdp->decide($owner, 'view', $doc)->allowed)->toBeFalse();                   // memo not polluted
});

// Tenant on audit and decision logs.

it('records the tenant on audit rows and decision rows', function () {
    $owner = AbacFixtures::user(tenant: 7);
    $friend = AbacFixtures::user(tenant: 7);
    $doc = AbacFixtures::document($owner);
    $team = AccessGroup::query()->create(['tenant_id' => 7, 'kind' => 'group', 'slug' => 'ops', 'name' => 'Ops']);
    app(AccessControl::class)->grant($doc, 'user', $friend->id, ['view'], $owner, 'review');
    app(AccessControl::class)->addMember($team, $friend, $owner, 'joined ops');
    AbacFixtures::user(tenant: 8)->can('view', $doc);  // cross-tenant probe, denied and logged

    $audit = AccessAuditLog::query()->orderBy('id')->get(['event', 'tenant_id']);
    expect($audit->pluck('tenant_id', 'event')->all())->toBe([
        'group.created' => '7', 'acl.granted' => '7', 'group.member_added' => '7',
    ])
        ->and(AccessDecisionLog::query()->where('allowed', false)->value('tenant_id'))->toBe('7')
        ->and(AccessAuditLog::query()->where('tenant_id', '8')->count())->toBe(0);
});

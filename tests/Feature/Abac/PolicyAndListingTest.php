<?php

use App\Authorization\AccessControl;
use App\Authorization\Effect;
use App\Authorization\Exceptions\UnsupportedQueryCondition;
use App\Authorization\Models\AccessGroup;
use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;

uses(RefreshDatabase::class);

function abacPolicies(array $extra): void
{
    config(['abac.policies' => array_merge(AbacFixtures::basePolicies(), $extra)]);
    app(PolicyRepository::class)->flush();
    app(PolicyDecisionPoint::class)->flush();
}

beforeEach(function () {
    AbacFixtures::boot();
    AbacFixtures::routes();
});

it('lets a mandatory deny policy override ownership and sharing', function () {
    abacPolicies([[
        'key' => 'clearance-required', 'effect' => 'deny', 'actions' => ['*'], 'resource_type' => 'document',
        'condition' => ['lt' => [['attr' => 'subject.clearance'], ['attr' => 'resource.clearance_required']]],
        'priority' => 200,
    ]]);
    $owner = AbacFixtures::user(attributes: ['clearance' => 1]);
    $cleared = AbacFixtures::user(attributes: ['clearance' => 3]);
    $secret = AbacFixtures::document($owner, ['clearance_required' => 3]);
    app(AccessControl::class)->grant($secret, 'user', $cleared->id, ['view'], null, 'need to know');

    $decision = app(PolicyDecisionPoint::class)->decide($owner, 'view', $secret);
    expect($decision->allowed)->toBeFalse()
        ->and($decision->reason)->toBe('policy_deny')
        ->and($decision->matched)->toBe(['policy:clearance-required@v1'])
        ->and($cleared->can('view', $secret))->toBeTrue();
});

it('applies environment attributes: MFA for confidential records', function () {
    abacPolicies([[
        'key' => 'confidential-needs-mfa', 'effect' => 'deny', 'actions' => ['view'], 'resource_type' => 'document',
        'condition' => ['all' => [
            ['eq' => [['attr' => 'resource.classification'], 'confidential']],
            ['lt' => [['attr' => 'env.mfa_level'], 2]],
        ]],
    ]]);
    $owner = AbacFixtures::user();
    $doc = AbacFixtures::document($owner, ['classification' => 'confidential']);

    $this->actingAs($owner)->getJson("/abac-docs/{$doc->id}")->assertNotFound();
    app(PolicyDecisionPoint::class)->flush();
    $this->actingAs($owner)->withSession(['auth.mfa_level' => 2])->getJson("/abac-docs/{$doc->id}")->assertOk();
});

it('shows a list endpoint only accessible rows, with an honest total', function () {
    $me = AbacFixtures::user();
    $mine = AbacFixtures::document($me);
    $shared = AbacFixtures::document(AbacFixtures::user());
    AbacFixtures::document(AbacFixtures::user());                // someone else's
    AbacFixtures::document(AbacFixtures::user(tenant: 2));       // other tenant
    app(AccessControl::class)->grant($shared, 'user', $me->id, ['view']);

    $response = $this->actingAs($me)->getJson('/abac-docs')->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$mine->id, $shared->id])
        ->and($response->json('total'))->toBe(2)
        ->and($response->json('data.0.can'))->toBe(['update' => true, 'delete' => true, 'share' => true])
        ->and($response->json('data.1.can'))->toBe(['update' => false, 'delete' => false, 'share' => false]);
});

it('keeps the list query constant-size (no N+1)', function () {
    $me = AbacFixtures::user();
    foreach (range(1, 30) as $i) {
        $doc = AbacFixtures::document($i % 2 ? $me : AbacFixtures::user());
        if ($i % 3 === 0) {
            app(AccessControl::class)->grant($doc, 'user', $me->id, ['view']);
        }
    }
    app(PolicyDecisionPoint::class)->flush();

    DB::enableQueryLog();
    $this->actingAs($me)->getJson('/abac-docs')->assertOk();
    $selects = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with(strtolower($q['query']), 'select'));

    expect($selects->count())->toBeLessThanOrEqual(5);
});

it('agrees with the PDP row by row for every action (no list leaks, no hidden rows)', function () {
    abacPolicies([
        [
            'key' => 'department-reads-internal', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
            'condition' => ['all' => [
                ['eq' => [['attr' => 'resource.classification'], 'internal']],
                ['eq' => [['attr' => 'resource.department'], ['attr' => 'subject.department']]],
            ]],
        ],
        [
            'key' => 'archived-is-read-only', 'effect' => 'deny', 'actions' => ['update', 'delete'], 'resource_type' => '*',
            'condition' => ['eq' => [['attr' => 'resource.status'], 'archived']],
        ],
        [
            'key' => 'clearance-required', 'effect' => 'deny', 'actions' => ['*'], 'resource_type' => 'document',
            'condition' => ['not' => ['gte' => [['attr' => 'subject.clearance'], ['attr' => 'resource.clearance_required']]]],
        ],
        [
            'key' => 'unowned-public-visible', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
            'condition' => ['all' => [
                ['is_null' => [['attr' => 'resource.owner_id']]],
                ['eq' => [['attr' => 'resource.classification'], 'public']],
            ]],
        ],
        [
            'key' => 'auditors-read-non-secret', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
            'condition' => ['all' => [
                ['contains' => [['attr' => 'subject.roles'], 'auditor']],
                ['not_in' => [['attr' => 'resource.classification'], ['secret']]],
                ['between' => [['attr' => 'resource.clearance_required'], 0, 2]],
            ]],
        ],
    ]);

    $users = collect([
        AbacFixtures::user(attributes: ['department' => 'finance', 'clearance' => 2]),
        AbacFixtures::user(attributes: ['department' => 'hr', 'clearance' => 0]),
        AbacFixtures::user(attributes: ['department' => null, 'clearance' => 3]),
        AbacFixtures::user(tenant: 2, attributes: ['department' => 'finance', 'clearance' => 3]),
    ]);
    $auditor = AccessGroup::query()->create(['tenant_id' => 1, 'kind' => 'role', 'slug' => 'auditor', 'name' => 'Auditor']);
    app(AccessControl::class)->addMember($auditor, $users[1]);

    mt_srand(42);
    $docs = collect();
    foreach (range(1, 40) as $i) {
        $owner = $users[mt_rand(0, 3)];
        $docs->push(AbacFixtures::document($owner, [
            'classification' => ['public', 'internal', 'confidential', 'secret'][mt_rand(0, 3)],
            'status' => ['active', 'archived'][mt_rand(0, 1)],
            'department' => ['finance', 'hr', null][mt_rand(0, 2)],
            'clearance_required' => mt_rand(0, 3),
            'owner_id' => mt_rand(0, 5) === 0 ? null : $owner->id,
        ]));
    }
    foreach ($docs->random(12) as $doc) {
        $grantee = $users->first(fn ($u) => $u->tenant_id === $doc->tenant_id && $u->id !== $doc->owner_id);
        if ($grantee) {
            app(AccessControl::class)->grant($doc, 'user', $grantee->id, ['view', 'update'], null, null, null,
                mt_rand(0, 3) === 0 ? Effect::Deny : Effect::Allow);
        }
    }
    app(PolicyDecisionPoint::class)->flush();

    $visible = 0;
    foreach ($users as $user) {
        foreach (['view', 'update', 'delete', 'share', 'export'] as $action) {
            $fromSql = Document::query()->whereAccessible($user, $action)->orderBy('id')->pluck('id')->all();
            $fromPdp = $docs->filter(fn ($d) => app(PolicyDecisionPoint::class)->check($user, $action, $d)->allowed)
                ->pluck('id')->sort()->values()->all();
            expect($fromSql)->toBe($fromPdp, "user {$user->id} action {$action}");
            $visible += count($fromSql);
        }
    }
    // The data set must exercise both outcomes, or the comparison proves nothing.
    expect($visible)->toBeGreaterThan(10)->toBeLessThan(40 * 4 * 5 / 2);
});

it('refuses to guess when a policy cannot be expressed in SQL', function () {
    abacPolicies([[
        'key' => 'office-network', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
        'condition' => ['ip_in' => [['attr' => 'resource.department'], ['10.0.0.0/8']]],
    ]]);

    Document::query()->whereAccessible(AbacFixtures::user(), 'view')->get();
})->throws(UnsupportedQueryCondition::class);

it('fails closed on a broken policy in both the PDP and the list query', function () {
    config(['abac.policies' => array_merge(AbacFixtures::basePolicies(), [[
        'key' => 'broken', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
        'condition' => ['regex' => [['attr' => 'resource.title'], '.*']],
    ]])]);
    app(PolicyRepository::class)->flush();
    $owner = AbacFixtures::user();
    $doc = AbacFixtures::document($owner);

    expect(app(PolicyDecisionPoint::class)->decide($owner, 'view', $doc)->reason)->toBe('policy_error')
        ->and(Document::query()->whereAccessible($owner, 'view')->count())->toBe(0)
        ->and($owner->can('update', $doc))->toBeTrue(); // the broken policy only covers 'view'
});

<?php

use App\Authorization\Abilities;
use App\Authorization\AuditTrail;
use App\Authorization\Exceptions\InvalidCondition;
use App\Authorization\Models\AccessAuditLog;
use App\Authorization\Models\AccessDecisionLog;
use App\Authorization\Models\AccessPolicy;
use App\Authorization\PolicyDecisionPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Only database policies here, so every change goes through AccessPolicy.
    AbacFixtures::boot([]);
    config(['abac.policy_sources' => ['database']]);
    $this->owner = AbacFixtures::user();
    $this->reader = AbacFixtures::user(attributes: ['department' => 'finance']);
    $this->doc = AbacFixtures::document($this->owner, ['department' => 'finance']);
    $this->policy = app(AuditTrail::class)->as($this->owner, 'finance can read finance docs', fn () => AccessPolicy::query()->create([
        'key' => 'department-read',
        'effect' => 'allow',
        'actions' => ['view'],
        'resource_type' => 'document',
        'condition' => ['eq' => [['attr' => 'resource.department'], ['attr' => 'subject.department']]],
    ]));
});

it('invalidates memoised decisions and the policy cache when a policy changes', function () {
    expect($this->reader->can('view', $this->doc))->toBeTrue()
        ->and(Cache::has('abac:policies'))->toBeTrue();

    app(AuditTrail::class)->as($this->owner, 'tighten', fn () => $this->policy->update(['enabled' => false]));

    expect(Cache::has('abac:policies'))->toBeFalse()
        ->and($this->reader->can('view', $this->doc))->toBeFalse()   // same request, memo flushed
        ->and(Document::query()->whereAccessible($this->reader, 'view')->count())->toBe(0);
});

it('applies a new deny policy immediately (ASVS 8.3.2)', function () {
    expect($this->reader->can('view', $this->doc))->toBeTrue();

    AccessPolicy::query()->create([
        'key' => 'freeze-finance', 'effect' => 'deny', 'actions' => ['*'], 'resource_type' => 'document',
        'condition' => ['eq' => [['attr' => 'resource.department'], 'finance']],
    ]);

    expect($this->reader->can('view', $this->doc))->toBeFalse();
});

it('versions policies and audits every change with before and after', function () {
    app(AuditTrail::class)->as($this->owner, 'include update', fn () => $this->policy->update(['actions' => ['view', 'update']]));

    $this->policy->refresh();
    $log = AccessAuditLog::query()->where('target_type', 'access_policies')->orderBy('id')->get();

    expect($this->policy->version)->toBe(2)
        ->and($log->pluck('event')->all())->toBe(['policy.created', 'policy.updated'])
        ->and($log[1]->reason)->toBe('include update')
        ->and($log[1]->actor_id)->toBe((string) $this->owner->id)
        ->and(json_decode((string) ($log[1]->before['actions'] ?? '[]'), true))->toBe(['view'])
        ->and($log[1]->after['actions'] ?? null)->toBe(['view', 'update'])
        ->and(app(PolicyDecisionPoint::class)->decide($this->reader, 'view', $this->doc)->matched)
        ->toBe(['policy:department-read@v2']);
});

it('rejects invalid or unknown-attribute policies at save time', function (array $condition) {
    AccessPolicy::query()->create([
        'key' => 'bad', 'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document', 'condition' => $condition,
    ]);
})->with([
    'unknown operator' => [['matches' => [['attr' => 'resource.title'], 'x']]],
    'typo in attribute' => [['eq' => [['attr' => 'resource.departmnet'], 'x']]],
])->throws(InvalidCondition::class);

it('keeps the audit and decision logs append-only', function () {
    $entry = AccessAuditLog::query()->firstOrFail();

    expect(fn () => $entry->update(['reason' => 'rewritten']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('logs denials, samples allows, and always logs denials on sensitive records', function () {
    config(['abac.audit.decisions.sample_deny' => 0.0]);
    $stranger = AbacFixtures::user();
    $secret = AbacFixtures::document($this->owner, ['classification' => 'secret']);

    $this->reader->can('view', $this->doc);   // allow, sample_allow = 0
    $stranger->can('view', $this->doc);       // deny, sample_deny = 0
    $stranger->can('view', $secret);          // deny on a sensitive record: always

    $logs = AccessDecisionLog::query()->get();
    expect($logs)->toHaveCount(1)
        ->and($logs[0]->resource_id)->toBe((string) $secret->id)
        ->and($logs[0]->allowed)->toBeFalse()
        ->and($logs[0]->sensitive)->toBeTrue()
        ->and($logs[0]->user_id)->toBe((string) $stranger->id);
});

it('does not log UI ability probes', function () {
    app(Abilities::class)->for(AbacFixtures::user(), $this->doc, ['view', 'update']);

    expect(AccessDecisionLog::query()->count())->toBe(0);
});

it('validates all policies from the console for CI', function () {
    $this->artisan('abac:validate')->expectsOutputToContain('1 ABAC policies valid.')->assertSuccessful();

    config(['abac.policies' => [['key' => 'oops', 'effect' => 'allow', 'actions' => ['view'], 'condition' => ['eq' => [['attr' => 'subject.nope'], 1]]]]]);
    $this->artisan('abac:validate')->assertFailed();
});

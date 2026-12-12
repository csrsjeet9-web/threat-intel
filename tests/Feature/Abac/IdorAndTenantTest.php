<?php

use App\Authorization\AccessControl;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessControlEntry;
use App\Authorization\Models\AccessGroup;
use App\Authorization\PolicyDecisionPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;

uses(RefreshDatabase::class);

beforeEach(function () {
    AbacFixtures::boot();
    AbacFixtures::routes();
});

it('returns 404 when a user changes the id in the URL to someone else\'s record (IDOR)', function () {
    $alice = AbacFixtures::user();
    $bob = AbacFixtures::user();
    $alicesDoc = AbacFixtures::document($alice, ['title' => 'alice private']);
    $bobsDoc = AbacFixtures::document($bob);

    $this->actingAs($bob)->getJson("/abac-docs/{$bobsDoc->id}")->assertOk();
    $this->actingAs($bob)->getJson("/abac-docs/{$alicesDoc->id}")->assertNotFound()->assertDontSee('alice private');
    $this->actingAs($bob)->patchJson("/abac-docs/{$alicesDoc->id}", ['title' => 'pwned'])->assertNotFound();
    $this->actingAs($bob)->deleteJson("/abac-docs/{$alicesDoc->id}")->assertNotFound();

    expect($alicesDoc->fresh()?->title)->toBe('alice private');
});

it('answers a missing record and a forbidden record the same way', function () {
    $doc = AbacFixtures::document(AbacFixtures::user());
    $mallory = AbacFixtures::user();

    $forbidden = $this->actingAs($mallory)->getJson("/abac-docs/{$doc->id}");
    $missing = $this->actingAs($mallory)->getJson('/abac-docs/999999');

    expect($forbidden->status())->toBe(404)->and($missing->status())->toBe(404);
});

it('rejects guests', function () {
    $doc = AbacFixtures::document(AbacFixtures::user());

    $this->getJson("/abac-docs/{$doc->id}")->assertUnauthorized();
});

it('isolates tenants even for tenant admins', function () {
    $adminA = AbacFixtures::user(tenant: 1);
    $role = AccessGroup::query()->create(['tenant_id' => 1, 'kind' => 'role', 'slug' => 'admin', 'name' => 'Admin']);
    app(AccessControl::class)->addMember($role, $adminA);
    $docA = AbacFixtures::document(AbacFixtures::user(tenant: 1));
    $docB = AbacFixtures::document(AbacFixtures::user(tenant: 2));

    $this->actingAs($adminA)->getJson("/abac-docs/{$docA->id}")->assertOk();
    $this->actingAs($adminA)->getJson("/abac-docs/{$docB->id}")->assertNotFound();
    $ids = collect($this->actingAs($adminA)->getJson('/abac-docs')->json('data'))->pluck('id');
    expect($ids->all())->toBe([$docA->id]);
});

it('lets the tenant guard beat an ACL allow row written directly to the database', function () {
    $intruder = AbacFixtures::user(tenant: 1);
    $docB = AbacFixtures::document(AbacFixtures::user(tenant: 2));
    AccessControlEntry::query()->create([
        'tenant_id' => 2, 'resource_type' => 'document', 'resource_id' => (string) $docB->id,
        'principal_type' => 'user', 'principal_id' => (string) $intruder->id, 'permissions' => 15, 'effect' => 'allow',
    ]);

    $decision = app(PolicyDecisionPoint::class)->decide($intruder, 'view', $docB);

    expect($decision->reason)->toBe('tenant_mismatch')
        ->and(Document::query()->whereAccessible($intruder, 'view')->pluck('id')->all())->toBe([]);
});

it('refuses to share a record with a user or role in another tenant', function () {
    $owner = AbacFixtures::user(tenant: 1);
    $doc = AbacFixtures::document($owner);
    $outsider = AbacFixtures::user(tenant: 2);
    AccessGroup::query()->create(['tenant_id' => 2, 'kind' => 'role', 'slug' => 'editor', 'name' => 'Editor']);

    expect(fn () => app(AccessControl::class)->grant($doc, 'user', $outsider->id, ['view'], $owner))
        ->toThrow(AccessControlException::class, 'another tenant')
        ->and(fn () => app(AccessControl::class)->grant($doc, 'role', 'editor', ['view'], $owner))
        ->toThrow(AccessControlException::class, 'in this tenant');
});

it('does not let a user of one tenant use role memberships from another tenant', function () {
    $user = AbacFixtures::user(tenant: 1);
    $foreignRole = AccessGroup::query()->create(['tenant_id' => 2, 'kind' => 'role', 'slug' => 'admin', 'name' => 'Admin']);
    $foreignRole->users()->attach($user->id); // bypassing addMember's tenant check on purpose
    $user->forgetAccessAttributes();

    expect($user->accessSubjectAttributes()['roles'])->toBe([]);
});

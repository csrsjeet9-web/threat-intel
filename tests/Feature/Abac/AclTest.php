<?php

use App\Authorization\AccessControl;
use App\Authorization\Effect;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use App\Authorization\Models\AccessGroup;
use App\Authorization\PolicyDecisionPoint;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;

uses(RefreshDatabase::class);

beforeEach(function () {
    AbacFixtures::boot();
    $this->acl = app(AccessControl::class);
    $this->owner = AbacFixtures::user();
    $this->friend = AbacFixtures::user();
    $this->doc = AbacFixtures::document($this->owner);
});

it('grants and revokes access to one record', function () {
    expect($this->friend->can('view', $this->doc))->toBeFalse();

    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view', 'comment'], $this->owner, 'Review the draft');

    expect($this->friend->can('view', $this->doc))->toBeTrue()
        ->and($this->friend->can('comment', $this->doc))->toBeTrue()
        ->and($this->friend->can('update', $this->doc))->toBeFalse();

    $remaining = $this->acl->revoke($this->doc, 'user', $this->friend->id, ['comment'], $this->owner, 'done');
    expect($remaining)->toBe(['view'])
        ->and($this->friend->can('comment', $this->doc))->toBeFalse()
        ->and($this->friend->can('view', $this->doc))->toBeTrue();

    $this->acl->revoke($this->doc, 'user', $this->friend->id, null, $this->owner);
    expect($this->friend->can('view', $this->doc))->toBeFalse()
        ->and($this->acl->entriesFor($this->doc))->toHaveCount(0);
});

it('stops honouring a grant when it expires', function () {
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view'], $this->owner, 'one day', now()->addDay());
    expect($this->friend->can('view', $this->doc))->toBeTrue();

    $this->travel(25)->hours();
    app(PolicyDecisionPoint::class)->flush(); // a new request would start with an empty memo

    expect($this->friend->can('view', $this->doc))->toBeFalse()
        ->and(Document::query()->whereAccessible($this->friend, 'view')->count())->toBe(0);
});

it('refuses an expiry in the past', function () {
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view'], $this->owner, null, now()->subMinute());
})->throws(AccessControlException::class, 'future');

it('grants through roles and groups', function () {
    $team = AccessGroup::query()->create(['tenant_id' => 1, 'kind' => 'group', 'slug' => 'finance', 'name' => 'Finance']);
    $this->acl->addMember($team, $this->friend, null, 'joined finance');
    $this->acl->grant($this->doc, 'group', 'finance', ['view'], $this->owner);

    expect($this->friend->can('view', $this->doc))->toBeTrue();

    $this->acl->removeMember($team, $this->friend, null, 'left finance');
    expect($this->friend->can('view', $this->doc))->toBeFalse();
});

it('requires share permission to delegate', function () {
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view'], $this->owner);
    $third = AbacFixtures::user();

    $this->acl->grant($this->doc, 'user', $third->id, ['view'], $this->friend);
})->throws(AuthorizationException::class);

it('prevents privilege escalation: a sharer cannot grant what they do not have', function () {
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view', 'share'], $this->owner);
    $third = AbacFixtures::user();

    // allowed: friend has view
    $this->acl->grant($this->doc, 'user', $third->id, ['view'], $this->friend);
    expect($third->can('view', $this->doc))->toBeTrue();

    // refused: friend does not have delete (and cannot give it to themselves either)
    expect(fn () => $this->acl->grant($this->doc, 'user', $third->id, ['delete'], $this->friend))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $this->acl->grant($this->doc, 'user', $this->friend->id, ['delete'], $this->friend))
        ->toThrow(AuthorizationException::class);
});

it('does not let a sharer lock the owner out with a deny entry', function () {
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view', 'share'], $this->owner);

    $this->acl->grant($this->doc, 'user', $this->owner->id, ['view'], $this->friend, 'mine now', null, Effect::Deny);
})->throws(AccessControlException::class, 'owner');

it('lets an explicit ACL deny override an allow from a role', function () {
    $role = AccessGroup::query()->create(['tenant_id' => 1, 'kind' => 'role', 'slug' => 'admin', 'name' => 'Admin']);
    $this->acl->addMember($role, $this->friend);
    expect($this->friend->can('view', $this->doc))->toBeTrue();

    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view'], null, 'conflict of interest', null, Effect::Deny);

    expect($this->friend->can('view', $this->doc))->toBeFalse()
        ->and($this->friend->can('update', $this->doc))->toBeTrue()
        ->and(Document::query()->whereAccessible($this->friend, 'view')->count())->toBe(0);
});

it('merges repeated grants into one entry and lists permissions for a sharing UI', function () {
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view'], $this->owner);
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['comment'], $this->owner);

    $entries = $this->acl->entriesFor($this->doc);
    expect($entries)->toHaveCount(1)
        ->and($entries->first()?->permissionNames())->toBe(['view', 'comment'])
        ->and($this->acl->effectivePermissions($this->friend, $this->doc))->toBe(['view', 'comment']);
});

it('rejects unknown permissions and principal types', function () {
    expect(fn () => $this->acl->grant($this->doc, 'user', $this->friend->id, ['launch-missiles'], $this->owner))
        ->toThrow(AccessControlException::class)
        ->and(fn () => $this->acl->grant($this->doc, 'robot', '1', ['view'], $this->owner))
        ->toThrow(AccessControlException::class);
});

it('audits grants and revokes with actor and reason', function () {
    $this->acl->grant($this->doc, 'user', $this->friend->id, ['view'], $this->owner, 'Review the draft');
    $this->acl->revoke($this->doc, 'user', $this->friend->id, null, $this->owner, 'Review finished');

    $log = AccessAuditLog::query()->where('target_type', 'access_control_entries')->orderBy('id')->get();
    expect($log->pluck('event')->all())->toBe(['acl.granted', 'acl.revoked'])
        ->and($log->pluck('actor_id')->unique()->all())->toBe([(string) $this->owner->id])
        ->and($log->pluck('reason')->all())->toBe(['Review the draft', 'Review finished'])
        ->and($log[1]->before['principal_id'] ?? null)->toBe((string) $this->friend->id);
});

it('can require a reason for every access change', function () {
    config(['abac.audit.require_reason' => true]);

    expect(fn () => $this->acl->grant($this->doc, 'user', $this->friend->id, ['view'], $this->owner))
        ->toThrow(AccessControlException::class, 'reason')
        ->and($this->acl->entriesFor($this->doc))->toHaveCount(0);
});

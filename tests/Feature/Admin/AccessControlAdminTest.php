<?php

use App\Admin\AccessControl\AclAdmin;
use App\Admin\AccessControl\GroupAdmin;
use App\Admin\Filament\Resources\Acl\Pages\ListAccessControlEntries;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use App\Authorization\Models\AccessControlEntry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\Abac\AbacFixtures;
use Tests\Support\Abac\Document;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    Relation::morphMap(['document' => Document::class]);
    $this->security = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    $this->owner = AdminFixtures::user();
    $this->friend = AdminFixtures::user();
});

it('grants through AccessControl, so the delegation rules apply to the admin', function () {
    $foreignDoc = AbacFixtures::document($this->owner);

    // The security-admin holds no "share" on someone else's record.
    expect(fn () => app(AclAdmin::class)->grant($this->security, 'Project handover', 'document', (string) $foreignDoc->id, 'user', (string) $this->friend->id, ['view']))
        ->toThrow(AuthorizationException::class);

    $ownDoc = AbacFixtures::document($this->security);
    $entry = app(AclAdmin::class)->grant($this->security, 'Project handover', 'document', (string) $ownDoc->id, 'user', (string) $this->friend->id, ['view'], expiresAt: now()->addDay());

    expect($this->friend->can('view', $ownDoc))->toBeTrue()
        ->and($entry->expires_at)->not->toBeNull()
        ->and(AccessAuditLog::query()->where('event', 'acl.granted')->sole()->reason)->toBe('Project handover');

    app(AclAdmin::class)->revoke($this->security, 'Handover done', $entry);
    expect(AccessControlEntry::query()->count())->toBe(0)
        ->and(AccessAuditLog::query()->where('event', 'acl.revoked')->sole()->actor_id)->toBe((string) $this->security->id);
});

it('refuses ACL grants into another tenant', function () {
    $doc = AbacFixtures::document($this->security);
    $foreigner = AdminFixtures::user(tenant: 2);

    expect(fn () => app(AclAdmin::class)->grant($this->security, 'Cross-tenant share', 'document', (string) $doc->id, 'user', (string) $foreigner->id, ['view']))
        ->toThrow(AccessControlException::class);
});

it('grants from the ACL browser and filters by principal', function () {
    $doc = AbacFixtures::document($this->security);

    Livewire::test(ListAccessControlEntries::class)
        ->callAction('grant', [
            'resource_type' => 'document', 'resource_id' => (string) $doc->id, 'principal_type' => 'user',
            'principal_id' => (string) $this->friend->id, 'permissions' => ['view', 'comment'], 'effect' => 'allow', 'reason' => 'Review request',
        ])
        ->assertHasNoActionErrors();

    $entry = AccessControlEntry::query()->sole();
    expect($entry->permissionNames())->toBe(['view', 'comment']);
    Livewire::test(ListAccessControlEntries::class)
        ->filterTable('principal', ['principal_type' => 'user', 'principal_id' => (string) $this->friend->id])
        ->assertCanSeeTableRecords([$entry]);
});

it('manages group membership but leaves admin roles to super-admins', function () {
    $team = AdminFixtures::role('editor');
    app(GroupAdmin::class)->addMember($this->security, 'Joins editorial', $team, $this->friend);
    $this->friend->forgetAccessAttributes();
    expect($this->friend->accessSubjectAttributes()['roles'])->toBe(['editor']);

    $superRole = AdminFixtures::role('super-admin');
    expect(fn () => app(GroupAdmin::class)->addMember($this->security, 'Self-promotion', $superRole, $this->security))
        ->toThrow(AccessControlException::class);
});

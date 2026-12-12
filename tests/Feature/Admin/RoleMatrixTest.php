<?php

use App\Admin\Accounts\AccountManager;
use App\Admin\Authorization\AdminGate;
use App\Admin\Authorization\AdminPolicies;
use App\Authorization\Exceptions\AccessControlException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(fn () => AdminFixtures::boot());

it('gives each admin role exactly the permissions of its row in the matrix', function (string $role) {
    $admin = AdminFixtures::signIn(AdminFixtures::admin($role));
    $gate = app(AdminGate::class);
    $matrix = config('admin-panel.roles');

    foreach (array_keys(config('admin-panel.permissions')) as $permission) {
        $expected = in_array('*', $matrix[$role], true) || in_array($permission, $matrix[$role], true);
        expect($gate->allows($admin, $permission))->toBe($expected, "{$role} / {$permission}");
    }
})->with(AdminFixtures::ROLES);

it('lets a role open only the screens its permissions cover', function (string $role, array $allowed, array $denied) {
    AdminFixtures::signIn(AdminFixtures::admin($role));

    foreach ($allowed as $url) {
        expect($this->get($url)->status())->toBe(200, "{$role} {$url}");
    }
    foreach ($denied as $url) {
        expect($this->get($url)->status())->toBeIn([403, 404], "{$role} {$url}");
    }
})->with([
    'support' => ['support', ['/admin', '/admin/users', '/admin/groups'], ['/admin/policies', '/admin/settings', '/admin/branding', '/admin/audit-log', '/admin/system', '/admin/acl-entries', '/admin/policy-simulator']],
    'config-admin' => ['config-admin', ['/admin', '/admin/settings', '/admin/branding', '/admin/feature-flags', '/admin/email-templates', '/admin/system'], ['/admin/users', '/admin/policies', '/admin/audit-log', '/admin/groups']],
    'security-admin' => ['security-admin', ['/admin/users', '/admin/policies', '/admin/policies/create', '/admin/groups', '/admin/acl-entries', '/admin/audit-log', '/admin/access-decisions', '/admin/policy-simulator', '/admin/settings', '/admin/system'], ['/admin/branding', '/admin/feature-flags', '/admin/email-templates']],
]);

it('enforces the matrix in the services, not only in the UI', function () {
    $support = AdminFixtures::signIn(AdminFixtures::admin('support'));
    $target = AdminFixtures::user();

    expect(fn () => app(AccountManager::class)->suspend($support, $target, 'Abuse report #12'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AccountManager::class)->resetMfa($support, $target, 'Lost phone #13'))->toThrow(AuthorizationException::class);

    app(AccountManager::class)->unlock($support, $target, 'Ticket #14: locked out');   // allowed for support
    expect($target->fresh()->failed_login_count)->toBe(0);
});

it('lets only a super-admin act on accounts that hold an admin role', function () {
    $security = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    $otherAdmin = AdminFixtures::admin('support');

    expect(fn () => app(AccountManager::class)->suspend($security, $otherAdmin, 'Testing protection'))->toThrow(AuthorizationException::class);

    $super = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));
    app(AccountManager::class)->suspend($super, $otherAdmin, 'Left the company');
    expect($otherAdmin->fresh()->isSuspended())->toBeTrue();
});

it('forbids acting on your own account', function () {
    $super = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));

    expect(fn () => app(AccountManager::class)->suspend($super, $super, 'Self-suspend test'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AccountManager::class)->resetMfa($super, $super, 'Self MFA reset'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AccountManager::class)->updateAttributes($super, $super, 'Self re-role', ['roles' => []]))->toThrow(AuthorizationException::class);
});

it('keeps admins inside their own tenant', function () {
    $security = AdminFixtures::signIn(AdminFixtures::admin('security-admin', tenant: 1));
    $foreign = AdminFixtures::user(tenant: 2);

    expect(app(AdminGate::class)->allows($security, 'users.suspend', $foreign))->toBeFalse();
    $this->get('/admin/users/'.$foreign->id.'/edit')->assertNotFound();   // filtered out of the query
});

it('only lets a super-admin hand out admin roles', function () {
    $security = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    AdminFixtures::role('super-admin');
    AdminFixtures::role('editor');
    $target = AdminFixtures::user();

    expect(fn () => app(AccountManager::class)->updateAttributes($security, $target, 'Promote', ['roles' => ['super-admin']]))
        ->toThrow(AccessControlException::class);

    app(AccountManager::class)->updateAttributes($security, $target, 'Joins editors', ['roles' => ['editor'], 'department' => 'sales', 'clearance' => 2]);
    $target->forgetAccessAttributes();
    expect($target->fresh()->accessSubjectAttributes())->toMatchArray(['roles' => ['editor'], 'department' => 'sales', 'clearance' => 2]);
});

it('generates valid ABAC policies from the matrix', function () {
    $this->artisan('abac:validate')->assertSuccessful();
    expect(collect(AdminPolicies::build(config('admin-panel')))->pluck('key'))
        ->toContain('admin-role-support', 'admin-requires-mfa', 'admin-protect-admins', 'admin-no-self-service', 'admin-never-impersonate-admins');
});

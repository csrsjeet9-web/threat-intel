<?php

use App\Admin\Authorization\AdminGate;
use App\Authorization\PolicyRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(fn () => AdminFixtures::boot());

/** Every panel URL that does not need a record. */
function adminUrls(): array
{
    return [
        '/admin', '/admin/users', '/admin/policies', '/admin/policies/create', '/admin/groups', '/admin/groups/create',
        '/admin/acl-entries', '/admin/feature-flags', '/admin/audit-log', '/admin/access-decisions',
        '/admin/policy-simulator', '/admin/settings', '/admin/branding', '/admin/email-templates', '/admin/system',
    ];
}

it('sends guests to the panel login', function () {
    foreach (adminUrls() as $url) {
        $this->get($url)->assertRedirect('/admin/login');
    }
});

it('refuses a signed-in user without an admin role on every panel URL', function () {
    AdminFixtures::signIn(AdminFixtures::user(mfa: true));

    foreach (adminUrls() as $url) {
        expect($this->get($url)->status())->toBeIn([403, 404], $url);
    }
});

it('does not let the stock tenant-admin wildcard policy into the panel', function () {
    // abac-acl's "tenant-admin-full-access" now lists resource types (none by default), but an app
    // may still widen it to '*'. The panel's deny guards must hold even then, so widen it here.
    config(['abac.policies' => array_map(
        fn (array $p): array => $p['key'] === 'tenant-admin-full-access' ? ['resource_type' => '*'] + $p : $p,
        (array) config('abac.policies'),
    )]);
    app(PolicyRepository::class)->flush();
    app(AdminGate::class)->flush();
    $tenantAdmin = AdminFixtures::user('admin', mfa: true);
    AdminFixtures::signIn($tenantAdmin);

    expect(app(AdminGate::class)->allows($tenantAdmin, 'admin.access'))->toBeFalse()
        ->and(app(AdminGate::class)->allows($tenantAdmin, 'users.suspend'))->toBeFalse();
    $this->get('/admin/users')->assertForbidden();
});

it('does not treat a main-app (web guard) login as a panel login', function () {
    $this->actingAs(AdminFixtures::admin('super-admin'), 'web');

    $this->get('/admin/users')->assertRedirect('/admin/login');
});

it('lets a super-admin with MFA open every panel URL', function () {
    AdminFixtures::signIn(AdminFixtures::admin('super-admin'));

    foreach (adminUrls() as $url) {
        expect($this->get($url)->status())->toBe(200, $url);
    }
});

it('sends an admin without MFA to the MFA set-up page and denies every other permission', function () {
    $admin = AdminFixtures::user('super-admin', mfa: false);
    AdminFixtures::signIn($admin);

    $this->get('/admin/users')->assertRedirect('/admin/multi-factor-authentication/set-up');
    expect(app(AdminGate::class)->allows($admin, 'admin.access'))->toBeTrue()
        ->and(app(AdminGate::class)->allows($admin, 'users.view'))->toBeFalse();
});

it('refuses suspended and locked admins', function () {
    $admin = AdminFixtures::admin('super-admin');
    $admin->forceFill(['suspended_at' => now()])->save();
    AdminFixtures::signIn($admin);
    $this->get('/admin')->assertForbidden();

    $admin->forceFill(['suspended_at' => null, 'locked_until' => now()->addHour()])->save();
    $this->get('/admin')->assertForbidden();
});

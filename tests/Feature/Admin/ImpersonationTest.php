<?php

use App\Admin\Accounts\AccountManager;
use App\Admin\Accounts\Impersonation;
use App\Admin\Authorization\AdminGate;
use App\Admin\Models\AdminImpersonation;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    Route::middleware('web')->get('/__app', fn () => '<!DOCTYPE html><html><body><p>app home</p></body></html>');
    $this->support = AdminFixtures::signIn(AdminFixtures::admin('support'));
    $this->target = AdminFixtures::user();
});

function impersonate($admin, $target, int $minutes = 10)
{
    return app(Impersonation::class)->start($admin, $target, 'Ticket #9: reproduce the bug', $minutes, session()->driver());
}

it('logs into the app as the user, audited, with a banner', function () {
    $record = impersonate($this->support, $this->target);

    expect(auth('web')->id())->toBe($this->target->id)
        ->and(auth('admin')->id())->toBe($this->support->id)
        ->and($record->expires_at->diffInMinutes($record->started_at, true))->toEqual(10.0);

    $this->get('/__app')->assertOk()->assertSee('data-admin-impersonation-banner', false)->assertSee('Stop impersonating');

    $audit = AccessAuditLog::query()->where('event', 'user.impersonation_started')->sole();
    expect($audit->actor_id)->toBe((string) $this->support->id)
        ->and($audit->target_id)->toBe((string) $this->target->id)
        ->and($audit->reason)->toBe('Ticket #9: reproduce the bug');
});

it('ends by itself when the time limit passes', function () {
    $record = impersonate($this->support, $this->target, 5);
    $this->travel(6)->minutes();

    $this->get('/__app')->assertRedirect('/');

    expect(auth('web')->id())->toBeNull()
        ->and($record->fresh()->end_reason)->toBe('expired')
        ->and(AccessAuditLog::query()->where('event', 'user.impersonation_ended')->exists())->toBeTrue();
});

it('caps the duration at the security setting and the config ceiling', function () {
    $record = impersonate($this->support, $this->target, 500);

    expect((int) round($record->started_at->diffInMinutes($record->expires_at, true)))->toBe(15);   // security.impersonation_minutes default
});

it('never impersonates a super-admin or any other admin account', function () {
    $super = AdminFixtures::admin('super-admin');
    $otherSupport = AdminFixtures::admin('support');
    $actingSuper = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));

    expect(fn () => impersonate($actingSuper, $super))->toThrow(AuthorizationException::class)
        ->and(fn () => impersonate($actingSuper, $otherSupport))->toThrow(AuthorizationException::class);
});

it('blocks super-admin targets in code even if the ABAC policy is removed', function () {
    config(['abac.policies' => array_values(array_filter(config('abac.policies'), fn ($p) => ! in_array($p['key'], ['admin-never-impersonate-admins', 'admin-protect-admins'], true)))]);
    app(PolicyRepository::class)->flush();
    app(PolicyDecisionPoint::class)->flush();
    $super = AdminFixtures::admin('super-admin');
    $actingSuper = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));
    expect(app(AdminGate::class)->allows($actingSuper, 'users.impersonate', $super))->toBeTrue();

    expect(fn () => impersonate($actingSuper, $super))->toThrow(AccessControlException::class);
    expect(AdminImpersonation::query()->count())->toBe(0);
});

it('refuses yourself, suspended accounts and roles without the permission', function () {
    $this->target->forceFill(['suspended_at' => now()])->save();
    expect(fn () => impersonate($this->support, $this->target))->toThrow(AccessControlException::class)
        ->and(fn () => impersonate($this->support, $this->support))->toThrow(AuthorizationException::class);

    $security = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    expect(fn () => impersonate($security, AdminFixtures::user()))->toThrow(AuthorizationException::class);
});

it('restores the admin\'s own app session when stopped', function () {
    auth('web')->login($this->support);
    impersonate($this->support, $this->target);
    expect(auth('web')->id())->toBe($this->target->id);

    $this->post('/admin-panel/impersonation/stop')->assertRedirect();

    expect(auth('web')->id())->toBe($this->support->id)
        ->and(AdminImpersonation::query()->sole()->end_reason)->toBe('stopped');
});

it('ends when the admin signs out of the panel or the account is suspended', function () {
    $record = impersonate($this->support, $this->target);
    auth('admin')->logout();
    $this->get('/__app')->assertRedirect('/');
    expect($record->fresh()->end_reason)->toBe('admin_logged_out');

    $security = AdminFixtures::admin('security-admin');
    $support = AdminFixtures::signIn(AdminFixtures::admin('support'));
    $target = AdminFixtures::user();
    $second = impersonate($support, $target);
    AdminFixtures::signIn($security);   // the panel guard only ever holds one admin; MFA context follows it
    app(AccountManager::class)->suspend($security, $target, 'Fraud investigation');
    AdminFixtures::signIn($support);
    $this->get('/__app');
    expect($second->fresh()->end_reason)->toBe('revoked')->and(auth('web')->id())->toBeNull();
});

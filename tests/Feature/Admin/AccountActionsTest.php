<?php

use App\Admin\Accounts\AccountManager;
use App\Admin\Accounts\Invitations;
use App\Admin\AdminServiceProvider;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Resources\Users\Pages\EditUser;
use App\Admin\Filament\Resources\Users\Pages\ListUsers;
use App\Admin\Models\SecurityEvent;
use App\Admin\Models\UserSession;
use App\Admin\Templates\TemplatedMail;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use App\Authorization\PolicyRepository;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    Route::middleware('web')->get('/__app', fn () => 'app home')->name('app.home');
    $this->security = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    $this->user = AdminFixtures::user();
    $this->accounts = app(AccountManager::class);
});

function addSession(User $user, string $id = 'sess-1'): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);
}

it('requires a reason for every account action', function () {
    expect(fn () => $this->accounts->suspend($this->security, $this->user, ''))->toThrow(AccessControlException::class)
        ->and(fn () => $this->accounts->unlock($this->security, $this->user, 'ok'))->toThrow(AccessControlException::class);
});

it('suspends (revoking sessions) and reactivates, audited', function () {
    addSession($this->user);
    $this->accounts->suspend($this->security, $this->user, 'Chargeback fraud #77');

    expect($this->user->fresh()->isSuspended())->toBeTrue()
        ->and(UserSession::query()->where('user_id', $this->user->id)->count())->toBe(0);
    $audit = AccessAuditLog::query()->where('event', 'user.suspended')->sole();
    expect($audit->actor_id)->toBe((string) $this->security->id)->and($audit->reason)->toBe('Chargeback fraud #77');

    $this->accounts->reactivate($this->security, $this->user->fresh(), 'Cleared by finance');
    expect($this->user->fresh()->isSuspended())->toBeFalse();
});

it('refuses a correct password for a suspended account and signs out a suspended session', function () {
    $this->user->forceFill(['suspended_at' => now()])->save();

    expect(fn () => Auth::guard('web')->attempt(['email' => $this->user->email, 'password' => 'password']))->toThrow(ValidationException::class);
    expect(SecurityEvent::query()->where('type', 'blocked_login')->count())->toBe(1);

    $this->actingAs($this->user, 'web')->get('/__app')->assertRedirect('/');
    expect(Auth::guard('web')->check())->toBeFalse();
});

it('locks an account after the configured number of failed logins, and unlocks it', function () {
    foreach (range(1, 10) as $i) {
        Auth::guard('web')->attempt(['email' => $this->user->email, 'password' => 'wrong-'.$i]);
    }

    $user = $this->user->fresh();
    expect($user->isLocked())->toBeTrue()
        ->and(SecurityEvent::query()->where('type', 'lockout')->count())->toBe(1)
        ->and(fn () => Auth::guard('web')->attempt(['email' => $user->email, 'password' => 'password']))->toThrow(ValidationException::class);

    $this->accounts->unlock($this->security, $user, 'Verified by phone');
    expect(Auth::guard('web')->attempt(['email' => $user->email, 'password' => 'password']))->toBeTrue()
        ->and($user->fresh()->failed_login_count)->toBe(0);
});

it('forces a password reset that the app enforces until the password changes', function () {
    Mail::fake();
    $this->accounts->forcePasswordReset($this->security, $this->user, 'Credential stuffing hit', sendLink: false);

    $this->actingAs($this->user->fresh(), 'web')->get('/__app')->assertRedirect();

    $fresh = $this->user->fresh();
    $fresh->password = 'a-new-long-password-1';
    $fresh->save();
    expect($fresh->fresh()->mustResetPassword())->toBeFalse();
});

it('resets MFA and revokes sessions', function () {
    $this->user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'has_email_authentication' => true])->save();
    addSession($this->user, 'a');
    addSession($this->user, 'b');

    $this->accounts->revokeSessions($this->security, $this->user, 'Lost laptop', 'a');
    expect(UserSession::query()->pluck('id')->all())->toBe(['b']);

    $this->accounts->resetMfa($this->security, $this->user->fresh(), 'Lost phone, identity verified');
    expect($this->user->fresh()->adminHasMultiFactor())->toBeFalse()
        ->and(UserSession::query()->count())->toBe(0);
});

it('runs account actions from the users table', function () {
    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$this->user])
        ->callTableAction('suspend', $this->user, ['reason' => 'Spam wave 12'])
        ->assertHasNoTableActionErrors();
    expect($this->user->fresh()->isSuspended())->toBeTrue();

    $other = AdminFixtures::user();
    Livewire::test(ListUsers::class)
        ->callTableAction('suspend', $other, ['reason' => ''])
        ->assertHasTableActionErrors(['reason' => 'required']);
});

it('edits ABAC attributes from the edit page, audited', function () {
    AdminFixtures::role('editor');

    Livewire::test(EditUser::class, ['record' => $this->user->getRouteKey()])
        ->fillForm(['roles' => ['editor'], 'department' => 'finance', 'clearance' => 3, 'reason' => 'Moved to finance'])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->user->forgetAccessAttributes();
    expect($this->user->fresh()->accessSubjectAttributes())->toMatchArray(['roles' => ['editor'], 'department' => 'finance', 'clearance' => 3]);
    $audit = AccessAuditLog::query()->where('event', 'user.attributes_updated')->sole();
    expect($audit->after['department'])->toBe('finance')->and($audit->reason)->toBe('Moved to finance');
});

it('invites with a signed, expiring, single-use link', function () {
    Mail::fake();
    $support = AdminFixtures::signIn(AdminFixtures::admin('support'));
    ['url' => $url] = app(Invitations::class)->invite($support, 'New hire onboarding', 'new@example.test', 'New Person');

    Mail::assertSent(TemplatedMail::class, fn (TemplatedMail $m) => $m->hasTo('new@example.test') && str_contains($m->rendered->html, 'invitation'));
    $this->get($url)->assertOk()->assertSee('new@example.test');
    $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();

    $this->post($url, ['password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery'])->assertRedirect('/');
    $created = User::query()->where('email', 'new@example.test')->sole();
    expect($created->tenant_id)->toBe(1)->and(Auth::guard('web')->id())->toBe($created->id);

    $this->get($url)->assertNotFound();   // used
});

it('expires invitation links', function () {
    Mail::fake();
    $support = AdminFixtures::signIn(AdminFixtures::admin('support'));
    ['url' => $url] = app(Invitations::class)->invite($support, 'New hire onboarding', 'late@example.test', 'Late');
    $this->travel(73)->hours();

    $this->get($url)->assertForbidden();
});

it('lets only users.attributes holders invite with roles, and only super-admins with admin roles', function () {
    Mail::fake();
    $support = AdminFixtures::signIn(AdminFixtures::admin('support'));
    AdminFixtures::role('editor');
    expect(fn () => app(Invitations::class)->invite($support, 'Onboarding', 'a@example.test', 'A', ['editor']))->toThrow(AuthorizationException::class);

    // A role that may invite and set attributes, but is not super-admin, still cannot hand out admin roles.
    config(['admin-panel.roles.support' => [...config('admin-panel.roles.support'), 'users.attributes']]);
    AdminServiceProvider::registerPolicies();
    app(PolicyRepository::class)->flush();
    app(AdminGate::class)->flush();
    AdminFixtures::role('security-admin');
    expect(fn () => app(Invitations::class)->invite($support, 'Onboarding', 'b@example.test', 'B', ['security-admin']))->toThrow(AccessControlException::class);
    app(Invitations::class)->invite($support, 'Onboarding', 'c@example.test', 'C', ['editor']);
    Mail::assertSentCount(1);
});

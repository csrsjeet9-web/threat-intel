<?php

use App\Admin\Accounts\AccountManager;
use App\Admin\Filament\Resources\Users\Pages\EditUser;
use App\Admin\Filament\Resources\Users\RelationManagers\SessionsRelationManager;
use App\Admin\Filament\Resources\Users\RelationManagers\TokensRelationManager;
use App\Admin\Http\Middleware\AdminSessionTimeout;
use App\Authorization\Models\AccessAuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    AdminFixtures::boot();
    $this->security = AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    $this->user = AdminFixtures::user();
});

it('lists and revokes database sessions from the user page', function () {
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'sess-a', 'user_id' => $this->user->id, 'ip_address' => '10.1.1.1', 'user_agent' => 'Firefox', 'payload' => 'secret-payload', 'last_activity' => time()]);

    Livewire::test(SessionsRelationManager::class, ['ownerRecord' => $this->user, 'pageClass' => EditUser::class])
        ->assertSee('10.1.1.1')
        ->assertDontSee('secret-payload')
        ->callTableAction('revoke', 'sess-a', ['reason' => 'Unknown device'])
        ->assertHasNoTableActionErrors();

    expect(DB::table('sessions')->count())->toBe(0)
        ->and(AccessAuditLog::query()->where('event', 'user.session_revoked')->exists())->toBeTrue();
});

it('lists and revokes Sanctum tokens when the app uses them', function () {
    if (! method_exists($this->user, 'tokens')) {
        $this->markTestSkipped('laravel/sanctum HasApiTokens not on the User model.');
    }
    $token = $this->user->createToken('ci-deploy')->accessToken;

    Livewire::test(TokensRelationManager::class, ['ownerRecord' => $this->user, 'pageClass' => EditUser::class])
        ->assertSee('ci-deploy')
        ->callTableAction('revoke', $token, ['reason' => 'Leaked in a log'])
        ->assertHasNoTableActionErrors();

    expect($this->user->tokens()->count())->toBe(0);
    $support = AdminFixtures::signIn(AdminFixtures::admin('support'));
    $other = $this->user->createToken('x')->accessToken;
    expect(fn () => app(AccountManager::class)->revokeToken($support, $this->user, 'Not allowed', $other->id))
        ->toThrow(AuthorizationException::class);
});

it('signs the admin out of the panel after the idle timeout', function () {
    $this->get('/admin/users')->assertOk();
    $this->travel(31)->minutes();

    $this->get('/admin/users')->assertRedirect('/admin/login');
    expect(auth('admin')->check())->toBeFalse()
        ->and(session()->has(AdminSessionTimeout::KEY))->toBeFalse();
});

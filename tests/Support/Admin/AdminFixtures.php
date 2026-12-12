<?php

declare(strict_types=1);

namespace Tests\Support\Admin;

use App\Admin\AdminServiceProvider;
use App\Admin\Authorization\AdminGate;
use App\Authorization\AccessControl;
use App\Authorization\Models\AccessGroup;
use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use App\Models\User;
use Filament\Facades\Filament;
use Tests\Support\Abac\AbacFixtures;

/**
 * Helpers for the admin-panel tests (on top of the abac-acl fixtures).
 */
final class AdminFixtures
{
    public const array ROLES = ['super-admin', 'security-admin', 'support', 'config-admin'];

    public static function boot(): void
    {
        AbacFixtures::boot();
        AdminServiceProvider::registerPolicies();
        config([
            'session.driver' => 'array',
            // No network in tests: the HIBP check is covered by Laravel itself.
            'admin-panel.settings.groups.security.fields.password_uncompromised.default' => false,
        ]);
        app(PolicyRepository::class)->flush();
        app(PolicyDecisionPoint::class)->flush();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public static function role(string $slug, ?int $tenant = 1): AccessGroup
    {
        return AccessGroup::query()->firstOrCreate(
            ['tenant_id' => $tenant, 'kind' => 'role', 'slug' => $slug],
            ['name' => ucwords(str_replace('-', ' ', $slug))],
        );
    }

    /**
     * @param  list<string>|string  $roles
     * @param  array<string, mixed>  $attributes
     */
    public static function user(array|string $roles = [], int $tenant = 1, bool $mfa = false, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['tenant_id' => $tenant] + ($mfa ? ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'] : []))->save();
        foreach ((array) $roles as $role) {
            app(AccessControl::class)->addMember(self::role($role, $tenant), $user, null, 'test fixture');
        }
        $user->forgetAccessAttributes();
        app(AdminGate::class)->flush();

        return $user;
    }

    /**
     * An admin with MFA enabled (so env.mfa_level is 2 when signed in on the panel guard).
     */
    public static function admin(string $role, int $tenant = 1): User
    {
        return self::user($role, $tenant, mfa: true);
    }

    /**
     * Sign in on the panel guard, as the Filament login would.
     */
    public static function signIn(User $user): User
    {
        auth()->guard((string) config('admin-panel.guard', 'admin'))->login($user);
        auth()->shouldUse((string) config('admin-panel.guard', 'admin'));
        app(AdminGate::class)->flush();

        return $user;
    }
}

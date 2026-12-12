<?php

declare(strict_types=1);

namespace App\Admin\Accounts;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Admin\Contracts\AdminManageable;
use App\Admin\Models\AdminImpersonation;
use App\Admin\Models\UserSession;
use App\Authorization\AccessControl;
use App\Authorization\AuditTrail;
use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessGroup;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Account administration. Every method authorises the admin through AdminGate
 * (so it is safe to call from anywhere, not only the panel), requires a reason
 * and writes an audit row with before/after.
 */
final class AccountManager
{
    public function __construct(
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
        private readonly AccessControl $access,
        private readonly Config $config,
    ) {}

    public function updateProfile(AccessSubject $admin, Model&AdminManageable $user, string $reason, string $name, string $email): void
    {
        $this->gate->authorize($admin, 'users.update', $user);
        $email = Str::lower(trim($email));
        validator(['name' => $name, 'email' => $email], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique($user->getTable(), 'email')->ignore($user->getKey())],
        ])->validate();
        $before = ['name' => $user->getAttribute('name'), 'email' => $user->getAttribute('email')];
        $this->audit->write($admin, $reason, 'user.profile_updated', $user->getTable(), $user->getKey(), $before, ['name' => $name, 'email' => $email], function () use ($user, $name, $email): void {
            $user->forceFill(['name' => $name, 'email' => $email]);
            if ($user->isDirty('email') && in_array('email_verified_at', array_keys($user->getAttributes()), true)) {
                $user->forceFill(['email_verified_at' => null]);
            }
            $user->save();
        });
    }

    /**
     * ABAC subject attributes. Roles are kind="role" access groups of the user's tenant.
     *
     * @param  array{department?: string|null, clearance?: int|null, tenant_id?: int|string|null, roles?: list<string>}  $attributes
     */
    public function updateAttributes(AccessSubject $admin, Model&AdminManageable $user, string $reason, array $attributes): void
    {
        $this->gate->authorize($admin, 'users.attributes', $user);
        $reason = AdminAudit::assertReason($reason);
        validator($attributes, [
            'department' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9 _.-]*$/'],
            'clearance' => ['nullable', 'integer', 'min:0', 'max:10'],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'roles' => ['array'],
            'roles.*' => ['string', 'max:64'],
        ])->validate();
        $tenantKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');

        if (array_key_exists('tenant_id', $attributes)
            && ! $this->sameTenant(ConditionEvaluator::normalize($attributes['tenant_id']), ConditionEvaluator::normalize($user->getAttribute($tenantKey)))
            && ! $this->gate->crossTenant($admin)) {
            throw AccessControlException::because('Only a cross-tenant admin can move an account to another tenant.');
        }

        $before = $this->attributeSnapshot($user);
        $this->audit->within($admin, $reason, function () use ($admin, $user, $attributes, $tenantKey, $before, $reason): void {
            $fill = [];
            foreach (['department', 'clearance'] as $key) {
                if (array_key_exists($key, $attributes)) {
                    $fill[$key] = $key === 'clearance' ? (int) $attributes[$key] : $attributes[$key];
                }
            }
            if (array_key_exists('tenant_id', $attributes)) {
                $fill[$tenantKey] = $attributes['tenant_id'];
            }
            $user->forceFill($fill)->save();
            $user->forgetAccessAttributes();

            if (array_key_exists('roles', $attributes)) {
                $this->syncRoles($admin, $user, array_values(array_unique($attributes['roles'])), $reason);
            }
            $user->forgetAccessAttributes();
            app(AuditTrail::class)->record('user.attributes_updated', $user->getTable(), (string) $user->getKey(), $before, $this->attributeSnapshot($user));
        });
        $this->gate->flush();
    }

    public function suspend(AccessSubject $admin, Model&AdminManageable $user, string $reason): void
    {
        $this->gate->authorize($admin, 'users.suspend', $user);
        $this->audit->write($admin, $reason, 'user.suspended', $user->getTable(), $user->getKey(), ['suspended_at' => null], fn () => ['suspended_at' => (string) now()], function () use ($user, $reason): void {
            $user->forceFill(['suspended_at' => now(), 'suspension_reason' => AdminAudit::assertReason($reason)])->save();
            $this->deleteSessions($user);
            AdminImpersonation::query()->active()->where('impersonated_id', (string) $user->getKey())
                ->update(['ended_at' => now(), 'end_reason' => 'revoked']);
        });
    }

    public function reactivate(AccessSubject $admin, Model&AdminManageable $user, string $reason): void
    {
        $this->gate->authorize($admin, 'users.suspend', $user);
        $before = ['suspended_at' => (string) $user->getAttribute('suspended_at')];
        $this->audit->write($admin, $reason, 'user.reactivated', $user->getTable(), $user->getKey(), $before, ['suspended_at' => null], function () use ($user): void {
            $user->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
        });
    }

    public function unlock(AccessSubject $admin, Model&AdminManageable $user, string $reason): void
    {
        $this->gate->authorize($admin, 'users.unlock', $user);
        $before = ['locked_until' => (string) $user->getAttribute('locked_until'), 'failed_login_count' => $user->getAttribute('failed_login_count')];
        $this->audit->write($admin, $reason, 'user.unlocked', $user->getTable(), $user->getKey(), $before, ['locked_until' => null, 'failed_login_count' => 0], function () use ($user): void {
            $user->forceFill(['locked_until' => null, 'failed_login_count' => 0])->save();
        });
    }

    public function forcePasswordReset(AccessSubject $admin, Model&AdminManageable $user, string $reason, bool $sendLink = true): void
    {
        $this->gate->authorize($admin, 'users.password-reset', $user);
        $this->audit->write($admin, $reason, 'user.password_reset_forced', $user->getTable(), $user->getKey(), null, ['link_sent' => $sendLink], function () use ($user, $sendLink): void {
            $user->forceFill(['password_reset_required_at' => now()])->save();
            $this->deleteSessions($user);
            if ($sendLink) {
                Password::broker()->sendResetLink(['email' => (string) $user->getAttribute('email')]);
            }
        });
    }

    public function resetMfa(AccessSubject $admin, Model&AdminManageable $user, string $reason): void
    {
        $this->gate->authorize($admin, 'users.mfa-reset', $user);
        $this->audit->write($admin, $reason, 'user.mfa_reset', $user->getTable(), $user->getKey(), ['had_mfa' => $user->adminHasMultiFactor()], ['had_mfa' => false], function () use ($user): void {
            $fill = ['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null, 'has_email_authentication' => false];
            // Fortify's two-factor columns, when the starter kit has them.
            foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $column) {
                if (Schema::hasColumn($user->getTable(), $column)) {
                    $fill[$column] = null;
                }
            }
            $user->forceFill($fill)->save();
            $this->deleteSessions($user);
        });
    }

    /** Revoke one session, or all of them (and every remember-me cookie) when $sessionId is null. */
    public function revokeSessions(AccessSubject $admin, Model&AdminManageable $user, string $reason, ?string $sessionId = null): int
    {
        $this->gate->authorize($admin, 'users.sessions', $user);

        return (int) $this->audit->write($admin, $reason, $sessionId === null ? 'user.sessions_revoked' : 'user.session_revoked', $user->getTable(), $user->getKey(), null,
            fn (?int $count): array => ['revoked' => $count, 'session' => $sessionId === null ? 'all' : substr(hash('sha256', $sessionId), 0, 12)],
            fn (): int => $this->deleteSessions($user, $sessionId),
        );
    }

    public function revokeToken(AccessSubject $admin, Model&AdminManageable $user, string $reason, int|string $tokenId): void
    {
        $this->gate->authorize($admin, 'users.tokens', $user);
        if (! method_exists($user, 'tokens')) {
            throw AccessControlException::because('API tokens are not enabled (laravel/sanctum HasApiTokens).');
        }
        /** @var Model|null $token */
        $token = $user->tokens()->whereKey($tokenId)->first();
        if ($token === null) {
            throw AccessControlException::because('Unknown token.');
        }
        $this->audit->write($admin, $reason, 'user.token_revoked', $user->getTable(), $user->getKey(), ['token_id' => $token->getKey(), 'name' => $token->getAttribute('name')], null, fn () => $token->delete());
    }

    /**
     * @return array<string, mixed>
     */
    public function attributeSnapshot(Model&AccessSubject $user): array
    {
        $user->forgetAccessAttributes();
        $attributes = $user->accessSubjectAttributes();

        return [
            'tenant_id' => $attributes['tenant_id'] ?? null,
            'department' => $attributes['department'] ?? null,
            'clearance' => $attributes['clearance'] ?? null,
            'roles' => $attributes['roles'] ?? [],
        ];
    }

    /**
     * Bookkeeping comparison ("is this a tenant change?"), not an access decision:
     * two unset tenants are the same tenant here. Access decisions use
     * ConditionEvaluator::same(), where null never equals null.
     */
    private function sameTenant(mixed $new, mixed $old): bool
    {
        return ($new === null && $old === null) || ConditionEvaluator::same($new, $old);
    }

    /**
     * @param  list<string>  $roles
     */
    private function syncRoles(AccessSubject $admin, Model&AdminManageable $user, array $roles, string $reason): void
    {
        $tenantKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
        $tenant = $user->getAttribute($tenantKey);
        $current = (array) ($user->accessSubjectAttributes()['roles'] ?? []);
        $privileged = (array) $this->config->get('admin-panel.privileged_roles', []);
        $isSuper = in_array('super-admin', (array) ($admin->accessSubjectAttributes()['roles'] ?? []), true);

        $add = array_values(array_diff($roles, $current));
        $remove = array_values(array_diff($current, $roles));
        foreach ([...$add, ...$remove] as $role) {
            if (in_array($role, $privileged, true) && ! $isSuper) {
                throw AccessControlException::because("Only a super-admin can assign or remove the '{$role}' role.");
            }
        }
        $groups = AccessGroup::query()->where('kind', 'role')
            ->when($tenant === null, fn ($q) => $q->whereNull('tenant_id'), fn ($q) => $q->where('tenant_id', $tenant))
            ->whereIn('slug', [...$add, ...$remove])->get()->keyBy('slug');
        foreach ($add as $slug) {
            $group = $groups->get($slug) ?? throw ValidationException::withMessages(['roles' => "No role '{$slug}' in this tenant."]);
            $this->access->addMember($group, $user, $admin, $reason);
        }
        foreach ($remove as $slug) {
            $group = $groups->get($slug);
            if ($group !== null) {
                $this->access->removeMember($group, $user, $admin, $reason);
            }
        }
    }

    private function deleteSessions(Model&AdminManageable $user, ?string $sessionId = null): int
    {
        $count = 0;
        if (Schema::hasTable('sessions')) {
            $count = UserSession::query()->where('user_id', $user->getKey())
                ->when($sessionId !== null, fn ($q) => $q->whereKey($sessionId))
                ->delete();
        }
        if ($sessionId === null && $user instanceof Authenticatable && $user->getRememberTokenName() !== '') {
            $user->setRememberToken(Str::random(60));
            $user->save();
        }

        return (int) $count;
    }
}

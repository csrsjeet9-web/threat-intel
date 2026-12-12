<?php

declare(strict_types=1);

namespace App\Admin\Authorization;

use App\Admin\Contracts\AdminManageable;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Decision;
use App\Authorization\PolicyDecisionPoint;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;

/**
 * The one place the admin panel asks "may this admin do X (to this record)?".
 * Every answer is a PolicyDecisionPoint::decide() on an AdminArea, so it is
 * logged (denials always), explainable in the simulator and governed by ABAC
 * policies like any other resource.
 *
 *   $gate->allows($admin, 'users.suspend', $user)
 *   $gate->authorize($admin, 'policies.manage', $policy)    // 403 on deny
 */
final class AdminGate
{
    /** @var array<string, Decision> */
    private array $memo = [];

    public function __construct(
        private readonly PolicyDecisionPoint $pdp,
        private readonly Config $config,
        private readonly AuthFactory $auth,
        private readonly Container $app,
    ) {}

    /** The admin signed in to the panel guard, if any. */
    public function admin(): ?AccessSubject
    {
        $user = $this->auth->guard($this->guardName())->user();

        return $user instanceof AccessSubject ? $user : null;
    }

    public function decide(?AccessSubject $admin, string $permission, ?Model $target = null): Decision
    {
        $this->assertKnown($permission);
        if ($admin === null) {
            return Decision::deny(Decision::UNAUTHENTICATED);
        }
        $memoKey = implode("\0", [$admin->accessSubjectId(), $permission, $target === null ? '' : $target::class, $target?->getKey() ?? '']);
        $memoize = $target === null || $target->exists;
        if ($memoize && isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }
        $area = $this->areaFor($admin, $target, $permission === 'admin.cross-tenant');
        $decision = $this->withMfaContext($admin, fn (): Decision => $this->pdp->decide($admin, $permission, $area));
        if ($memoize) {
            $this->memo[$memoKey] = $decision;
        }

        return $decision;
    }

    public function allows(?AccessSubject $admin, string $permission, ?Model $target = null): bool
    {
        return $this->decide($admin, $permission, $target)->allowed;
    }

    /** Shorthand for the signed-in admin. */
    public function can(string $permission, ?Model $target = null): bool
    {
        return $this->allows($this->admin(), $permission, $target);
    }

    /**
     * @throws AuthorizationException
     */
    public function authorize(?AccessSubject $admin, string $permission, ?Model $target = null): void
    {
        if ($this->decide($admin, $permission, $target)->denied()) {
            throw new AuthorizationException('This action is not allowed.');
        }
    }

    public function crossTenant(?AccessSubject $admin): bool
    {
        return $admin !== null && $this->allows($admin, 'admin.cross-tenant');
    }

    /** The admin's own tenant (null for single-tenant apps). */
    public function tenantOf(AccessSubject $subject): mixed
    {
        $key = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');

        return $subject->accessSubjectAttributes()[$key] ?? null;
    }

    /** Drop memoised answers (after a role change in the same request). */
    public function flush(): void
    {
        $this->memo = [];
        $this->pdp->flush();
    }

    /**
     * 'super-admin' | 'admin' | 'standard', from the account's roles in its own tenant.
     */
    public function classify(AccessSubject $account): string
    {
        $roles = (array) ($account->accessSubjectAttributes()['roles'] ?? []);
        if (in_array('super-admin', $roles, true)) {
            return 'super-admin';
        }
        $privileged = (array) $this->config->get('admin-panel.privileged_roles', []);

        return array_intersect($roles, $privileged) === [] ? 'standard' : 'admin';
    }

    private function areaFor(AccessSubject $admin, ?Model $target, bool $isCrossTenantCheck): AdminArea
    {
        $adminTenant = $this->tenantOf($admin);
        if ($target === null) {
            return new AdminArea(null, ['tenant_id' => $adminTenant]);
        }
        $tenantColumn = (string) $this->config->get('abac.tenancy.resource_attribute', 'tenant_id');
        $tenant = array_key_exists($tenantColumn, $target->getAttributes()) ? $target->getAttribute($tenantColumn) : $adminTenant;
        if (! $isCrossTenantCheck && $this->crossTenant($admin)) {
            // A cross-tenant admin acts "inside" every tenant; the tenant guard still
            // applies to everyone else.
            $tenant = $adminTenant;
        }
        $attributes = ['tenant_id' => $tenant];
        if ($target instanceof AccessSubject) {
            $attributes['owner_id'] = $target->getKey();
            $attributes['classification'] = $this->classify($target);
        }
        $key = $target->getKey();

        return new AdminArea(class_basename($target).':'.(is_scalar($key) ? (string) $key : ''), $attributes);
    }

    /**
     * env.mfa_level for this decision: the configured level when the admin is the
     * user signed in on the panel guard and has a second factor enabled. The panel
     * guard can only be signed into through the Filament login, which runs the MFA
     * challenge for every user with a factor enabled (remember-me is off).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function withMfaContext(AccessSubject $admin, Closure $callback): mixed
    {
        $request = $this->app->bound('request') ? $this->app->make('request') : null;
        if (! $request instanceof Request) {
            return $callback();
        }
        $had = $request->attributes->has('abac.mfa_level');
        $previous = $request->attributes->get('abac.mfa_level');
        $current = $this->admin();
        $verified = $current !== null
            && $current->accessSubjectId() === $admin->accessSubjectId()
            && $current instanceof AdminManageable
            && $current->adminHasMultiFactor();
        $request->attributes->set('abac.mfa_level', $verified ? (int) $this->config->get('admin-panel.mfa.level', 2) : 1);
        try {
            return $callback();
        } finally {
            $had ? $request->attributes->set('abac.mfa_level', $previous) : $request->attributes->remove('abac.mfa_level');
        }
    }

    private function assertKnown(string $permission): void
    {
        $catalog = (array) $this->config->get('admin-panel.permissions', []);
        if (! array_key_exists($permission, $catalog)) {
            throw new LogicException("Unknown admin permission '{$permission}': add it to admin-panel.permissions.");
        }
    }

    private function guardName(): string
    {
        return (string) $this->config->get('admin-panel.guard', 'admin');
    }
}

<?php

declare(strict_types=1);

namespace App\Admin\Features;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Admin\Models\FeatureFlagOverride;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Laravel\Pennant\Feature;
use Throwable;

/**
 * Feature flags on Laravel Pennant. Flags are declared in
 * config('admin-panel.features'); admins toggle them globally, per tenant or
 * per user. Resolution order: user > tenant > global > declared default.
 *
 * feature_flag_overrides is the source of truth; Pennant's store only caches
 * resolved values and is purged for the flag on every change, so a tenant
 * toggle reaches users whose value Pennant had already stored.
 *
 *   Feature::active('new-dashboard')            // current user
 *   Feature::for($user)->active('new-dashboard')
 */
final class FeatureFlags
{
    public function __construct(
        private readonly Config $config,
        private readonly AdminAudit $audit,
        private readonly AdminGate $gate,
    ) {}

    /**
     * @return array<string, array{description: string, default: bool}>
     */
    public function definitions(): array
    {
        $definitions = [];
        foreach ((array) $this->config->get('admin-panel.features', []) as $name => $definition) {
            $definition = (array) $definition;
            $definitions[(string) $name] = [
                'description' => (string) ($definition['description'] ?? ''),
                'default' => (bool) ($definition['default'] ?? false),
            ];
        }

        return $definitions;
    }

    public function register(): void
    {
        foreach (array_keys($this->definitions()) as $name) {
            Feature::define($name, fn (mixed $scope): bool => $this->resolve($name, $scope));
        }
    }

    public function resolve(string $name, mixed $scope): bool
    {
        $default = $this->definitions()[$name]['default'] ?? false;
        try {
            $overrides = FeatureFlagOverride::query()->where('feature', $name)->get();
        } catch (Throwable) {
            return $default;
        }
        $find = fn (string $type, ?string $id): ?FeatureFlagOverride => $overrides->first(
            fn (FeatureFlagOverride $o): bool => $o->scope_type === $type && $o->scope_id === $id,
        );
        if ($scope instanceof Model) {
            $key = $scope->getKey();
            $user = $find('user', is_scalar($key) ? (string) $key : null);
            if ($user !== null) {
                return $user->active;
            }
            $tenantKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
            $tenant = $scope->getAttribute($tenantKey);
            if (is_scalar($tenant)) {
                $tenantOverride = $find('tenant', (string) $tenant);
                if ($tenantOverride !== null) {
                    return $tenantOverride->active;
                }
            }
        }

        return $find('global', null)->active ?? $default;
    }

    public function set(AccessSubject $admin, string $reason, string $name, string $scopeType, ?string $scopeId, bool $active): FeatureFlagOverride
    {
        $this->gate->authorize($admin, 'features.manage');
        $this->assertDefined($name);
        if (! in_array($scopeType, FeatureFlagOverride::SCOPES, true)) {
            throw new InvalidArgumentException("Unknown scope '{$scopeType}'.");
        }
        $scopeId = $scopeType === 'global' ? null : $scopeId;
        if ($scopeType !== 'global' && ($scopeId === null || $scopeId === '')) {
            throw new InvalidArgumentException('A tenant or user override needs an id.');
        }
        $this->assertScopeAllowed($admin, $scopeType, $scopeId);
        $existing = FeatureFlagOverride::query()->where(['feature' => $name, 'scope_type' => $scopeType, 'scope_id' => $scopeId])->first();

        /** @var FeatureFlagOverride $override */
        $override = $this->audit->write(
            $admin, $reason, 'feature.set', 'feature_flag_overrides', "{$name}:{$scopeType}:".($scopeId ?? '*'),
            $existing === null ? null : ['active' => $existing->active],
            ['feature' => $name, 'scope_type' => $scopeType, 'scope_id' => $scopeId, 'active' => $active],
            fn (): FeatureFlagOverride => FeatureFlagOverride::query()->updateOrCreate(
                ['feature' => $name, 'scope_type' => $scopeType, 'scope_id' => $scopeId],
                ['active' => $active, 'updated_by' => $admin->accessSubjectId()],
            ),
        );
        Feature::purge($name);

        return $override;
    }

    public function clear(AccessSubject $admin, string $reason, FeatureFlagOverride $override): void
    {
        $this->gate->authorize($admin, 'features.manage');
        $this->assertScopeAllowed($admin, $override->scope_type, $override->scope_id);
        $this->audit->write(
            $admin, $reason, 'feature.cleared', 'feature_flag_overrides', "{$override->feature}:{$override->scope_type}:".($override->scope_id ?? '*'),
            ['active' => $override->active], null,
            fn () => $override->delete(),
        );
        Feature::purge($override->feature);
    }

    /**
     * A tenant admin (not cross-tenant) may only touch their own tenant and its users;
     * "everyone" is reserved for cross-tenant admins when tenants exist.
     */
    private function assertScopeAllowed(AccessSubject $admin, string $scopeType, ?string $scopeId): void
    {
        if ($this->gate->crossTenant($admin)) {
            return;
        }
        $tenant = $this->gate->tenantOf($admin);
        $tenantId = is_scalar($tenant) ? (string) $tenant : null;
        if ($scopeType === 'global' && $tenantId !== null) {
            throw AccessControlException::because('Only a cross-tenant admin can set a flag for everyone; set it for your tenant.');
        }
        if ($scopeType === 'tenant' && $scopeId !== $tenantId) {
            throw AccessControlException::because('You can only set flags for your own tenant.');
        }
        if ($scopeType === 'user') {
            /** @var class-string<Model> $model */
            $model = $this->config->get('admin-panel.user_model', 'App\\Models\\User');
            $user = $model::query()->find($scopeId);
            $key = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
            $userTenant = $user?->getAttribute($key);
            if ($user === null || (is_scalar($userTenant) ? (string) $userTenant : null) !== $tenantId) {
                throw AccessControlException::because('Unknown user in your tenant.');
            }
        }
    }

    private function assertDefined(string $name): void
    {
        if (! array_key_exists($name, $this->definitions())) {
            throw new InvalidArgumentException("Unknown feature '{$name}': declare it in admin-panel.features.");
        }
    }
}

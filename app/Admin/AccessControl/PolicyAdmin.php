<?php

declare(strict_types=1);

namespace App\Admin\AccessControl;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminArea;
use App\Admin\Authorization\AdminGate;
use App\Authorization\Conditions\ConditionValidator;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessPolicy;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Validation\ValidationException;

/**
 * Create/update/enable/disable/delete database policies from the panel.
 * Validation is the module's own ConditionValidator (the same one
 * AccessPolicy::saving and `abac:validate` run); AccessPolicy bumps the
 * version, audits before/after and flushes the policy cache.
 *
 * Escalation rules on top of policies.manage:
 *   - resource_type '*' or 'admin-panel' needs policies.manage-global (a deny there
 *     could lock everyone out, an allow could hand out admin rights);
 *   - an admin who is not cross-tenant can only write policies for their own tenant;
 *   - a database policy may not reuse the key of a code-reviewed config policy.
 */
final class PolicyAdmin
{
    public function __construct(
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
        private readonly ConditionValidator $validator,
        private readonly Config $config,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function errors(array $data): array
    {
        /** @var array<string, list<string>> $catalog */
        $catalog = (array) $this->config->get('abac.attributes', []);
        $errors = $this->validator->validatePolicy($data, $catalog);
        $configKeys = array_column((array) $this->config->get('abac.policies', []), 'key');
        if (isset($data['key']) && in_array($data['key'], $configKeys, true)) {
            $errors[] = "The key '{$data['key']}' belongs to a config policy; choose another.";
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $data  key, description, effect, actions, resource_type, condition, priority, enabled, tenant_id
     *
     * @throws ValidationException
     */
    public function save(AccessSubject $admin, string $reason, ?AccessPolicy $policy, array $data): AccessPolicy
    {
        $policy ??= new AccessPolicy;
        $crossTenant = $this->gate->crossTenant($admin);
        if (! $crossTenant) {
            $data['tenant_id'] = $this->gate->tenantOf($admin);
        }
        if ($policy->exists) {
            $this->authorizeWrite($admin, $policy);
        }
        $candidate = (new AccessPolicy)->forceFill(['tenant_id' => $data['tenant_id'] ?? null, 'resource_type' => $data['resource_type'] ?? '*']);
        $this->authorizeWrite($admin, $candidate);

        $data['actions'] = array_values(array_filter(array_map('strval', (array) ($data['actions'] ?? [])), fn (string $a): bool => $a !== ''));
        $check = $data + ['version' => $policy->version ?? 1];
        if ($policy->exists && ($data['key'] ?? $policy->key) === $policy->key) {
            $check['key'] = $policy->key;
        }
        $errors = $this->errors($check);
        if (! $policy->exists && AccessPolicy::query()->where('key', $data['key'] ?? '')->exists()) {
            $errors[] = 'A policy with this key already exists.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['condition' => $errors]);
        }

        return $this->audit->within($admin, $reason, function () use ($policy, $data): AccessPolicy {
            $policy->fill(array_intersect_key($data, array_flip(['key', 'description', 'effect', 'actions', 'resource_type', 'condition', 'priority', 'enabled', 'tenant_id'])));
            $policy->save();

            return $policy;
        });
    }

    public function setEnabled(AccessSubject $admin, string $reason, AccessPolicy $policy, bool $enabled): void
    {
        $this->authorizeWrite($admin, $policy);
        $this->audit->within($admin, $reason, function () use ($policy, $enabled): void {
            $policy->enabled = $enabled;
            $policy->save();
        });
    }

    public function delete(AccessSubject $admin, string $reason, AccessPolicy $policy): void
    {
        $this->authorizeWrite($admin, $policy);
        $this->audit->within($admin, $reason, fn () => $policy->delete());
    }

    /**
     * The policy's tenant must be the admin's (tenant guard, unless cross-tenant),
     * and '*' / 'admin-panel' policies need policies.manage-global.
     */
    private function authorizeWrite(AccessSubject $admin, AccessPolicy $policy): void
    {
        $this->gate->authorize($admin, 'policies.manage', $policy);
        if (in_array($policy->resource_type, ['*', AdminArea::TYPE], true) && ! $this->gate->allows($admin, 'policies.manage-global')) {
            throw AccessControlException::because("Policies for resource type '{$policy->resource_type}' need the policies.manage-global permission.");
        }
    }
}

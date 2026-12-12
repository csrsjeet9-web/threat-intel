<?php

declare(strict_types=1);

namespace App\Admin\AccessControl;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Authorization\AccessControl;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Contracts\ProtectedResource;
use App\Authorization\Effect;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessControlEntry;
use DateTimeInterface;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Grant and revoke ACL entries from the panel through the module's
 * AccessControl service (tenant checks, expiry rules, audit, cache flush).
 * With admin-panel.acl.delegate_as_actor (default) the admin is the delegating
 * actor, so they need "share" on the record and can only grant what they hold.
 */
final class AclAdmin
{
    public function __construct(
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
        private readonly AccessControl $access,
        private readonly Config $config,
    ) {}

    /**
     * @param  list<string>  $permissions
     */
    public function grant(
        AccessSubject $admin,
        string $reason,
        string $resourceType,
        string $resourceId,
        string $principalType,
        string $principalId,
        array $permissions,
        Effect $effect = Effect::Allow,
        ?DateTimeInterface $expiresAt = null,
    ): AccessControlEntry {
        $resource = $this->resource($resourceType, $resourceId);
        $this->gate->authorize($admin, 'acl.manage', $resource);
        $reason = AdminAudit::assertReason($reason);

        return $this->audit->within($admin, $reason, fn (): AccessControlEntry => $this->access->grant(
            $resource, $principalType, $principalId, $permissions, $this->actor($admin), $reason, $expiresAt, $effect,
        ));
    }

    /**
     * @param  list<string>|null  $permissions  null removes the whole entry
     * @return list<string> permissions left on the entry
     */
    public function revoke(AccessSubject $admin, string $reason, AccessControlEntry $entry, ?array $permissions = null): array
    {
        $resource = $this->resource($entry->resource_type, $entry->resource_id);
        $this->gate->authorize($admin, 'acl.manage', $resource);
        $reason = AdminAudit::assertReason($reason);

        return $this->audit->within($admin, $reason, fn (): array => $this->access->revoke(
            $resource, $entry->principal_type, $entry->principal_id, $permissions, $this->actor($admin), $reason, Effect::from($entry->effect),
        ));
    }

    public function resource(string $type, string $id): Model&ProtectedResource
    {
        $class = Relation::getMorphedModel($type);
        if ($class === null || ! is_a($class, ProtectedResource::class, true)) {
            throw AccessControlException::because("Unknown resource type '{$type}'.");
        }
        $model = $class::query()->find($id);
        if (! $model instanceof ProtectedResource) {
            throw AccessControlException::because("No {$type} #{$id}.");
        }

        return $model;
    }

    private function actor(AccessSubject $admin): ?AccessSubject
    {
        return (bool) $this->config->get('admin-panel.acl.delegate_as_actor', true) ? $admin : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Contracts\ProtectedResource;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessControlEntry;
use App\Authorization\Models\AccessGroup;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * ACL administration: share a record, revoke access, list who has access, and
 * manage role/group membership. Every change is audited (actor, reason,
 * before/after) and flushes the decision caches.
 *
 * When $actor is given (a user acting through the UI) the change is a
 * delegation and is checked:
 *   - the actor needs the "share" permission on the resource;
 *   - the actor can only grant permissions they hold themselves (no escalation);
 *   - the actor cannot add a deny entry against the resource owner (no lock-out);
 *   - the principal must be in the resource's tenant.
 * Pass $actor = null only from trusted code (seeders, console, admin back office
 * that authorised the operator separately).
 */
final class AccessControl
{
    public function __construct(
        private readonly PolicyDecisionPoint $pdp,
        private readonly Permissions $permissions,
        private readonly AuditTrail $audit,
        private readonly Config $config,
    ) {}

    /**
     * @param  list<string>  $permissions
     *
     * @throws AuthorizationException|AccessControlException
     */
    public function grant(
        ProtectedResource $resource,
        string $principalType,
        string|int $principalId,
        array $permissions,
        ?AccessSubject $actor = null,
        ?string $reason = null,
        ?DateTimeInterface $expiresAt = null,
        Effect $effect = Effect::Allow,
    ): AccessControlEntry {
        $resourceId = $this->resourceId($resource);
        $principalId = (string) $principalId;
        $mask = $this->permissions->mask($permissions);
        if ($mask === 0) {
            throw AccessControlException::because('Grant at least one permission.');
        }
        if ($expiresAt !== null && $expiresAt <= now()) {
            throw AccessControlException::because('expires_at must be in the future.');
        }
        $this->assertPrincipalType($principalType);
        $this->assertPrincipalInTenant($resource, $principalType, $principalId);

        if ($actor !== null) {
            $this->assertMay($actor, 'share', $resource);
            if ($effect === Effect::Allow) {
                foreach ($permissions as $permission) {
                    $this->assertMay($actor, $permission, $resource, "You cannot grant '{$permission}': you do not have it.");
                }
            } elseif ($principalType === 'user' && $this->isOwner($resource, $principalId)) {
                throw AccessControlException::because('A deny entry cannot target the owner of the record.');
            }
        }

        return $this->audit->as($actor, $reason, fn (): AccessControlEntry => DB::transaction(function () use ($resource, $resourceId, $principalType, $principalId, $mask, $effect, $expiresAt, $actor, $reason): AccessControlEntry {
            $entry = AccessControlEntry::query()
                ->where('resource_type', $resource->accessResourceType())
                ->where('resource_id', $resourceId)
                ->where('principal_type', $principalType)
                ->where('principal_id', $principalId)
                ->where('effect', $effect->value)
                ->lockForUpdate()
                ->first() ?? new AccessControlEntry([
                    'resource_type' => $resource->accessResourceType(),
                    'resource_id' => $resourceId,
                    'principal_type' => $principalType,
                    'principal_id' => $principalId,
                    'effect' => $effect->value,
                    'permissions' => 0,
                ]);
            $entry->permissions = ($entry->exists && ! $entry->expires_at?->isPast() ? $entry->permissions : 0) | $mask;
            $entry->expires_at = $expiresAt === null ? null : CarbonImmutable::instance($expiresAt);
            $entry->tenant_id = $this->tenantOf($resource);
            $entry->granted_by = $actor?->accessSubjectId() ?? $this->audit->actorId();
            $entry->reason = $reason;
            $entry->save();

            return $entry;
        }));
    }

    /**
     * Remove permissions (or the whole entry when $permissions is null).
     * Returns the permissions that remain on the entry.
     *
     * @param  list<string>|null  $permissions
     * @return list<string>
     *
     * @throws AuthorizationException
     */
    public function revoke(
        ProtectedResource $resource,
        string $principalType,
        string|int $principalId,
        ?array $permissions = null,
        ?AccessSubject $actor = null,
        ?string $reason = null,
        Effect $effect = Effect::Allow,
    ): array {
        $resourceId = $this->resourceId($resource);
        $this->assertPrincipalType($principalType);
        if ($actor !== null) {
            $this->assertMay($actor, 'share', $resource);
        }
        $mask = $permissions === null ? null : $this->permissions->mask($permissions);

        return $this->audit->as($actor, $reason, fn (): array => DB::transaction(function () use ($resource, $resourceId, $principalType, $principalId, $mask, $effect): array {
            $entry = AccessControlEntry::query()
                ->where('resource_type', $resource->accessResourceType())
                ->where('resource_id', $resourceId)
                ->where('principal_type', $principalType)
                ->where('principal_id', (string) $principalId)
                ->where('effect', $effect->value)
                ->lockForUpdate()
                ->first();
            if ($entry === null) {
                return [];
            }
            $remaining = $mask === null ? 0 : $entry->permissions & ~$mask;
            if ($remaining === 0) {
                $entry->delete();

                return [];
            }
            $entry->permissions = $remaining;
            $entry->save();

            return $this->permissions->names($remaining);
        }));
    }

    /**
     * Who has explicit access to this record (for a "Shared with" panel).
     * The caller must authorise viewing this list (e.g. 'share' on the resource).
     *
     * @return Collection<int, AccessControlEntry>
     */
    public function entriesFor(ProtectedResource $resource, bool $includeExpired = false): Collection
    {
        $query = AccessControlEntry::query()
            ->where('resource_type', $resource->accessResourceType())
            ->where('resource_id', $this->resourceId($resource))
            ->orderBy('effect')
            ->orderBy('principal_type')
            ->orderBy('principal_id');

        return $includeExpired ? $query->get() : $query->active()->get();
    }

    /**
     * The ACL permissions the subject effectively has on the resource, after all policies.
     *
     * @return list<string>
     */
    public function effectivePermissions(?AccessSubject $subject, ProtectedResource $resource): array
    {
        return array_values(array_filter(
            array_keys($this->permissions->map()),
            fn (string $permission): bool => $this->pdp->check($subject, $permission, $resource)->allowed,
        ));
    }

    /**
     * @throws AccessControlException
     */
    public function addMember(AccessGroup $group, Model&AccessSubject $user, ?AccessSubject $actor = null, ?string $reason = null): void
    {
        if ((bool) $this->config->get('abac.tenancy.enabled', true)) {
            $tenantKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
            $userTenant = ConditionEvaluator::normalize($user->accessSubjectAttributes()[$tenantKey] ?? null);
            if (! ConditionEvaluator::same($userTenant, ConditionEvaluator::normalize($group->tenant_id))) {
                throw AccessControlException::because('User and group must belong to the same tenant (and have one).');
            }
        }
        $this->audit->as($actor, $reason, function () use ($group, $user): void {
            $this->audit->assertReasonGiven();
            $group->users()->syncWithoutDetaching([$user->getKey()]);
            $this->audit->record('group.member_added', $group->getTable(), (string) $group->id, null, ['user_id' => $user->getKey()], $this->scalarOrNull($group->tenant_id));
        });
        $user->forgetAccessAttributes();
        $this->pdp->flush();
    }

    public function removeMember(AccessGroup $group, Model&AccessSubject $user, ?AccessSubject $actor = null, ?string $reason = null): void
    {
        $this->audit->as($actor, $reason, function () use ($group, $user): void {
            $this->audit->assertReasonGiven();
            $group->users()->detach([$user->getKey()]);
            $this->audit->record('group.member_removed', $group->getTable(), (string) $group->id, ['user_id' => $user->getKey()], null, $this->scalarOrNull($group->tenant_id));
        });
        $user->forgetAccessAttributes();
        $this->pdp->flush();
    }

    private function scalarOrNull(mixed $value): ?string
    {
        return is_int($value) || is_string($value) ? (string) $value : null;
    }

    private function resourceId(ProtectedResource $resource): string
    {
        $id = $resource->accessResourceId();
        if ($id === null) {
            throw AccessControlException::because('Save the record before sharing it.');
        }

        return $id;
    }

    private function assertPrincipalType(string $type): void
    {
        if (! in_array($type, AccessControlEntry::PRINCIPAL_TYPES, true)) {
            throw AccessControlException::because("Unknown principal type '{$type}'.");
        }
    }

    private function assertMay(AccessSubject $actor, string $action, ProtectedResource $resource, ?string $message = null): void
    {
        if ($this->pdp->decide($actor, $action, $resource)->denied()) {
            throw new AuthorizationException($message ?? "You may not {$action} this record.");
        }
    }

    private function assertPrincipalInTenant(ProtectedResource $resource, string $type, string $id): void
    {
        if (! (bool) $this->config->get('abac.tenancy.enabled', true)) {
            return;
        }
        $tenant = $this->tenantOf($resource);

        if ($type === 'user') {
            /** @var class-string<Model> $userModel */
            $userModel = $this->config->get('auth.providers.users.model');
            $user = $userModel::query()->find($id);
            if (! $user instanceof AccessSubject) {
                throw AccessControlException::because('Unknown user.');
            }
            $key = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
            $userTenant = ConditionEvaluator::normalize($user->accessSubjectAttributes()[$key] ?? null);
            if (! ConditionEvaluator::same($userTenant, $tenant)) {
                throw AccessControlException::because('Cannot share with a user in another tenant.');
            }

            return;
        }

        if ($tenant === null) {
            throw AccessControlException::because('This record has no tenant, so it cannot be shared while tenancy is on.');
        }
        $exists = AccessGroup::query()
            ->where('kind', $type)
            ->where('slug', $id)
            ->where('tenant_id', $tenant)
            ->exists();
        if (! $exists) {
            throw AccessControlException::because("No {$type} '{$id}' in this tenant.");
        }
    }

    private function tenantOf(ProtectedResource $resource): mixed
    {
        $key = (string) $this->config->get('abac.tenancy.resource_attribute', 'tenant_id');

        return $resource->accessResourceAttributes()[$key] ?? null;
    }

    private function isOwner(ProtectedResource $resource, string $userId): bool
    {
        $owner = $resource->accessResourceAttributes()['owner_id'] ?? null;

        return $owner !== null && ConditionEvaluator::same($owner, $userId);
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization\Models;

use App\Authorization\AclEntry;
use App\Authorization\AuditTrail;
use App\Authorization\Effect;
use App\Authorization\Permissions;
use App\Authorization\PolicyDecisionPoint;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One ACL row: PRINCIPAL (user/role/group) gets PERMISSIONS (bitmask) on one
 * RESOURCE, allow or deny, optionally until expires_at. Create and remove rows
 * through AccessControl::grant()/revoke(); direct changes are still audited and
 * flush the caches.
 *
 * @property int $id
 * @property int|string|null $tenant_id
 * @property string $resource_type
 * @property string $resource_id
 * @property string $principal_type
 * @property string $principal_id
 * @property int $permissions
 * @property string $effect
 * @property CarbonInterface|null $expires_at
 * @property string|null $granted_by
 * @property string|null $reason
 */
#[Fillable([
    'tenant_id', 'resource_type', 'resource_id', 'principal_type', 'principal_id',
    'permissions', 'effect', 'expires_at', 'granted_by', 'reason',
])]
#[Table(name: 'access_control_entries')]
class AccessControlEntry extends Model
{
    public const PRINCIPAL_TYPES = ['user', 'role', 'group'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'permissions' => 'integer',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<AccessControlEntry>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function toAclEntry(): AclEntry
    {
        return new AclEntry(
            id: (string) $this->id,
            principalType: $this->principal_type,
            principalId: $this->principal_id,
            permissions: $this->permissions,
            effect: Effect::from($this->effect),
            expiresAt: $this->expires_at?->toDateTimeImmutable(),
        );
    }

    /**
     * Permission names, for a sharing UI.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return app(Permissions::class)->names($this->permissions);
    }

    protected static function booted(): void
    {
        static::saving(function (AccessControlEntry $entry): void {
            app(AuditTrail::class)->assertReasonGiven();
            if (! in_array($entry->principal_type, self::PRINCIPAL_TYPES, true)) {
                throw new \InvalidArgumentException('principal_type must be one of: '.implode(', ', self::PRINCIPAL_TYPES));
            }
            if (Effect::tryFrom($entry->effect) === null) {
                throw new \InvalidArgumentException("effect must be 'allow' or 'deny'");
            }
        });
        static::created(fn (AccessControlEntry $entry) => app(AuditTrail::class)->recordModel('acl.granted', $entry, true));
        static::updated(fn (AccessControlEntry $entry) => app(AuditTrail::class)->recordModel('acl.changed', $entry));
        static::saved(function (AccessControlEntry $entry): void {
            app(PolicyDecisionPoint::class)->flush();
        });
        static::deleting(fn () => app(AuditTrail::class)->assertReasonGiven());
        static::deleted(function (AccessControlEntry $entry): void {
            app(AuditTrail::class)->recordModel('acl.revoked', $entry);
            app(PolicyDecisionPoint::class)->flush();
        });
    }
}

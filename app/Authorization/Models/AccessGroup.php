<?php

declare(strict_types=1);

namespace App\Authorization\Models;

use App\Authorization\AuditTrail;
use App\Authorization\PolicyDecisionPoint;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A named set of users inside a tenant. kind "role" = job function (editor,
 * admin); kind "group" = team or project. Both can be ACL principals by slug.
 * Add or remove members through AccessControl::addMember()/removeMember() so the
 * change is audited and caches are flushed.
 *
 * @property int $id
 * @property int|string|null $tenant_id
 * @property string $kind
 * @property string $slug
 * @property string $name
 */
#[Fillable(['tenant_id', 'kind', 'slug', 'name'])]
#[Table(name: 'access_groups')]
class AccessGroup extends Model
{
    public const KINDS = ['role', 'group'];

    /**
     * @return BelongsToMany<Model, $this>
     */
    public function users(): BelongsToMany
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('auth.providers.users.model');

        return $this->belongsToMany($userModel, 'access_group_user', 'access_group_id', 'user_id')->withTimestamps();
    }

    protected static function booted(): void
    {
        static::saving(function (AccessGroup $group): void {
            app(AuditTrail::class)->assertReasonGiven();
            if (! in_array($group->kind, self::KINDS, true)) {
                throw new \InvalidArgumentException('Group kind must be one of: '.implode(', ', self::KINDS));
            }
            if (preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $group->slug) !== 1) {
                throw new \InvalidArgumentException('Group slug must be a lowercase slug (a-z, 0-9, _ -).');
            }
        });
        static::created(fn (AccessGroup $group) => app(AuditTrail::class)->recordModel('group.created', $group, true));
        static::updated(fn (AccessGroup $group) => app(AuditTrail::class)->recordModel('group.updated', $group));
        static::saved(function (AccessGroup $group): void {
            app(PolicyDecisionPoint::class)->flush();
        });
        static::deleting(fn () => app(AuditTrail::class)->assertReasonGiven());
        static::deleted(function (AccessGroup $group): void {
            app(AuditTrail::class)->recordModel('group.deleted', $group);
            app(PolicyDecisionPoint::class)->flush();
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization\Models;

use App\Authorization\AuditTrail;
use App\Authorization\Conditions\ConditionValidator;
use App\Authorization\Exceptions\InvalidCondition;
use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A database-managed ABAC policy. Every save is validated (no malformed or
 * unknown-attribute conditions reach the engine), bumps the version when the
 * rule changes, writes an audit row (who/when/why/before/after) and invalidates
 * the policy cache. Change policies inside AuditTrail::as($actor, $reason, ...)
 * so the "why" is recorded.
 *
 * @property int $id
 * @property string $key
 * @property string|null $description
 * @property string $effect
 * @property list<string> $actions
 * @property string $resource_type
 * @property mixed $condition
 * @property int $priority
 * @property bool $enabled
 * @property int $version
 * @property int|string|null $tenant_id
 * @property string|null $updated_by
 */
#[Fillable([
    'key', 'description', 'effect', 'actions', 'resource_type', 'condition',
    'priority', 'enabled', 'tenant_id',
])]
#[Table(name: 'access_policies')]
class AccessPolicy extends Model
{
    protected $attributes = [
        'resource_type' => '*',
        'priority' => 0,
        'enabled' => true,
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actions' => 'array',
            'condition' => 'json',
            'priority' => 'integer',
            'enabled' => 'boolean',
            'version' => 'integer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toPolicyArray(): array
    {
        return [
            'key' => $this->key,
            'description' => $this->description,
            'effect' => $this->effect,
            'actions' => $this->actions,
            'resource_type' => $this->resource_type,
            'condition' => $this->condition,
            'priority' => $this->priority,
            'version' => $this->version,
            'tenant_id' => $this->tenant_id,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AccessPolicy $policy): void {
            app(AuditTrail::class)->assertReasonGiven();
            /** @var array<string, list<string>> $catalog */
            $catalog = config('abac.attributes', []);
            $errors = app(ConditionValidator::class)->validatePolicy($policy->toPolicyArray(), $catalog);
            if ($errors !== []) {
                throw InvalidCondition::because(implode('; ', $errors));
            }
            if ($policy->exists && $policy->isDirty(['effect', 'actions', 'resource_type', 'condition', 'enabled', 'tenant_id', 'priority'])) {
                $policy->version = $policy->version + 1;
            }
            $policy->updated_by = app(AuditTrail::class)->actorId();
        });
        static::created(fn (AccessPolicy $policy) => app(AuditTrail::class)->recordModel('policy.created', $policy, true));
        static::updated(fn (AccessPolicy $policy) => app(AuditTrail::class)->recordModel('policy.updated', $policy));
        static::saved(function (AccessPolicy $policy): void {
            app(PolicyRepository::class)->flush();
            app(PolicyDecisionPoint::class)->flush();
        });
        static::deleting(fn () => app(AuditTrail::class)->assertReasonGiven());
        static::deleted(function (AccessPolicy $policy): void {
            app(AuditTrail::class)->recordModel('policy.deleted', $policy);
            app(PolicyRepository::class)->flush();
            app(PolicyDecisionPoint::class)->flush();
        });
    }
}

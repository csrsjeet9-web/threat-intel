<?php

declare(strict_types=1);

namespace App\Authorization\Concerns;

use App\Authorization\AccessQueryFilter;
use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Contracts\AccessSubject;
use Illuminate\Database\Eloquent\Builder;

/**
 * Add to a model that implements ProtectedResource. Override
 * accessAttributeColumns() to expose more attributes to policies.
 *
 *   class Document extends Model implements ProtectedResource
 *   {
 *       use HasAccessControl;
 *
 *       public function accessAttributeColumns(): array
 *       {
 *           return ['id' => 'id', 'owner_id' => 'user_id', 'tenant_id' => 'tenant_id',
 *                   'classification' => 'classification', 'status' => 'status'];
 *       }
 *   }
 *
 *   Document::query()->whereAccessible($user, 'view')->paginate();
 */
trait HasAccessControl
{
    public function accessResourceType(): string
    {
        return $this->getMorphClass();
    }

    public function accessResourceId(): ?string
    {
        $key = $this->getKey();

        return is_int($key) || is_string($key) ? (string) $key : null;
    }

    /**
     * @return array<string, string>
     */
    public function accessAttributeColumns(): array
    {
        return [
            'id' => $this->getKeyName(),
            'owner_id' => 'owner_id',
            'tenant_id' => 'tenant_id',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function accessResourceAttributes(): array
    {
        $attributes = ['type' => $this->accessResourceType()];
        foreach ($this->accessAttributeColumns() as $attribute => $column) {
            $attributes[$attribute] = ConditionEvaluator::normalize($this->getAttribute($column));
        }

        return $attributes;
    }

    public function isSensitiveResource(): bool
    {
        $sensitive = (array) config('abac.audit.sensitive_classifications', []);

        return in_array($this->accessResourceAttributes()['classification'] ?? null, $sensitive, true);
    }

    /**
     * Only rows the subject may perform $action on. Same rules as the Gate, in SQL.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWhereAccessible(Builder $query, ?AccessSubject $subject, string $action = 'view'): void
    {
        app(AccessQueryFilter::class)->apply($query, $subject, $action);
    }
}

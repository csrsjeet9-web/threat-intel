<?php

declare(strict_types=1);

namespace App\Admin\Authorization;

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Contracts\ProtectedResource;

/**
 * The pseudo-resource every admin-panel decision is made on: resource type
 * "admin-panel", action = an admin permission ("users.suspend"). It is not a
 * database row, so ACL entries never apply (admin permissions have no ACL bit).
 *
 * Attributes (all in the abac.attributes.resource catalog):
 *   tenant_id       the tenant the action touches (tenant guard: must equal the admin's)
 *   owner_id        the target account's id, so policies can forbid acting on yourself
 *   classification  'super-admin' | 'admin' | 'standard' for account targets
 */
final class AdminArea implements ProtectedResource
{
    public const TYPE = 'admin-panel';

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        private readonly ?string $id = null,
        private readonly array $attributes = [],
    ) {}

    public function accessResourceType(): string
    {
        return self::TYPE;
    }

    public function accessResourceId(): ?string
    {
        return $this->id;
    }

    /**
     * @return array<string, string>
     */
    public function accessAttributeColumns(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function accessResourceAttributes(): array
    {
        /** @var array<string, mixed> $normalized */
        $normalized = ConditionEvaluator::normalize($this->attributes);

        return ['type' => self::TYPE] + $normalized;
    }

    public function isSensitiveResource(): bool
    {
        return in_array($this->attributes['classification'] ?? null, ['super-admin', 'admin'], true);
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization\Contracts;

/**
 * A model whose access is decided by the ABAC/ACL engine. Implemented through the
 * HasAccessControl trait. Once a model implements this, every Gate check on it
 * ($user->can(), @can, authorize(), Gate::allows()) goes through the engine.
 */
interface ProtectedResource
{
    /** Stable type name stored in ACL rows and used in policies (use a morph map alias). */
    public function accessResourceType(): string;

    public function accessResourceId(): ?string;

    /**
     * Resource attributes for policies, mapped to columns: attribute => column.
     * Only mapped attributes exist for policies; that keeps the PHP decision and
     * the SQL list filter (whereAccessible) identical.
     *
     * @return array<string, string>
     */
    public function accessAttributeColumns(): array;

    /**
     * @return array<string, mixed>
     */
    public function accessResourceAttributes(): array;

    /** Sensitive resources always have their denials logged. */
    public function isSensitiveResource(): bool;
}

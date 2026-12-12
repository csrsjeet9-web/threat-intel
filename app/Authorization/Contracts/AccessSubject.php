<?php

declare(strict_types=1);

namespace App\Authorization\Contracts;

/**
 * Who is asking. Implemented by the User model through the ActsAsAccessSubject trait.
 */
interface AccessSubject
{
    public function accessSubjectId(): string;

    /**
     * Subject attributes for policy conditions (subject.*), e.g. id, tenant_id,
     * department, clearance, roles, groups.
     *
     * @return array<string, mixed>
     */
    public function accessSubjectAttributes(): array;

    /**
     * The ACL principals this subject acts as.
     *
     * @return array{user: list<string>, role: list<string>, group: list<string>}
     */
    public function accessPrincipals(): array;

    /**
     * Drop memoised attributes (after a role/group/tenant change).
     */
    public function forgetAccessAttributes(): void;
}

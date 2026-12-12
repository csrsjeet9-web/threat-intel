<?php

declare(strict_types=1);

namespace App\Authorization;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Read-only view of one access_control_entries row, as the decision engine sees it.
 */
final readonly class AclEntry
{
    public function __construct(
        public string $id,
        public string $principalType,
        public string $principalId,
        public int $permissions,
        public Effect $effect,
        public ?DateTimeImmutable $expiresAt = null,
    ) {}

    public function key(): string
    {
        return 'acl:'.$this->id;
    }

    /**
     * @param  array<string, list<string>>  $principals  e.g. ['user' => ['5'], 'role' => ['editor'], 'group' => ['finance']]
     */
    public function appliesTo(array $principals): bool
    {
        return in_array($this->principalId, $principals[$this->principalType] ?? [], true);
    }

    public function grants(int $bit): bool
    {
        return $bit !== 0 && ($this->permissions & $bit) === $bit;
    }

    public function isExpired(DateTimeInterface $now): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= $now;
    }
}

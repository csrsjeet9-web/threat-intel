<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Exceptions\AccessControlException;
use Illuminate\Contracts\Config\Repository;
use LogicException;

/**
 * Maps ACL permission names to bits (config abac.acl.permissions). Bits are
 * stored in access_control_entries.permissions, so never renumber an existing
 * permission: only append new ones.
 */
final class Permissions
{
    /** @var array<string, int>|null */
    private ?array $map = null;

    public function __construct(private readonly Repository $config) {}

    /**
     * @return array<string, int>
     */
    public function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }
        $configured = $this->config->get('abac.acl.permissions', []);
        $map = [];
        $seen = 0;
        foreach (is_array($configured) ? $configured : [] as $name => $bit) {
            if (! is_string($name) || ! is_int($bit) || $bit <= 0 || ($bit & ($bit - 1)) !== 0 || ($seen & $bit) !== 0) {
                throw new LogicException('abac.acl.permissions must map names to distinct powers of two.');
            }
            $seen |= $bit;
            $map[$name] = $bit;
        }

        return $this->map = $map;
    }

    /** 0 when the action is not an ACL permission (the ACL then neither allows nor denies it). */
    public function bit(string $action): int
    {
        return $this->map()[$action] ?? 0;
    }

    /**
     * @param  list<string>  $names
     */
    public function mask(array $names): int
    {
        $mask = 0;
        foreach ($names as $name) {
            $bit = $this->bit($name);
            if ($bit === 0) {
                throw AccessControlException::because("Unknown ACL permission '{$name}'.");
            }
            $mask |= $bit;
        }

        return $mask;
    }

    /**
     * @return list<string>
     */
    public function names(int $mask): array
    {
        return array_keys(array_filter($this->map(), fn (int $bit): bool => ($mask & $bit) === $bit));
    }
}

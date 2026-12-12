<?php

declare(strict_types=1);

namespace App\Authorization\Exceptions;

use InvalidArgumentException;

/**
 * An ACL or group change was refused (cross-tenant principal, unknown permission,
 * missing reason, deny entry against the owner, ...).
 */
final class AccessControlException extends InvalidArgumentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}

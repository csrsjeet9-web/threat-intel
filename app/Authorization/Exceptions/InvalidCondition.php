<?php

declare(strict_types=1);

namespace App\Authorization\Exceptions;

use InvalidArgumentException;

/**
 * A policy condition is malformed. At decision time the engine treats this as
 * "indeterminate" and denies (fail closed); at save time it rejects the policy.
 */
final class InvalidCondition extends InvalidArgumentException
{
    public static function because(string $reason): self
    {
        return new self('Invalid access condition: '.$reason);
    }
}

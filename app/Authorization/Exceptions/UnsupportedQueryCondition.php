<?php

declare(strict_types=1);

namespace App\Authorization\Exceptions;

use LogicException;

/**
 * A valid condition cannot be pushed into SQL (for example ip_in on a column, or
 * a resource attribute that is not mapped to a column). whereAccessible() refuses
 * to guess: fix the policy or map the attribute in accessAttributeColumns().
 */
final class UnsupportedQueryCondition extends LogicException
{
    public static function because(string $policy, string $reason): self
    {
        return new self("Policy '{$policy}' cannot be applied to a query: {$reason}");
    }
}

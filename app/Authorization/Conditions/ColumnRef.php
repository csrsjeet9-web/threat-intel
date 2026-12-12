<?php

declare(strict_types=1);

namespace App\Authorization\Conditions;

/**
 * A resource attribute that the query compiler maps to a (qualified) column.
 */
final readonly class ColumnRef
{
    public function __construct(public string $column) {}
}

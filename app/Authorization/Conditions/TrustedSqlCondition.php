<?php

declare(strict_types=1);

namespace App\Authorization\Conditions;

use Illuminate\Contracts\Database\Query\ConditionExpression;
use Illuminate\Database\Grammar;

/**
 * A WHERE fragment built only from grammar-wrapped identifiers and integers
 * (never user input). Used where Laravel's literal-string raw methods cannot be,
 * because the column names come from the model.
 */
final readonly class TrustedSqlCondition implements ConditionExpression
{
    public function __construct(private string $sql) {}

    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization\Conditions;

use App\Authorization\Exceptions\InvalidCondition;
use App\Authorization\Exceptions\UnsupportedQueryCondition;
use Closure;
use Illuminate\Database\Query\Builder;

/**
 * Partial evaluation of a condition for list queries ("which rows may this user see?").
 *
 * Subject, environment and action attributes are known at query time, so they
 * become constants. Resource attributes become columns. The result is
 *   true      the condition holds for every row,
 *   false     it holds for none,
 *   Closure   a WHERE fragment that holds exactly for the matching rows.
 *
 * Every fragment is two-valued (never SQL NULL), so NOT and the PHP evaluator
 * agree row for row: a comparison against a column adds "column IS NOT NULL",
 * exactly as the PHP evaluator treats a null attribute as "no match".
 *
 * @phpstan-type Fragment bool|Closure(Builder): void
 */
final class QueryConditionCompiler
{
    private const array SQL_OPERATORS = ['gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='];

    private const array FLIPPED = ['gt' => 'lt', 'gte' => 'lte', 'lt' => 'gt', 'lte' => 'gte'];

    private string $policy = '';

    public function __construct(private readonly ConditionEvaluator $evaluator) {}

    /**
     * @param  array<string, mixed>  $context  subject/env/action values and resource constants (type)
     * @param  array<string, string>  $columns  resource attribute => qualified column
     * @return bool|Closure(Builder): void
     *
     * @throws InvalidCondition|UnsupportedQueryCondition
     */
    public function compile(mixed $condition, array $context, array $columns, string $policy = 'condition'): bool|Closure
    {
        $this->policy = $policy;

        return $this->node($condition, $context, $columns, 0);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, string>  $columns
     * @return bool|Closure(Builder): void
     */
    private function node(mixed $condition, array $context, array $columns, int $depth): bool|Closure
    {
        [$op, $args] = ConditionEvaluator::split($condition, $depth);

        if ($op === 'always') {
            return true;
        }
        if ($op === 'never') {
            return false;
        }
        if ($op === 'all' || $op === 'any') {
            /** @var list<mixed> $args */
            $parts = array_map(fn (mixed $child): bool|Closure => $this->node($child, $context, $columns, $depth + 1), $args);

            return $op === 'all' ? self::and($parts) : self::or($parts);
        }
        if ($op === 'not') {
            return self::not($this->node($args, $context, $columns, $depth + 1));
        }

        /** @var list<mixed> $args */
        $values = array_map(fn (mixed $operand): mixed => $this->operand($operand, $context, $columns), $args);
        $hasColumn = array_filter($values, fn (mixed $v): bool => $v instanceof ColumnRef) !== [];
        if (! $hasColumn) {
            return ConditionEvaluator::apply($op, $values);
        }

        return match ($op) {
            'eq' => $this->eq($values[0], $values[1]),
            'ne' => self::not($this->eq($values[0], $values[1])),
            'gt', 'gte', 'lt', 'lte' => $this->ordered($op, $values[0], $values[1]),
            'between' => self::and([
                $this->ordered('gte', $values[0], $values[1]),
                $this->ordered('lte', $values[0], $values[2]),
            ]),
            'in' => $this->in($values[0], $values[1]),
            'not_in' => self::not($this->in($values[0], $values[1])),
            'contains' => is_array($values[0]) && $values[1] instanceof ColumnRef
                ? $this->in($values[1], $values[0])
                : throw UnsupportedQueryCondition::because($this->policy, "'contains' on a column is not supported in queries"),
            'exists' => self::notNull($values[0]),
            'is_null' => self::not(self::notNull($values[0])),
            default => throw UnsupportedQueryCondition::because($this->policy, "'{$op}' on a column is not supported in queries"),
        };
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, string>  $columns
     */
    private function operand(mixed $operand, array $context, array $columns): mixed
    {
        if (is_array($operand) && isset($operand['attr']) && is_string($operand['attr']) && count($operand) === 1) {
            $path = ConditionEvaluator::parsePath($operand['attr']);
            if ($path[0] === 'resource') {
                if (count($path) === 2 && isset($columns[$path[1]])) {
                    return new ColumnRef($columns[$path[1]]);
                }
                if (count($path) > 2) {
                    throw UnsupportedQueryCondition::because($this->policy, "nested resource attribute '{$operand['attr']}'");
                }
            }
        }

        // Unmapped resource attributes resolve to null here, exactly as they do in
        // the PHP evaluator (resource attributes come from the same column map).
        return $this->evaluator->operand($operand, $context);
    }

    /**
     * @return bool|Closure(Builder): void
     */
    private function eq(mixed $a, mixed $b): bool|Closure
    {
        if (! $a instanceof ColumnRef) {
            [$a, $b] = [$b, $a];
        }
        /** @var ColumnRef $a */
        if ($b instanceof ColumnRef) {
            return function (Builder $q) use ($a, $b): void {
                $q->whereNotNull($a->column)->whereNotNull($b->column)->whereColumn($a->column, '=', $b->column);
            };
        }
        if ($b === null || is_array($b)) {
            return false;
        }

        return function (Builder $q) use ($a, $b): void {
            $q->whereNotNull($a->column)->where($a->column, '=', $b);
        };
    }

    /**
     * @return bool|Closure(Builder): void
     */
    private function ordered(string $op, mixed $a, mixed $b): bool|Closure
    {
        if (! $a instanceof ColumnRef) {
            [$a, $b] = [$b, $a];
            $op = self::FLIPPED[$op];
        }
        if (! $a instanceof ColumnRef) {
            return ConditionEvaluator::apply($op, [$b, $a]);
        }
        $sql = self::SQL_OPERATORS[$op];
        if ($b instanceof ColumnRef) {
            return function (Builder $q) use ($a, $b, $sql): void {
                $q->whereNotNull($a->column)->whereNotNull($b->column)->whereColumn($a->column, $sql, $b->column);
            };
        }
        if ($b === null || is_array($b) || is_bool($b)) {
            return false;
        }

        return function (Builder $q) use ($a, $b, $sql): void {
            $q->whereNotNull($a->column)->where($a->column, $sql, $b);
        };
    }

    /**
     * @return bool|Closure(Builder): void
     */
    private function in(mixed $needle, mixed $haystack): bool|Closure
    {
        if (! $needle instanceof ColumnRef || $haystack instanceof ColumnRef) {
            throw UnsupportedQueryCondition::because($this->policy, "'in' against a column list is not supported in queries");
        }
        if (! is_array($haystack)) {
            return false;
        }
        $values = array_values(array_filter($haystack, fn (mixed $v): bool => $v !== null));
        if ($values === []) {
            return false;
        }

        return function (Builder $q) use ($needle, $values): void {
            $q->whereNotNull($needle->column)->whereIn($needle->column, $values);
        };
    }

    /**
     * @return Closure(Builder): void
     */
    private static function notNull(mixed $column): Closure
    {
        if (! $column instanceof ColumnRef) {
            throw new \LogicException('notNull() needs a column');
        }

        return function (Builder $q) use ($column): void {
            $q->whereNotNull($column->column);
        };
    }

    /**
     * @param  list<bool|Closure(Builder): void>  $parts
     * @return bool|Closure(Builder): void
     */
    public static function and(array $parts): bool|Closure
    {
        if (in_array(false, $parts, true)) {
            return false;
        }
        $closures = array_values(array_filter($parts, fn (bool|Closure $p): bool => $p instanceof Closure));
        if ($closures === []) {
            return true;
        }

        return function (Builder $q) use ($closures): void {
            foreach ($closures as $closure) {
                $q->where(fn (Builder $nested) => $closure($nested));
            }
        };
    }

    /**
     * @param  list<bool|Closure(Builder): void>  $parts
     * @return bool|Closure(Builder): void
     */
    public static function or(array $parts): bool|Closure
    {
        if (in_array(true, $parts, true)) {
            return true;
        }
        $closures = array_values(array_filter($parts, fn (bool|Closure $p): bool => $p instanceof Closure));
        if ($closures === []) {
            return false;
        }

        return function (Builder $q) use ($closures): void {
            $q->where(function (Builder $group) use ($closures): void {
                foreach ($closures as $closure) {
                    $group->orWhere(fn (Builder $nested) => $closure($nested));
                }
            });
        };
    }

    /**
     * @param  bool|Closure(Builder): void  $part
     * @return bool|Closure(Builder): void
     */
    public static function not(bool|Closure $part): bool|Closure
    {
        if (is_bool($part)) {
            return ! $part;
        }

        return function (Builder $q) use ($part): void {
            $q->whereNot(fn (Builder $nested) => $part($nested));
        };
    }
}

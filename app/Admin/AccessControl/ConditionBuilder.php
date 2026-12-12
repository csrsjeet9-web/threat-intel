<?php

declare(strict_types=1);

namespace App\Admin\AccessControl;

/**
 * Converts the panel's structured condition builder (a list of clauses joined
 * by all/any) to the abac-acl JSON DSL and back. Conditions the builder cannot
 * show (nesting, not, between, ip_in) are edited in the JSON editor instead;
 * both paths end in ConditionValidator before anything is saved.
 *
 * Clause: {attr: "subject.department", op: "eq", kind: string|number|bool|null|list|attr, value: "..."}
 */
final class ConditionBuilder
{
    public const array OPERATORS = ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'in', 'not_in', 'contains', 'exists'];

    public const array KINDS = ['string', 'number', 'bool', 'null', 'list', 'attr'];

    /**
     * @param  list<array<string, mixed>>  $clauses
     */
    public static function toCondition(string $combinator, array $clauses): mixed
    {
        $nodes = [];
        foreach ($clauses as $clause) {
            $op = (string) ($clause['op'] ?? '');
            $left = ['attr' => (string) ($clause['attr'] ?? '')];
            if ($op === 'exists') {
                $nodes[] = ['exists' => [$left]];

                continue;
            }
            $nodes[] = [$op => [$left, self::operand((string) ($clause['kind'] ?? 'string'), $clause['value'] ?? null)]];
        }
        if ($nodes === []) {
            return true;
        }
        if (count($nodes) === 1) {
            return $nodes[0];
        }

        return [$combinator === 'any' ? 'any' : 'all' => $nodes];
    }

    /**
     * The builder state for a condition, or null if the builder cannot represent it.
     *
     * @return array{combinator: string, clauses: list<array<string, mixed>>}|null
     */
    public static function fromCondition(mixed $condition): ?array
    {
        if ($condition === true) {
            return ['combinator' => 'all', 'clauses' => []];
        }
        if (! is_array($condition) || count($condition) !== 1) {
            return null;
        }
        $op = (string) array_key_first($condition);
        $combinator = in_array($op, ['all', 'any'], true) ? $op : 'all';
        $nodes = in_array($op, ['all', 'any'], true) ? $condition[$op] : [$condition];
        if (! is_array($nodes)) {
            return null;
        }
        $clauses = [];
        foreach ($nodes as $node) {
            $clause = self::clause($node);
            if ($clause === null) {
                return null;
            }
            $clauses[] = $clause;
        }

        return ['combinator' => $combinator, 'clauses' => $clauses];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function clause(mixed $node): ?array
    {
        if (! is_array($node) || count($node) !== 1) {
            return null;
        }
        $op = (string) array_key_first($node);
        $args = $node[$op];
        if (! in_array($op, self::OPERATORS, true) || ! is_array($args) || ! isset($args[0]['attr']) || ! is_string($args[0]['attr'])) {
            return null;
        }
        if ($op === 'exists') {
            return count($args) === 1 ? ['attr' => $args[0]['attr'], 'op' => 'exists', 'kind' => 'null', 'value' => null] : null;
        }
        if (count($args) !== 2) {
            return null;
        }
        $right = $args[1];
        [$kind, $value] = match (true) {
            is_array($right) && isset($right['attr']) && is_string($right['attr']) => ['attr', $right['attr']],
            is_array($right) && array_is_list($right) => ['list', implode(', ', array_map(fn ($v): string => is_scalar($v) ? (string) $v : '', $right))],
            is_bool($right) => ['bool', $right ? 'true' : 'false'],
            is_int($right) || is_float($right) => ['number', (string) $right],
            $right === null => ['null', null],
            is_string($right) => ['string', $right],
            default => [null, null],
        };

        return $kind === null ? null : ['attr' => $args[0]['attr'], 'op' => $op, 'kind' => $kind, 'value' => $value];
    }

    private static function operand(string $kind, mixed $value): mixed
    {
        $string = is_scalar($value) ? trim((string) $value) : '';

        return match ($kind) {
            'number' => is_numeric($string) ? $string + 0 : $string,
            'bool' => in_array(strtolower($string), ['1', 'true', 'yes'], true),
            'null' => null,
            'attr' => ['attr' => $string],
            'list' => array_values(array_map(
                fn (string $v): int|float|string => is_numeric($v) ? $v + 0 : $v,
                array_filter(array_map(trim(...), explode(',', $string)), fn (string $v): bool => $v !== ''),
            )),
            default => $string,
        };
    }
}

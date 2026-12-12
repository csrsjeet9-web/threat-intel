<?php

declare(strict_types=1);

namespace App\Authorization\Conditions;

use App\Authorization\Exceptions\InvalidCondition;
use BackedEnum;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use UnitEnum;

/**
 * Evaluates the JSON condition DSL against a request context. Pure PHP, no eval.
 *
 * A condition is one of:
 *   true / false                         always / never
 *   {"all": [cond, ...]}                 every child true (non-empty list)
 *   {"any": [cond, ...]}                 at least one child true (non-empty list)
 *   {"not": cond}                        negation
 *   {"<op>": [operand, ...]}             comparison, see OPERATORS for arity
 *
 * An operand is a literal (string, int, float, bool, null, or a list of scalars)
 * or an attribute reference {"attr": "subject.id"}. Attribute roots are
 * subject, resource, env and action. A missing attribute resolves to null.
 *
 * Null never equals anything, not even null, in every path (eq, in, contains,
 * the tenant guard, the SQL compiler): two missing attributes never "match".
 * Test for absence explicitly with is_null (or exists). ne is the negation of eq.
 * The one deliberate exception is the PHP identity operator === in bookkeeping
 * code that is not an access decision.
 *
 * Comparisons never juggle types: "abc" is not 0, "1e1" is not 10. The one
 * allowance is int vs. digit string ("5" equals 5), because database drivers
 * return keys either way. Ordering operators need two numbers or two strings.
 *
 * @phpstan-type Context array{subject: array<string, mixed>, resource: array<string, mixed>, env: array<string, mixed>, action: string}
 */
final class ConditionEvaluator
{
    /** Comparison operators and their arity. */
    public const array OPERATORS = [
        'eq' => 2,
        'ne' => 2,
        'in' => 2,
        'not_in' => 2,
        'gt' => 2,
        'gte' => 2,
        'lt' => 2,
        'lte' => 2,
        'between' => 3,
        'contains' => 2,
        'exists' => 1,
        'is_null' => 1,
        'ip_in' => 2,
    ];

    public const array LOGICAL = ['all', 'any', 'not'];

    public const array ROOTS = ['subject', 'resource', 'env', 'action'];

    public const int MAX_DEPTH = 12;

    private const string PATH = '/^(?:action|(?:subject|resource|env)(?:\.[a-z][a-z0-9_]{0,63}){1,3})$/';

    /**
     * @param  array<string, mixed>  $context
     *
     * @throws InvalidCondition
     */
    public function evaluate(mixed $condition, array $context): bool
    {
        return $this->node($condition, $context, 0);
    }

    /**
     * Split a node into [operator, arguments]. Literal true/false become
     * 'always'/'never'. Throws on anything that is not a well-formed node.
     *
     * @return array{0: string, 1: mixed}
     *
     * @throws InvalidCondition
     */
    public static function split(mixed $node, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw InvalidCondition::because('condition nested deeper than '.self::MAX_DEPTH);
        }
        if ($node === true) {
            return ['always', null];
        }
        if ($node === false) {
            return ['never', null];
        }
        if (! is_array($node) || count($node) !== 1 || array_is_list($node)) {
            throw InvalidCondition::because('a condition must be true, false or an object with exactly one operator');
        }
        $op = (string) array_key_first($node);
        $args = $node[$op];

        if ($op === 'all' || $op === 'any') {
            if (! is_array($args) || $args === [] || ! array_is_list($args)) {
                throw InvalidCondition::because("'{$op}' needs a non-empty list of conditions");
            }

            return [$op, $args];
        }
        if ($op === 'not') {
            return [$op, $args];
        }
        if (! array_key_exists($op, self::OPERATORS)) {
            throw InvalidCondition::because("unknown operator '{$op}'");
        }
        if (! is_array($args) || ! array_is_list($args) || count($args) !== self::OPERATORS[$op]) {
            throw InvalidCondition::because("'{$op}' takes exactly ".self::OPERATORS[$op].' operand(s)');
        }

        return [$op, $args];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function node(mixed $condition, array $context, int $depth): bool
    {
        [$op, $args] = self::split($condition, $depth);

        switch ($op) {
            case 'always':
                return true;
            case 'never':
                return false;
            case 'all':
                /** @var list<mixed> $args */
                foreach ($args as $child) {
                    if (! $this->node($child, $context, $depth + 1)) {
                        return false;
                    }
                }

                return true;
            case 'any':
                /** @var list<mixed> $args */
                $matched = false;
                foreach ($args as $child) {
                    // Evaluate every child so a malformed branch is never hidden by short-circuiting.
                    $matched = $this->node($child, $context, $depth + 1) || $matched;
                }

                return $matched;
            case 'not':
                return ! $this->node($args, $context, $depth + 1);
        }

        /** @var list<mixed> $args */
        $values = array_map(fn (mixed $operand): mixed => $this->operand($operand, $context), $args);

        return self::apply($op, $values);
    }

    /**
     * Resolve an operand to a plain value.
     *
     * @param  array<string, mixed>  $context
     *
     * @throws InvalidCondition
     */
    public function operand(mixed $operand, array $context): mixed
    {
        if (is_array($operand) && ! array_is_list($operand)) {
            if (count($operand) !== 1 || ! isset($operand['attr']) || ! is_string($operand['attr'])) {
                throw InvalidCondition::because('an object operand must be {"attr": "root.name"}');
            }

            return self::lookup($context, self::parsePath($operand['attr']));
        }
        if (is_array($operand)) {
            foreach ($operand as $item) {
                if (! is_scalar($item) && $item !== null) {
                    throw InvalidCondition::because('list operands may only hold scalars');
                }
            }

            return $operand;
        }
        if (is_scalar($operand) || $operand === null) {
            return $operand;
        }

        throw InvalidCondition::because('unsupported operand type '.get_debug_type($operand));
    }

    /**
     * @return list<string>
     *
     * @throws InvalidCondition
     */
    public static function parsePath(string $path): array
    {
        if (preg_match(self::PATH, $path) !== 1) {
            throw InvalidCondition::because("invalid attribute reference '{$path}'");
        }

        return explode('.', $path);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<string>  $path
     */
    public static function lookup(array $context, array $path): mixed
    {
        $value = $context;
        foreach ($path as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
        }

        return self::normalize($value);
    }

    /**
     * Turn enums, dates and nested lists into plain comparable values.
     */
    public static function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_array($value) => array_map(self::normalize(...), $value),
            is_object($value) => null,
            default => $value,
        };
    }

    /**
     * Apply a comparison operator to resolved values.
     *
     * @param  list<mixed>  $v
     */
    public static function apply(string $op, array $v): bool
    {
        return match ($op) {
            'eq' => self::same($v[0], $v[1]),
            'ne' => ! self::same($v[0], $v[1]),
            'in' => self::in($v[0], $v[1]),
            'not_in' => ! self::in($v[0], $v[1]),
            'gt' => self::order($v[0], $v[1]) === 1,
            'gte' => in_array(self::order($v[0], $v[1]), [0, 1], true),
            'lt' => self::order($v[0], $v[1]) === -1,
            'lte' => in_array(self::order($v[0], $v[1]), [-1, 0], true),
            'between' => in_array(self::order($v[0], $v[1]), [0, 1], true)
                && in_array(self::order($v[0], $v[2]), [-1, 0], true),
            'contains' => self::contains($v[0], $v[1]),
            'exists' => $v[0] !== null,
            'is_null' => $v[0] === null,
            'ip_in' => self::ipIn($v[0], $v[1]),
            default => throw InvalidCondition::because("unknown operator '{$op}'"),
        };
    }

    /**
     * Value equality for access decisions. Null is never equal to anything,
     * including null (SQL semantics), so an unset tenant or owner never matches
     * another unset one.
     */
    public static function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }
        if (is_int($a) && is_string($b)) {
            return (string) $a === $b;
        }
        if (is_string($a) && is_int($b)) {
            return $a === (string) $b;
        }
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return (float) $a === (float) $b;
        }

        return $a === $b;
    }

    public static function in(mixed $needle, mixed $haystack): bool
    {
        if ($needle === null || ! is_array($haystack)) {
            return false;
        }
        foreach ($haystack as $item) {
            if (self::same($needle, $item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * -1, 0 or 1; null when the two values cannot be ordered against each other.
     */
    public static function order(mixed $a, mixed $b): ?int
    {
        if ($a === null || $b === null || is_bool($a) || is_bool($b)) {
            return null;
        }
        $aNum = is_int($a) || is_float($a);
        $bNum = is_int($b) || is_float($b);
        if ($aNum && $bNum) {
            return $a <=> $b;
        }
        // A number against a numeric string (e.g. a DECIMAL column) compares numerically.
        if (($aNum && is_string($b) && is_numeric($b)) || ($bNum && is_string($a) && is_numeric($a))) {
            return (float) $a <=> (float) $b;
        }
        if (is_string($a) && is_string($b)) {
            return strcmp($a, $b) <=> 0;
        }

        return null;
    }

    public static function contains(mixed $haystack, mixed $needle): bool
    {
        if (is_array($haystack)) {
            return self::in($needle, $haystack);
        }
        if (is_string($haystack) && is_string($needle) && $needle !== '') {
            return str_contains($haystack, $needle);
        }

        return false;
    }

    public static function ipIn(mixed $ip, mixed $ranges): bool
    {
        if (! is_string($ip) || $ip === '') {
            return false;
        }
        $ranges = is_string($ranges) ? [$ranges] : $ranges;
        if (! is_array($ranges) || $ranges === []) {
            return false;
        }
        $list = array_values(array_filter($ranges, is_string(...)));

        return $list !== [] && IpUtils::checkIp($ip, $list);
    }
}

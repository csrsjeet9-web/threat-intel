<?php

declare(strict_types=1);

namespace App\Authorization\Conditions;

use App\Authorization\Exceptions\InvalidCondition;
use App\Authorization\Policy;

/**
 * Static checks for a policy before it is saved or deployed: well-formed DSL,
 * known operators, correct arity, attribute references that exist in the
 * attribute catalog (config abac.attributes), and a size limit.
 * Run by AccessPolicy on save and by `php artisan abac:validate` in CI.
 */
final class ConditionValidator
{
    public const int MAX_NODES = 200;

    /**
     * @param  array<string, list<string>>  $catalog  root => attribute names; an empty list means "any name"
     * @return list<string> error messages; empty when valid
     */
    public function validate(mixed $condition, array $catalog = []): array
    {
        $errors = [];
        $nodes = 0;
        $this->walk($condition, $catalog, 0, $errors, $nodes);
        if ($nodes > self::MAX_NODES) {
            $errors[] = 'condition has more than '.self::MAX_NODES.' nodes';
        }

        return array_values(array_unique($errors));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<string, list<string>>  $catalog
     * @return list<string>
     */
    public function validatePolicy(array $data, array $catalog = []): array
    {
        try {
            $policy = Policy::fromArray($data, 'validation');
        } catch (InvalidCondition $e) {
            return [$e->getMessage()];
        }

        return array_map(
            fn (string $error): string => "policy '{$policy->key}': {$error}",
            $this->validate($policy->condition, $catalog),
        );
    }

    /**
     * @param  array<string, list<string>>  $catalog
     * @param  list<string>  $errors
     */
    private function walk(mixed $node, array $catalog, int $depth, array &$errors, int &$nodes): void
    {
        $nodes++;
        try {
            [$op, $args] = ConditionEvaluator::split($node, $depth);
        } catch (InvalidCondition $e) {
            $errors[] = $e->getMessage();

            return;
        }
        if ($op === 'always' || $op === 'never') {
            return;
        }
        if ($op === 'all' || $op === 'any') {
            /** @var list<mixed> $args */
            foreach ($args as $child) {
                $this->walk($child, $catalog, $depth + 1, $errors, $nodes);
            }

            return;
        }
        if ($op === 'not') {
            $this->walk($args, $catalog, $depth + 1, $errors, $nodes);

            return;
        }
        /** @var list<mixed> $args */
        foreach ($args as $operand) {
            $nodes++;
            $this->operand($operand, $catalog, $errors);
        }
        if (in_array($op, ['in', 'not_in'], true) && ! $this->isListOrRef($args[1])) {
            $errors[] = "'{$op}' needs a list (or an attribute holding a list) as its second operand";
        }
        if ($op === 'ip_in' && ! $this->isListOrRef($args[1]) && ! is_string($args[1])) {
            $errors[] = "'ip_in' needs a CIDR string or list of CIDR strings";
        }
    }

    /**
     * @param  array<string, list<string>>  $catalog
     * @param  list<string>  $errors
     */
    private function operand(mixed $operand, array $catalog, array &$errors): void
    {
        if (is_array($operand) && ! array_is_list($operand)) {
            if (count($operand) !== 1 || ! isset($operand['attr']) || ! is_string($operand['attr'])) {
                $errors[] = 'an object operand must be {"attr": "root.name"}';

                return;
            }
            try {
                $path = ConditionEvaluator::parsePath($operand['attr']);
            } catch (InvalidCondition $e) {
                $errors[] = $e->getMessage();

                return;
            }
            $root = $path[0];
            $known = $catalog[$root] ?? [];
            if ($root !== 'action' && $known !== [] && ! in_array($path[1], $known, true)) {
                $errors[] = "unknown attribute '{$operand['attr']}' (add it to abac.attributes.{$root} if it is real)";
            }

            return;
        }
        if (is_array($operand)) {
            foreach ($operand as $item) {
                if (! is_scalar($item) && $item !== null) {
                    $errors[] = 'list operands may only hold scalars';
                }
            }

            return;
        }
        if (! is_scalar($operand) && $operand !== null) {
            $errors[] = 'unsupported operand type';
        }
    }

    private function isListOrRef(mixed $operand): bool
    {
        return is_array($operand) && (array_is_list($operand) || isset($operand['attr']));
    }
}

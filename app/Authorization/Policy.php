<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Exceptions\InvalidCondition;

/**
 * One ABAC rule: "effect ACTIONS on RESOURCE_TYPES when CONDITION".
 * resource_type is '*' (every type, including ones added later: use it for deny
 * policies, avoid it for allows), one type, or a list of types (config policies).
 * An empty list applies to nothing (an inert policy you fill in later).
 * Comes from config/abac.php (source "config") or the access_policies table (source "database").
 */
final readonly class Policy
{
    /** @var list<string> */
    public array $resourceTypes;

    /** Display form: '*', 'document' or 'document,invoice' ('' for an empty list). */
    public string $resourceType;

    /**
     * @param  list<string>  $actions  action names, or ['*']
     * @param  string|list<string>  $resourceType  '*', one type, or a list of types
     */
    public function __construct(
        public string $key,
        public Effect $effect,
        public array $actions,
        string|array $resourceType,
        public mixed $condition,
        public int $priority = 0,
        public int $version = 1,
        public ?string $tenantId = null,
        public string $source = 'config',
        public ?string $description = null,
    ) {
        $this->resourceTypes = is_string($resourceType) ? [$resourceType] : $resourceType;
        $this->resourceType = implode(',', $this->resourceTypes);
    }

    /** True when the policy covers every resource type, including future ones. */
    public function isWildcardType(): bool
    {
        return in_array('*', $this->resourceTypes, true);
    }

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws InvalidCondition
     */
    public static function fromArray(array $data, string $source): self
    {
        $key = $data['key'] ?? null;
        if (! is_string($key) || preg_match('/^[a-z0-9][a-z0-9._-]{0,127}$/', $key) !== 1) {
            throw InvalidCondition::because('policy key must be a lowercase slug (a-z, 0-9, . _ -)');
        }
        $effect = Effect::tryFrom(is_string($data['effect'] ?? null) ? $data['effect'] : '');
        if ($effect === null) {
            throw InvalidCondition::because("policy '{$key}': effect must be 'allow' or 'deny'");
        }
        $actions = $data['actions'] ?? null;
        if (! is_array($actions) || $actions === [] || ! array_is_list($actions)) {
            throw InvalidCondition::because("policy '{$key}': actions must be a non-empty list");
        }
        foreach ($actions as $action) {
            if (! is_string($action) || $action === '') {
                throw InvalidCondition::because("policy '{$key}': every action must be a non-empty string");
            }
        }
        $type = $data['resource_type'] ?? '*';
        if (is_array($type)) {
            if (! array_is_list($type)) {
                throw InvalidCondition::because("policy '{$key}': resource_type list must be a JSON array");
            }
            foreach ($type as $item) {
                if (! is_string($item) || $item === '') {
                    throw InvalidCondition::because("policy '{$key}': every resource_type must be a non-empty string");
                }
            }
        } elseif (! is_string($type) || $type === '') {
            throw InvalidCondition::because("policy '{$key}': resource_type must be '*', a type, or a list of types");
        }
        if (! array_key_exists('condition', $data)) {
            throw InvalidCondition::because("policy '{$key}': condition is required (use true for 'always')");
        }
        $tenant = $data['tenant_id'] ?? null;
        $description = $data['description'] ?? null;

        return new self(
            key: $key,
            effect: $effect,
            actions: $actions,
            resourceType: $type,
            condition: $data['condition'],
            priority: is_numeric($data['priority'] ?? null) ? (int) $data['priority'] : 0,
            version: is_numeric($data['version'] ?? null) ? (int) $data['version'] : 1,
            tenantId: is_scalar($tenant) ? (string) $tenant : null,
            source: $source,
            description: is_string($description) ? $description : null,
        );
    }

    public function id(): string
    {
        return "policy:{$this->key}@v{$this->version}";
    }

    public function appliesTo(string $resourceType, string $action, ?string $tenantId): bool
    {
        if (! $this->isWildcardType() && ! in_array($resourceType, $this->resourceTypes, true)) {
            return false;
        }
        if (! in_array('*', $this->actions, true) && ! in_array($action, $this->actions, true)) {
            return false;
        }

        return $this->tenantId === null || $this->tenantId === $tenantId;
    }
}

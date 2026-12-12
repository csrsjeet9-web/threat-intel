<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Models\AccessPolicy;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Loads policies from config/abac.php and the access_policies table.
 * Database policies are cached in the application cache (shared across
 * requests and servers when the cache store is shared) and in memory for the
 * request; both are flushed whenever an AccessPolicy is saved or deleted.
 */
final class PolicyRepository
{
    /** @var list<Policy>|null */
    private ?array $loaded = null;

    public function __construct(
        private readonly Config $config,
        private readonly CacheFactory $cache,
    ) {}

    /**
     * @return list<Policy>
     */
    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }
        $sources = (array) $this->config->get('abac.policy_sources', ['config', 'database']);
        $policies = [];

        if (in_array('config', $sources, true)) {
            foreach ((array) $this->config->get('abac.policies', []) as $data) {
                $policies[] = Policy::fromArray((array) $data, 'config');
            }
        }
        if (in_array('database', $sources, true)) {
            foreach ($this->databaseRows() as $data) {
                $policies[] = Policy::fromArray($data, 'database');
            }
        }

        return $this->loaded = $policies;
    }

    /**
     * Policies for this resource type and action, highest priority first.
     * Under deny-overrides, priority only orders evaluation and the "matched" list;
     * it never lets an allow beat a deny.
     *
     * @return list<Policy>
     */
    public function applicable(string $resourceType, string $action, ?string $tenantId): array
    {
        $matching = array_values(array_filter(
            $this->all(),
            fn (Policy $p): bool => $p->appliesTo($resourceType, $action, $tenantId),
        ));
        usort($matching, fn (Policy $a, Policy $b): int => [$b->priority, $a->key] <=> [$a->priority, $b->key]);

        return $matching;
    }

    public function flush(): void
    {
        $this->loaded = null;
        $this->store()->forget($this->cacheKey());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function databaseRows(): array
    {
        $load = fn (): array => array_values(AccessPolicy::query()
            ->where('enabled', true)
            ->orderBy('id')
            ->get()
            ->map(fn (AccessPolicy $p): array => $p->toPolicyArray())
            ->all());

        $ttl = (int) $this->config->get('abac.cache.ttl', 300);
        if ($ttl <= 0) {
            return $load();
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->store()->remember($this->cacheKey(), $ttl, $load);

        return $rows;
    }

    private function store(): Cache
    {
        $store = $this->config->get('abac.cache.store');

        return $this->cache->store(is_string($store) ? $store : null);
    }

    private function cacheKey(): string
    {
        $key = $this->config->get('abac.cache.key', 'abac:policies');

        return is_string($key) ? $key : 'abac:policies';
    }
}

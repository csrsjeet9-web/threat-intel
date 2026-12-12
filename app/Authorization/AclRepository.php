<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Models\AccessControlEntry;

/**
 * Reads ACL entries for resources, memoised for the current request only.
 * ACL rows are never cached across requests, so a revoke applies on the next
 * request at the latest (ASVS 8.3.2), and within the same request because every
 * ACL change flushes this memo.
 */
final class AclRepository
{
    /** @var array<string, list<AclEntry>> */
    private array $memo = [];

    /**
     * @return list<AclEntry>
     */
    public function entriesFor(string $resourceType, string $resourceId): array
    {
        $key = $resourceType."\0".$resourceId;
        if (! array_key_exists($key, $this->memo)) {
            $this->preload($resourceType, [$resourceId]);
        }

        return $this->memo[$key] ?? [];
    }

    /**
     * Load the entries for many resources of one type in a single query (no N+1).
     *
     * @param  list<string>  $resourceIds
     */
    public function preload(string $resourceType, array $resourceIds): void
    {
        $missing = array_values(array_filter(
            array_unique($resourceIds),
            fn (string $id): bool => ! array_key_exists($resourceType."\0".$id, $this->memo),
        ));
        if ($missing === []) {
            return;
        }
        foreach ($missing as $id) {
            $this->memo[$resourceType."\0".$id] = [];
        }
        foreach (array_chunk($missing, 500) as $chunk) {
            AccessControlEntry::query()
                ->where('resource_type', $resourceType)
                ->whereIn('resource_id', $chunk)
                ->active()
                ->get()
                ->each(function (AccessControlEntry $row) use ($resourceType): void {
                    $this->memo[$resourceType."\0".$row->resource_id][] = $row->toAclEntry();
                });
        }
    }

    public function flush(): void
    {
        $this->memo = [];
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Contracts\ProtectedResource;

/**
 * Ability maps for the front end (Inertia props, JSON resources), so the React
 * UI can hide buttons the user cannot use. These are hints only: the server
 * enforces again on every request (ASVS 8.3.1). Not logged as decisions.
 *
 *   'can' => $abilities->for($user, $document, ['update', 'delete', 'share'])
 *   'documents' => $docs->map(fn ($d) => [...$d->only('id', 'title'), 'can' => $map[$d->id]])
 */
final readonly class Abilities
{
    public function __construct(private PolicyDecisionPoint $pdp) {}

    /**
     * @param  list<string>  $actions
     * @return array<string, bool>
     */
    public function for(?AccessSubject $subject, ProtectedResource $resource, array $actions): array
    {
        $map = [];
        foreach ($actions as $action) {
            $map[$action] = $this->pdp->check($subject, $action, $resource)->allowed;
        }

        return $map;
    }

    /**
     * One ACL query for the whole list, then in-memory decisions.
     *
     * @param  iterable<ProtectedResource>  $resources
     * @param  list<string>  $actions
     * @return array<int|string, array<string, bool>> keyed by resource id (PHP turns numeric ids into int keys)
     */
    public function forMany(?AccessSubject $subject, iterable $resources, array $actions): array
    {
        $list = is_array($resources) ? $resources : iterator_to_array($resources, false);
        $this->pdp->preload($list);
        $out = [];
        foreach ($list as $resource) {
            $out[$resource->accessResourceId() ?? ''] = $this->for($subject, $resource, $actions);
        }

        return $out;
    }
}

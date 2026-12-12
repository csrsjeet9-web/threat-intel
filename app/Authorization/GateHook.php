<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Contracts\ProtectedResource;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Registered with Gate::before(). For any ability whose first argument is a
 * ProtectedResource (instance or class name) the engine's decision is final:
 * $user->can(), @can, $this->authorize(), Gate::authorize() and the `can:`
 * middleware all end here. Other abilities fall through to normal gates/policies.
 */
final class GateHook
{
    public function __construct(
        private readonly PolicyDecisionPoint $pdp,
        private readonly Config $config,
    ) {}

    /**
     * @param  array<int, mixed>  $arguments
     */
    public function __invoke(?Authenticatable $user, string $ability, array $arguments = []): ?Response
    {
        if (! (bool) $this->config->get('abac.enabled', true)) {
            return null;
        }
        $target = $arguments[0] ?? null;
        if (! $target instanceof ProtectedResource
            && ! (is_string($target) && is_a($target, ProtectedResource::class, true))) {
            return null;
        }
        /** @var array<string, mixed> $attributes */
        $attributes = isset($arguments[1]) && is_array($arguments[1]) ? $arguments[1] : [];
        $subject = $user instanceof AccessSubject ? $user : null;

        return $this->pdp
            ->decide($subject, $ability, $target, $attributes)
            ->toGateResponse((bool) $this->config->get('abac.gate.deny_as_not_found', true));
    }
}

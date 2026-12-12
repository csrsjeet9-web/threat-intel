<?php

declare(strict_types=1);

namespace App\Admin\AccessControl;

use App\Admin\Authorization\AdminArea;
use App\Authorization\AccessControl;
use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Contracts\ProtectedResource;
use App\Authorization\Decision;
use App\Authorization\EnvironmentResolver;
use App\Authorization\Exceptions\InvalidCondition;
use App\Authorization\Policy;
use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;

/**
 * Policy simulator / "explain": runs the real PolicyDecisionPoint (check(), so
 * nothing is logged) for a chosen subject, action and resource, and lists every
 * applicable policy with whether its condition matched, plus the ACL entries.
 * The decision shown is the engine's own, never a re-implementation.
 */
final class Simulator
{
    public function __construct(
        private readonly PolicyDecisionPoint $pdp,
        private readonly PolicyRepository $policies,
        private readonly EnvironmentResolver $environment,
        private readonly ConditionEvaluator $evaluator,
        private readonly AccessControl $access,
        private readonly Config $config,
    ) {}

    /**
     * Resource types the simulator can pick: morph-map aliases of ProtectedResource models, plus admin-panel.
     *
     * @return array<string, string>
     */
    public function resourceTypes(): array
    {
        $types = [AdminArea::TYPE => AdminArea::TYPE.' (admin permissions)'];
        foreach (Relation::morphMap() as $alias => $class) {
            if (is_a($class, ProtectedResource::class, true)) {
                $types[(string) $alias] = (string) $alias;
            }
        }

        return $types;
    }

    /**
     * @param  array<string, mixed>  $attributes  resource attributes for a type-level check (no id)
     * @return array{decision: Decision, tenant_guard: bool, policies: list<array{id: string, effect: string, source: string, matched: bool|null, error: string|null, description: string|null}>, acl: list<array<string, mixed>>, context: array<string, mixed>}
     */
    public function explain(AccessSubject $subject, string $action, string $type, ?string $resourceId = null, array $attributes = [], ?int $mfaLevel = null): array
    {
        $resource = $this->resolve($type, $resourceId, $attributes);
        $environment = $mfaLevel === null ? [] : ['mfa_level' => $mfaLevel];
        $decision = $this->pdp->check($subject, $action, $resource, $resource instanceof ProtectedResource ? [] : $attributes, $environment);

        $instance = $resource instanceof ProtectedResource ? $resource : new $resource;
        $resourceAttributes = $resource instanceof ProtectedResource ? $resource->accessResourceAttributes() : ['type' => $instance->accessResourceType()] + (array) ConditionEvaluator::normalize($attributes);
        $subjectAttributes = $subject->accessSubjectAttributes();
        $tenantKey = (string) $this->config->get('abac.tenancy.resource_attribute', 'tenant_id');
        $subjectTenantKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
        if (! $resource instanceof ProtectedResource && ! array_key_exists($tenantKey, $attributes)) {
            $resourceAttributes[$tenantKey] = ConditionEvaluator::normalize($subjectAttributes[$subjectTenantKey] ?? null);
        }
        $tenant = $resourceAttributes[$tenantKey] ?? null;
        $tenantGuard = ! (bool) $this->config->get('abac.tenancy.enabled', true)
            || ConditionEvaluator::same(ConditionEvaluator::normalize($subjectAttributes[$subjectTenantKey] ?? null), $tenant);

        $context = [
            'subject' => $subjectAttributes,
            'resource' => $resourceAttributes,
            'env' => $this->environment->attributes($environment),
            'action' => $action,
        ];
        $rows = [];
        foreach ($this->policies->applicable($instance->accessResourceType(), $action, is_scalar($tenant) ? (string) $tenant : null) as $policy) {
            $rows[] = $this->row($policy, $context);
        }
        $acl = [];
        if ($resource instanceof ProtectedResource && ! $resource instanceof AdminArea) {
            foreach ($this->access->entriesFor($resource, includeExpired: true) as $entry) {
                $acl[] = [
                    'id' => 'acl:'.$entry->id, 'principal' => "{$entry->principal_type}:{$entry->principal_id}",
                    'effect' => $entry->effect, 'permissions' => implode(', ', $entry->permissionNames()),
                    'expires_at' => $entry->expires_at?->format('Y-m-d H:i'), 'expired' => $entry->expires_at?->isPast() ?? false,
                ];
            }
        }

        return ['decision' => $decision, 'tenant_guard' => $tenantGuard, 'policies' => $rows, 'acl' => $acl, 'context' => $context];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return ProtectedResource|class-string<ProtectedResource>
     */
    private function resolve(string $type, ?string $resourceId, array $attributes): ProtectedResource|string
    {
        if ($type === AdminArea::TYPE) {
            return new AdminArea($resourceId, $attributes);
        }
        $class = Relation::getMorphedModel($type);
        if ($class === null || ! is_a($class, ProtectedResource::class, true)) {
            throw new InvalidArgumentException("Unknown resource type '{$type}' (add it to the morph map).");
        }
        if ($resourceId === null || $resourceId === '') {
            return $class;
        }
        $model = $class::query()->find($resourceId);
        if (! $model instanceof ProtectedResource) {
            throw new InvalidArgumentException("No {$type} #{$resourceId}.");
        }

        return $model;
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{id: string, effect: string, source: string, matched: bool|null, error: string|null, description: string|null}
     */
    private function row(Policy $policy, array $context): array
    {
        try {
            $matched = $this->evaluator->evaluate($policy->condition, $context);
            $error = null;
        } catch (InvalidCondition $e) {
            $matched = null;
            $error = $e->getMessage();
        }

        return [
            'id' => $policy->id(), 'effect' => $policy->effect->value, 'source' => $policy->source,
            'matched' => $matched, 'error' => $error, 'description' => $policy->description,
        ];
    }
}

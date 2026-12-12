<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Contracts\ProtectedResource;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/**
 * The policy decision point (PDP). One instance per request (scoped binding):
 * decisions are memoised for the request and the memo is flushed by any policy,
 * ACL or group change.
 *
 * Order: tenant guard -> ACL deny -> policy error -> ABAC deny -> ACL allow -> ABAC allow -> default deny.
 */
final class PolicyDecisionPoint
{
    /** @var array<string, Decision> */
    private array $memo = [];

    public function __construct(
        private readonly PolicyRepository $policies,
        private readonly AclRepository $acl,
        private readonly DecisionCombiner $combiner,
        private readonly EnvironmentResolver $environment,
        private readonly Permissions $permissions,
        private readonly DecisionLogger $logger,
        private readonly Config $config,
        private readonly Container $app,
    ) {}

    /**
     * Decide and log (sampled). Use for enforcement.
     *
     * @param  ProtectedResource|class-string<ProtectedResource>  $resource  an instance, or a class for type-level actions (create, viewAny)
     * @param  array<string, mixed>  $attributes  resource attributes for type-level checks, e.g. ['tenant_id' => 3, 'classification' => 'secret']
     */
    public function decide(?AccessSubject $subject, string $action, ProtectedResource|string $resource, array $attributes = []): Decision
    {
        return $this->run($subject, $action, $resource, $attributes, true);
    }

    /**
     * Decide without logging. Use for UI hints (which buttons to show) and for
     * simulators ("what if this user had logged in with MFA?"), never for enforcement.
     *
     * $environment overrides env.* attributes for this one decision, e.g.
     * ['mfa_level' => 2, 'ip' => '10.0.0.5', 'time' => '22:00']. A decision with
     * overrides is neither memoised nor served from the memo.
     *
     * @param  ProtectedResource|class-string<ProtectedResource>  $resource
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $environment
     */
    public function check(?AccessSubject $subject, string $action, ProtectedResource|string $resource, array $attributes = [], array $environment = []): Decision
    {
        return $this->run($subject, $action, $resource, $attributes, false, $environment);
    }

    /**
     * Load ACL entries for many resources in one query before deciding on each.
     *
     * @param  iterable<ProtectedResource>  $resources
     */
    public function preload(iterable $resources): void
    {
        $byType = [];
        foreach ($resources as $resource) {
            $id = $resource->accessResourceId();
            if ($id !== null) {
                $byType[$resource->accessResourceType()][] = $id;
            }
        }
        foreach ($byType as $type => $ids) {
            $this->acl->preload($type, $ids);
        }
    }

    public function flush(): void
    {
        $this->memo = [];
        $this->acl->flush();
    }

    /**
     * @param  ProtectedResource|class-string<ProtectedResource>  $resource
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $environment
     */
    private function run(?AccessSubject $subject, string $action, ProtectedResource|string $resource, array $attributes, bool $log, array $environment = []): Decision
    {
        if (is_string($resource)) {
            $instance = new $resource;
            $type = $instance->accessResourceType();
            $id = null;
            /** @var array<string, mixed> $resourceAttributes */
            $resourceAttributes = ConditionEvaluator::normalize($attributes);
            $resourceAttributes['type'] = $type;
            $sensitive = in_array($resourceAttributes['classification'] ?? null, (array) $this->config->get('abac.audit.sensitive_classifications', []), true);
        } else {
            $type = $resource->accessResourceType();
            $id = $resource->accessResourceId();
            $resourceAttributes = $resource->accessResourceAttributes();
            $sensitive = $resource->isSensitiveResource();
        }

        $memoKey = $subject !== null && $id !== null && $environment === []
            ? implode("\0", [$subject->accessSubjectId(), $action, $type, $id])
            : null;
        if ($memoKey !== null && isset($this->memo[$memoKey])) {
            return $this->memo[$memoKey];
        }

        [$decision, $tenant] = $this->evaluate($subject, $action, $type, $id, $resourceAttributes, $attributes, $environment);

        if ($log) {
            $request = $this->app->bound('request') ? $this->app->make('request') : null;
            $this->logger->log($decision, $subject, $action, $type, $id, $tenant, $sensitive, $request instanceof Request ? $request->ip() : null);
        }
        if ($memoKey !== null && (bool) $this->config->get('abac.cache.memoize_decisions', true)) {
            $this->memo[$memoKey] = $decision;
        }

        return $decision;
    }

    /**
     * @param  array<string, mixed>  $resourceAttributes
     * @param  array<string, mixed>  $givenAttributes
     * @param  array<string, mixed>  $environment
     * @return array{0: Decision, 1: string|null}
     */
    private function evaluate(?AccessSubject $subject, string $action, string $type, ?string $id, array $resourceAttributes, array $givenAttributes, array $environment): array
    {
        if ($subject === null) {
            return [Decision::deny(Decision::UNAUTHENTICATED), null];
        }
        $subjectAttributes = $subject->accessSubjectAttributes();

        $tenantValue = null;
        if ((bool) $this->config->get('abac.tenancy.enabled', true)) {
            $subjectKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
            $resourceKey = (string) $this->config->get('abac.tenancy.resource_attribute', 'tenant_id');
            $subjectTenant = ConditionEvaluator::normalize($subjectAttributes[$subjectKey] ?? null);
            // Type-level checks (create, viewAny) default to the subject's own tenant.
            if ($id === null && ! array_key_exists($resourceKey, $givenAttributes)) {
                $resourceAttributes[$resourceKey] = $subjectTenant;
            }
            $tenantValue = $resourceAttributes[$resourceKey] ?? null;
            // same() never matches null: with tenancy on, a subject or record without a
            // tenant reaches nothing. Single-tenant apps set abac.tenancy.enabled = false.
            if (! ConditionEvaluator::same($subjectTenant, $tenantValue)) {
                return [Decision::deny(Decision::TENANT_MISMATCH), is_scalar($tenantValue) ? (string) $tenantValue : null];
            }
        }
        $tenant = is_scalar($tenantValue) ? (string) $tenantValue : null;

        $context = [
            'subject' => $subjectAttributes,
            'resource' => $resourceAttributes,
            'env' => $this->environment->attributes($environment),
            'action' => $action,
        ];

        $decision = $this->combiner->combine(
            $context,
            $subject->accessPrincipals(),
            $this->permissions->bit($action),
            $id === null ? [] : $this->acl->entriesFor($type, $id),
            $this->policies->applicable($type, $action, $tenant),
            CarbonImmutable::now(),
        );

        return [$decision, $tenant];
    }
}

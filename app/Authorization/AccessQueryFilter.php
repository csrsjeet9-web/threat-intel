<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Conditions\QueryConditionCompiler;
use App\Authorization\Conditions\TrustedSqlCondition;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Contracts\ProtectedResource;
use App\Authorization\Exceptions\InvalidCondition;
use App\Authorization\Models\AccessControlEntry;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use LogicException;

/**
 * Pushes the same decision the PDP makes into SQL, so list endpoints return
 * exactly the rows the user may see, in one query (no N+1, no post-filtering,
 * no leaking counts or pagination totals):
 *
 *   tenant = subject tenant
 *   AND NOT (any deny policy)          -- compiled from the condition DSL
 *   AND NOT EXISTS (ACL deny entry)
 *   AND (EXISTS (ACL allow entry) OR any allow policy)
 *
 * The ACL deny is placed before policy-deny in the PDP; in SQL both are
 * conjunctive filters, so the order does not change the result.
 */
final class AccessQueryFilter
{
    public function __construct(
        private readonly PolicyRepository $policies,
        private readonly QueryConditionCompiler $compiler,
        private readonly EnvironmentResolver $environment,
        private readonly Permissions $permissions,
        private readonly Config $config,
    ) {}

    /**
     * @param  EloquentBuilder<covariant Model>  $query
     */
    public function apply(EloquentBuilder $query, ?AccessSubject $subject, string $action): void
    {
        $model = $query->getModel();
        if (! $model instanceof ProtectedResource) {
            throw new LogicException($model::class.' must implement '.ProtectedResource::class.' to use whereAccessible().');
        }
        $base = $query->getQuery();
        if ($subject === null) {
            $base->whereRaw('1 = 0');

            return;
        }

        $type = $model->accessResourceType();
        $columns = [];
        foreach ($model->accessAttributeColumns() as $attribute => $column) {
            $columns[$attribute] = $model->qualifyColumn($column);
        }
        $subjectAttributes = $subject->accessSubjectAttributes();
        $context = [
            'subject' => $subjectAttributes,
            'resource' => ['type' => $type],
            'env' => $this->environment->attributes(),
            'action' => $action,
        ];

        // 1. Tenant guard.
        $tenant = null;
        if ((bool) $this->config->get('abac.tenancy.enabled', true)) {
            $resourceKey = (string) $this->config->get('abac.tenancy.resource_attribute', 'tenant_id');
            $subjectKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
            $subjectTenant = ConditionEvaluator::normalize($subjectAttributes[$subjectKey] ?? null);
            if ($subjectTenant === null || ! isset($columns[$resourceKey])) {
                // Same as the PDP: null never equals null, so a subject without a tenant,
                // or a model without a tenant column, reaches nothing while tenancy is on.
                $base->whereRaw('1 = 0');

                return;
            }
            $base->where($columns[$resourceKey], '=', $subjectTenant);
            $tenant = is_scalar($subjectTenant) ? (string) $subjectTenant : null;
        }

        // 2. Compile policies.
        $denies = [];
        $allows = [];
        $allowAll = false;
        foreach ($this->policies->applicable($type, $action, $tenant) as $policy) {
            try {
                $fragment = $this->compiler->compile($policy->condition, $context, $columns, $policy->key);
            } catch (InvalidCondition) {
                $base->whereRaw('1 = 0'); // policy error: fail closed, like the PDP

                return;
            }
            if ($policy->effect === Effect::Deny) {
                if ($fragment === true) {
                    $base->whereRaw('1 = 0');

                    return;
                }
                if ($fragment instanceof Closure) {
                    $denies[] = $fragment;
                }
            } elseif ($fragment === true) {
                $allowAll = true;
            } elseif ($fragment instanceof Closure) {
                $allows[] = $fragment;
            }
        }

        $bit = $this->permissions->bit($action);
        $principals = $subject->accessPrincipals();

        // 3. Deny filters.
        foreach ($denies as $deny) {
            $base->whereNot(fn (Builder $q) => $deny($q));
        }
        if ($bit !== 0) {
            $base->whereNotExists(fn (Builder $q) => $this->aclSubquery($q, $model, $type, $bit, $principals, Effect::Deny));
        }

        // 4. Allow filters.
        if ($allowAll) {
            return;
        }
        if ($bit === 0 && $allows === []) {
            $base->whereRaw('1 = 0');

            return;
        }
        $base->where(function (Builder $q) use ($allows, $bit, $model, $type, $principals): void {
            if ($bit !== 0) {
                $q->orWhereExists(fn (Builder $sub) => $this->aclSubquery($sub, $model, $type, $bit, $principals, Effect::Allow));
            }
            foreach ($allows as $allow) {
                $q->orWhere(fn (Builder $nested) => $allow($nested));
            }
        });
    }

    /**
     * @param  array<string, list<string>>  $principals
     */
    private function aclSubquery(Builder $q, Model&ProtectedResource $model, string $type, int $bit, array $principals, Effect $effect): void
    {
        $table = (new AccessControlEntry)->getTable();
        $grammar = $q->getGrammar();
        $connection = $q->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : '';
        $cast = in_array($driver, ['mysql', 'mariadb'], true) ? 'CHAR' : 'TEXT';
        $key = $grammar->wrap($model->getQualifiedKeyName());
        $resourceId = $grammar->wrap("{$table}.resource_id");
        $permissions = $grammar->wrap("{$table}.permissions");

        $q->selectRaw('1')
            ->from($table)
            ->where("{$table}.resource_type", '=', $type)
            ->where(new TrustedSqlCondition("{$resourceId} = CAST({$key} AS {$cast})"))
            ->where("{$table}.effect", '=', $effect->value)
            ->where(new TrustedSqlCondition("({$permissions} & {$bit}) <> 0"))
            ->where(fn (Builder $w) => $w->whereNull("{$table}.expires_at")->orWhere("{$table}.expires_at", '>', now()));

        $nonEmpty = array_filter($principals, fn (array $ids): bool => $ids !== []);
        if ($nonEmpty === []) {
            $q->whereRaw('1 = 0');

            return;
        }
        $q->where(function (Builder $w) use ($nonEmpty, $table): void {
            foreach ($nonEmpty as $principalType => $ids) {
                $w->orWhere(fn (Builder $p) => $p
                    ->where("{$table}.principal_type", '=', $principalType)
                    ->whereIn("{$table}.principal_id", $ids));
            }
        });
    }
}

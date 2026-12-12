<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Conditions\ConditionValidator;
use App\Authorization\Conditions\QueryConditionCompiler;
use App\Authorization\Console\ValidatePoliciesCommand;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Register in bootstrap/providers.php:  App\Authorization\AbacServiceProvider::class
 *
 * Stateful services are scoped: one instance per request (and per queued job /
 * Octane request), so memoised decisions never leak between requests.
 */
final class AbacServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConditionEvaluator::class);
        $this->app->singleton(ConditionValidator::class);
        $this->app->singleton(QueryConditionCompiler::class);
        $this->app->singleton(DecisionCombiner::class);
        $this->app->singleton(Permissions::class);
        $this->app->singleton(EnvironmentResolver::class);
        $this->app->singleton(DecisionLogger::class);

        $this->app->scoped(PolicyRepository::class);
        $this->app->scoped(AclRepository::class);
        $this->app->scoped(AuditTrail::class);
        $this->app->scoped(PolicyDecisionPoint::class);
        $this->app->scoped(AccessQueryFilter::class);
        $this->app->scoped(AccessControl::class);
        $this->app->scoped(Abilities::class);
        $this->app->scoped(GateHook::class);
    }

    public function boot(): void
    {
        // Typed ?Authenticatable so the hook also runs for guests (default deny).
        Gate::before(fn (?Authenticatable $user, string $ability, array $arguments = []) => $this->app->make(GateHook::class)($user, $ability, $arguments));

        if ($this->app->runningInConsole()) {
            $this->commands([ValidatePoliciesCommand::class]);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization\Console;

use App\Authorization\Conditions\ConditionValidator;
use App\Authorization\Effect;
use App\Authorization\Models\AccessPolicy;
use App\Authorization\Permissions;
use App\Authorization\PolicyRepository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * php artisan abac:validate  -- exit 1 when any config or database policy is invalid.
 * Run it in CI next to Pest.
 */
#[Description('Validate ABAC policies (condition DSL, attribute catalog, permission map)')]
#[Signature('abac:validate {--no-database : Only check config/abac.php}')]
final class ValidatePoliciesCommand extends Command
{
    public function handle(ConditionValidator $validator, Permissions $permissions): int
    {
        /** @var array<string, list<string>> $catalog */
        $catalog = (array) config('abac.attributes', []);
        $errors = [];

        try {
            $permissions->map();
        } catch (Throwable $e) {
            $errors[] = 'config abac.acl.permissions: '.$e->getMessage();
        }

        $keys = [];
        foreach ((array) config('abac.policies', []) as $i => $data) {
            $data = (array) $data;
            foreach ($validator->validatePolicy($data, $catalog) as $error) {
                $errors[] = "config abac.policies[{$i}]: {$error}";
            }
            $key = is_string($data['key'] ?? null) ? $data['key'] : "#{$i}";
            if (isset($keys[$key])) {
                $errors[] = "config abac.policies: duplicate key '{$key}'";
            }
            $keys[$key] = true;
        }

        $checked = count($keys);
        if (! $this->option('no-database') && Schema::hasTable('access_policies')) {
            foreach (AccessPolicy::query()->orderBy('id')->get() as $policy) {
                $checked++;
                foreach ($validator->validatePolicy($policy->toPolicyArray(), $catalog) as $error) {
                    $errors[] = "database access_policies#{$policy->id}: {$error}";
                }
            }
        }

        foreach ($this->wildcardAllows() as $warning) {
            $this->warn($warning);
        }
        foreach ($errors as $error) {
            $this->error($error);
        }
        if ($errors !== []) {
            return self::FAILURE;
        }
        $this->info("{$checked} ABAC policies valid.");

        return self::SUCCESS;
    }

    /**
     * Allow policies on resource_type '*' silently cover every resource type added
     * later. Not an error (sometimes intended), but always worth a second look.
     *
     * @return list<string>
     */
    private function wildcardAllows(): array
    {
        $warnings = [];
        try {
            $policies = app(PolicyRepository::class)->all();
        } catch (Throwable) {
            return [];
        }
        $reviewed = [];
        foreach ((array) config('abac.policies', []) as $data) {
            $data = (array) $data;
            if (($data['wildcard_type_reviewed'] ?? false) === true && is_string($data['key'] ?? null)) {
                $reviewed[$data['key']] = true;
            }
        }
        foreach ($policies as $policy) {
            $acknowledged = $policy->source === 'config' && isset($reviewed[$policy->key]);
            if ($policy->effect === Effect::Allow && $policy->isWildcardType() && ! $acknowledged) {
                $warnings[] = "warning: allow policy '{$policy->key}' ({$policy->source}) applies to resource_type '*', so it also covers every resource type added later. List the types explicitly unless that is intended.";
            }
        }

        return $warnings;
    }
}

<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Exceptions\InvalidCondition;
use DateTimeInterface;

/**
 * Pure combining logic (no I/O), deny-overrides with default deny:
 *
 *   1. explicit ACL deny          -> deny   (someone deliberately blocked this principal)
 *   2. policy error               -> deny   (fail closed on a broken rule)
 *   3. ABAC deny policy matches   -> deny   (mandatory org rule beats discretionary sharing)
 *   4. ACL allow                  -> allow  (record was shared with this principal)
 *   5. ABAC allow policy matches  -> allow  (owner, role, department ... rules)
 *   6. nothing matched            -> deny   (default deny)
 *
 * The tenant guard runs before this, in PolicyDecisionPoint.
 */
final readonly class DecisionCombiner
{
    public function __construct(private ConditionEvaluator $evaluator) {}

    /**
     * @param  array<string, mixed>  $context  subject, resource, env, action
     * @param  array<string, list<string>>  $principals
     * @param  list<AclEntry>  $entries
     * @param  list<Policy>  $policies  already filtered to this type/action/tenant
     */
    public function combine(array $context, array $principals, int $bit, array $entries, array $policies, DateTimeInterface $now): Decision
    {
        $aclAllow = [];
        $aclDeny = [];
        foreach ($entries as $entry) {
            if (! $entry->appliesTo($principals) || ! $entry->grants($bit) || $entry->isExpired($now)) {
                continue;
            }
            if ($entry->effect === Effect::Deny) {
                $aclDeny[] = $entry->key();
            } else {
                $aclAllow[] = $entry->key();
            }
        }
        if ($aclDeny !== []) {
            return Decision::deny(Decision::ACL_DENY, $aclDeny);
        }

        $deny = [];
        $allow = [];
        $errors = [];
        foreach ($policies as $policy) {
            try {
                $matched = $this->evaluator->evaluate($policy->condition, $context);
            } catch (InvalidCondition) {
                $errors[] = $policy->id();

                continue;
            }
            if (! $matched) {
                continue;
            }
            if ($policy->effect === Effect::Deny) {
                $deny[] = $policy->id();
            } else {
                $allow[] = $policy->id();
            }
        }

        if ($errors !== []) {
            return Decision::deny(Decision::POLICY_ERROR, $errors);
        }
        if ($deny !== []) {
            return Decision::deny(Decision::POLICY_DENY, $deny);
        }
        if ($aclAllow !== []) {
            return Decision::allow(Decision::ACL_ALLOW, $aclAllow);
        }
        if ($allow !== []) {
            return Decision::allow(Decision::POLICY_ALLOW, $allow);
        }

        return Decision::deny(Decision::DEFAULT_DENY);
    }
}

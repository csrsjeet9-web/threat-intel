<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Models\AccessDecisionLog;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Log;

/**
 * Writes access decisions to the access_decision_logs table or a log channel.
 * Sampling: abac.audit.decisions.sample_allow / sample_deny (0.0 .. 1.0).
 * Denials on sensitive resources are always written when always_log_sensitive_denies is on.
 */
final readonly class DecisionLogger
{
    public function __construct(private Config $config) {}

    public function log(
        Decision $decision,
        ?AccessSubject $subject,
        string $action,
        string $resourceType,
        ?string $resourceId,
        ?string $tenantId,
        bool $sensitive,
        ?string $ip,
    ): void {
        $driver = $this->config->get('abac.audit.decisions.driver', 'database');
        if ($driver === 'none') {
            return;
        }
        $always = $decision->denied() && $sensitive
            && (bool) $this->config->get('abac.audit.decisions.always_log_sensitive_denies', true);
        $rate = (float) $this->config->get(
            $decision->allowed ? 'abac.audit.decisions.sample_allow' : 'abac.audit.decisions.sample_deny',
            $decision->allowed ? 0.0 : 1.0,
        );
        if (! $always && ! $this->sampled($rate)) {
            return;
        }

        $row = [
            'user_id' => $subject?->accessSubjectId(),
            'tenant_id' => $tenantId,
            'action' => mb_substr($action, 0, 64),
            'resource_type' => mb_substr($resourceType, 0, 128),
            'resource_id' => $resourceId,
            'allowed' => $decision->allowed,
            'reason' => $decision->reason,
            'matched' => $decision->matched,
            'sensitive' => $sensitive,
            'ip' => $ip,
        ];

        if ($driver === 'log') {
            $channel = $this->config->get('abac.audit.decisions.channel');
            Log::channel(is_string($channel) ? $channel : null)->info('access.decision', $row);

            return;
        }

        AccessDecisionLog::query()->create($row);
    }

    private function sampled(float $rate): bool
    {
        if ($rate >= 1.0) {
            return true;
        }
        if ($rate <= 0.0) {
            return false;
        }

        return random_int(1, 1_000_000) <= (int) round($rate * 1_000_000);
    }
}

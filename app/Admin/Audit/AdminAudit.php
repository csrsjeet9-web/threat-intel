<?php

declare(strict_types=1);

namespace App\Admin\Audit;

use App\Authorization\AuditTrail;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Every admin-panel write goes through here: it runs inside
 * AuditTrail::as($admin, $reason) and writes an access_audit_logs row
 * (actor, event, target, before/after, reason, IP) in the same transaction,
 * so a change without its audit row cannot happen.
 *
 * Writes to ABAC models (AccessPolicy, AccessGroup, AccessControlEntry) audit
 * themselves; wrap them in within() so the actor and reason are recorded.
 */
final readonly class AdminAudit
{
    public const int MIN_REASON = 5;

    public function __construct(private AuditTrail $trail) {}

    /**
     * @template T
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|Closure(T|null): (array<string, mixed>|null)|null  $after
     * @param  Closure(): T|null  $change
     * @return T|null
     */
    public function write(
        AccessSubject $admin,
        string $reason,
        string $event,
        string $targetType,
        string|int|null $targetId,
        ?array $before,
        array|Closure|null $after,
        ?Closure $change = null,
    ): mixed {
        $reason = self::assertReason($reason);

        return $this->trail->as($admin, $reason, fn () => DB::transaction(function () use ($event, $targetType, $targetId, $before, $after, $change) {
            $result = $change === null ? null : $change();
            $afterValues = $after instanceof Closure ? $after($result) : $after;
            $this->trail->record($event, $targetType, $targetId === null ? null : (string) $targetId, $before, $afterValues);

            return $result;
        }));
    }

    /**
     * Run a change that audits itself (ABAC models, AccessControl) with actor + reason.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function within(AccessSubject $admin, string $reason, Closure $change): mixed
    {
        $reason = self::assertReason($reason);

        return $this->trail->as($admin, $reason, fn () => DB::transaction($change));
    }

    public static function assertReason(?string $reason): string
    {
        $reason = trim((string) $reason);
        if (mb_strlen($reason) < self::MIN_REASON) {
            throw AccessControlException::because('Give a reason for this change (at least '.self::MIN_REASON.' characters).');
        }

        return mb_substr($reason, 0, 500);
    }

    /**
     * Replace secret values before they reach the audit log.
     *
     * @param  array<string, mixed>|null  $values
     * @param  list<string>  $secretKeys
     * @return array<string, mixed>|null
     */
    public static function redact(?array $values, array $secretKeys): ?array
    {
        if ($values === null) {
            return null;
        }
        foreach ($secretKeys as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = $values[$key] === null ? null : '[redacted]';
            }
        }

        return $values;
    }
}

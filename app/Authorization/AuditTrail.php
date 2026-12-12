<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Records who changed which policy, ACL entry or group, when and why.
 *
 *   app(AuditTrail::class)->as($admin, 'Ticket SEC-123: contractor offboarded', fn () => $policy->update([...]));
 *
 * Without as(), the actor is the authenticated user (or "system" on the console)
 * and the reason is empty: set abac.audit.require_reason to refuse that.
 */
final class AuditTrail
{
    private ?string $actor = null;

    private ?string $actorTenant = null;

    private ?string $reason = null;

    public function __construct(
        private readonly Container $app,
        private readonly AuthFactory $auth,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function as(?AccessSubject $actor, ?string $reason, Closure $callback): mixed
    {
        [$previousActor, $previousTenant, $previousReason] = [$this->actor, $this->actorTenant, $this->reason];
        if ($actor !== null) {
            $this->actor = $actor->accessSubjectId();
            $this->actorTenant = $this->tenantOfSubject($actor);
        }
        $this->reason = $reason ?? $this->reason;
        try {
            return $callback();
        } finally {
            [$this->actor, $this->actorTenant, $this->reason] = [$previousActor, $previousTenant, $previousReason];
        }
    }

    public function actorId(): string
    {
        if ($this->actor !== null) {
            return $this->actor;
        }
        $id = $this->auth->guard()->id();
        if (is_int($id) || is_string($id)) {
            return (string) $id;
        }

        return $this->app->runningInConsole() ? 'system' : 'anonymous';
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    /**
     * Called before an access-control change is written (model saving/deleting events).
     */
    public function assertReasonGiven(): void
    {
        $required = $this->app->make('config')->get('abac.audit.require_reason', false);
        if ($required === true && ($this->reason === null || trim($this->reason) === '')) {
            throw AccessControlException::because('A reason is required for access-control changes (abac.audit.require_reason).');
        }
    }

    /**
     * Call from created/updated/deleted model events (before the original is synced).
     */
    public function recordModel(string $event, Model $model, bool $created = false): void
    {
        $before = $created ? null : $model->getRawOriginal();
        $after = $model->exists ? $model->attributesToArray() : null;
        $key = $model->getKey();

        $this->record($event, $model->getTable(), is_scalar($key) ? (string) $key : null, $before, $after);
    }

    /**
     * Tenant for an audit row: the explicit one, else the target's tenant_id from the
     * after/before snapshot, else the actor's tenant. Lets a tenant admin see only
     * their tenant's audit trail (filter on tenant_id).
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function tenantFor(?array $before, ?array $after): ?string
    {
        $key = (string) $this->app->make('config')->get('abac.tenancy.resource_attribute', 'tenant_id');
        foreach ([$after, $before] as $snapshot) {
            $value = $snapshot[$key] ?? null;
            if (is_int($value) || is_string($value)) {
                return (string) $value;
            }
        }
        if ($this->actor !== null) {
            return $this->actorTenant;
        }
        $user = $this->auth->guard()->user();

        return $user instanceof AccessSubject ? $this->tenantOfSubject($user) : null;
    }

    private function tenantOfSubject(AccessSubject $subject): ?string
    {
        $key = (string) $this->app->make('config')->get('abac.tenancy.subject_attribute', 'tenant_id');
        $value = $subject->accessSubjectAttributes()[$key] ?? null;

        return is_int($value) || is_string($value) ? (string) $value : null;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $event, string $targetType, ?string $targetId, ?array $before, ?array $after, ?string $tenantId = null): void
    {
        $request = $this->app->bound('request') ? $this->app->make('request') : null;

        AccessAuditLog::query()->create([
            'actor_id' => $this->actorId(),
            'tenant_id' => $tenantId ?? $this->tenantFor($before, $after),
            'event' => $event,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'before' => $before,
            'after' => $after,
            'reason' => $this->reason,
            'ip' => $request instanceof Request ? $request->ip() : null,
        ]);
    }
}

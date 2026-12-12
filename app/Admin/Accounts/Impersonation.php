<?php

declare(strict_types=1);

namespace App\Admin\Accounts;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Admin\Contracts\AdminManageable;
use App\Admin\Models\AdminImpersonation;
use App\Admin\Settings\SettingsRepository;
use App\Authorization\AuditTrail;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use Carbon\CarbonImmutable;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * "Log in as": the admin stays signed in on the panel guard while the app
 * guard is pointed at the target account for a limited time.
 *
 * - Needs users.impersonate on the target (ABAC), a reason, and a time limit
 *   (min of the requested minutes, the security setting and the config ceiling).
 * - Never for accounts holding an admin role (super-admins included), suspended
 *   accounts, or yourself; enforced here in code as well as by ABAC policies.
 * - No Login event fires and the target's remember token is never touched; the
 *   admin's own app session (if any) is restored when impersonation ends.
 * - Start and end are audited; HandleImpersonation ends it on expiry, when the
 *   admin signs out of the panel, or when the row is revoked (e.g. suspension).
 */
final class Impersonation
{
    public const SESSION_KEY = 'admin_panel.impersonation';

    public function __construct(
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
        private readonly AuditTrail $trail,
        private readonly AuthFactory $auth,
        private readonly Config $config,
        private readonly SettingsRepository $settings,
    ) {}

    public function start(AccessSubject $admin, Model&AdminManageable $target, string $reason, int $minutes, Session $session): AdminImpersonation
    {
        $this->gate->authorize($admin, 'users.impersonate', $target);
        if ($target->accessSubjectId() === $admin->accessSubjectId()) {
            throw AccessControlException::because('You cannot impersonate yourself.');
        }
        if ($this->gate->classify($target) !== 'standard') {
            throw AccessControlException::because('Accounts with an admin role cannot be impersonated.');
        }
        if ($target->isSuspended()) {
            throw AccessControlException::because('Suspended accounts cannot be impersonated.');
        }
        if ($this->current($session) !== null) {
            throw AccessControlException::because('Stop the current impersonation first.');
        }
        $limit = min(
            (int) $this->config->get('admin-panel.impersonation.max_minutes', 30),
            (int) $this->settings->get('security', 'impersonation_minutes'),
        );
        $minutes = max(1, min($minutes, $limit));
        $started = CarbonImmutable::now();
        $expires = $started->addMinutes($minutes);

        /** @var AdminImpersonation $record */
        $record = $this->audit->write($admin, $reason, 'user.impersonation_started', $target->getTable(), $target->getKey(), null,
            ['minutes' => $minutes, 'expires_at' => (string) $expires],
            function () use ($admin, $target, $reason, $started, $expires): AdminImpersonation {
                $record = new AdminImpersonation;
                $record->forceFill([
                    'impersonator_id' => $admin->accessSubjectId(),
                    'impersonated_id' => $target->accessSubjectId(),
                    'reason' => AdminAudit::assertReason($reason),
                    'started_at' => $started,
                    'expires_at' => $expires,
                    'ip' => request()->ip(),
                ])->save();

                return $record;
            });

        $guard = $this->appGuard();
        $session->put(self::SESSION_KEY, [
            'id' => $record->id,
            'impersonator_id' => $admin->accessSubjectId(),
            'impersonated_id' => $target->accessSubjectId(),
            'expires_at' => $expires->getTimestamp(),
            'previous_app_user' => $session->get($guard->getName()),
        ]);
        $session->put($guard->getName(), $target->getKey());
        $session->forget('password_hash_'.$this->appGuardName());
        $session->migrate(true);
        $guard->forgetUser();

        return $record;
    }

    /**
     * @return array{id: int, impersonator_id: string, impersonated_id: string, expires_at: int, previous_app_user: mixed}|null
     */
    public function current(Session $session): ?array
    {
        $value = $session->get(self::SESSION_KEY);
        if (! is_array($value) || ! isset($value['id'], $value['impersonator_id'], $value['impersonated_id'], $value['expires_at'])) {
            return null;
        }

        /** @var array{id: int, impersonator_id: string, impersonated_id: string, expires_at: int, previous_app_user: mixed} $value */
        return $value;
    }

    /**
     * End the impersonation in this session. $endReason: stopped | expired | admin_logged_out | revoked.
     */
    public function stop(Session $session, string $endReason = 'stopped'): void
    {
        $current = $this->current($session);
        if ($current === null) {
            return;
        }
        $guard = $this->appGuard();
        $previous = $current['previous_app_user'];
        $previous === null ? $session->forget($guard->getName()) : $session->put($guard->getName(), $previous);
        $session->forget([self::SESSION_KEY, 'password_hash_'.$this->appGuardName()]);
        $session->migrate(true);
        $guard->forgetUser();

        $record = AdminImpersonation::query()->find($current['id']);
        $admin = $this->findUser($current['impersonator_id']);
        $this->trail->as($admin, "Impersonation ended: {$endReason}", function () use ($record, $current, $endReason): void {
            if ($record !== null && $record->ended_at === null) {
                $record->forceFill(['ended_at' => now(), 'end_reason' => $endReason])->save();
            }
            $this->trail->record('user.impersonation_ended', 'users', $current['impersonated_id'], null, ['impersonation_id' => $current['id'], 'end_reason' => $endReason]);
        });
    }

    /**
     * Why the impersonation in this session must end now, or null if it may go on.
     */
    public function shouldEnd(Session $session): ?string
    {
        $current = $this->current($session);
        if ($current === null) {
            return null;
        }
        if ($current['expires_at'] <= now()->getTimestamp()) {
            return 'expired';
        }
        $adminId = $this->auth->guard((string) $this->config->get('admin-panel.guard', 'admin'))->id();
        if (! is_scalar($adminId) || (string) $adminId !== $current['impersonator_id']) {
            return 'admin_logged_out';
        }
        $appId = $session->get($this->appGuard()->getName());
        if (! is_scalar($appId) || (string) $appId !== $current['impersonated_id']) {
            return 'stopped';
        }
        $record = AdminImpersonation::query()->find($current['id']);
        if ($record === null || $record->ended_at !== null) {
            return 'revoked';
        }

        return null;
    }

    private function appGuardName(): string
    {
        return (string) $this->config->get('admin-panel.app_guard', 'web');
    }

    private function appGuard(): SessionGuard
    {
        $guard = $this->auth->guard($this->appGuardName());
        if (! $guard instanceof SessionGuard) {
            throw new LogicException('Impersonation needs a session guard for admin-panel.app_guard.');
        }

        return $guard;
    }

    private function findUser(string $id): ?AccessSubject
    {
        /** @var class-string<Model> $model */
        $model = $this->config->get('admin-panel.user_model', 'App\\Models\\User');
        $user = $model::query()->find($id);

        return $user instanceof AccessSubject ? $user : null;
    }
}

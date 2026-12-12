<?php

declare(strict_types=1);

namespace App\Admin\Listeners;

use App\Admin\Contracts\AdminManageable;
use App\Admin\Models\SecurityEvent;
use App\Admin\Settings\SettingsRepository;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Validated;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Account lockout and login telemetry for every guard (app and panel):
 *   Failed     record, count, lock the account after the configured threshold
 *   Validated  refuse a correct password for a suspended or locked account
 *   Login      record, reset the counter, stamp last_login_at
 * (EnsureAccountIsUsable also signs such accounts out on any later request.)
 */
final class LoginSecurity
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Failed::class, [self::class, 'failed']);
        $events->listen(Validated::class, [self::class, 'validated']);
        $events->listen(Login::class, [self::class, 'login']);
    }

    public function failed(Failed $event): void
    {
        $user = $event->user;
        $this->record(SecurityEvent::LOGIN_FAILED, $user instanceof Model ? $user->getKey() : null, $this->identifier($event->credentials), $event->guard);
        if (! $user instanceof Model || ! $user instanceof AdminManageable) {
            return;
        }
        $user->newQuery()->whereKey($user->getKey())->increment('failed_login_count');
        $count = (int) $user->newQuery()->whereKey($user->getKey())->value('failed_login_count');
        $threshold = (int) $this->settings->get('security', 'lockout_threshold');
        if ($threshold > 0 && $count >= $threshold && ! $user->isLocked()) {
            $user->newQuery()->whereKey($user->getKey())->update([
                'locked_until' => now()->addMinutes((int) $this->settings->get('security', 'lockout_minutes')),
            ]);
            $this->record(SecurityEvent::LOCKOUT, $user->getKey(), $this->identifier($event->credentials), $event->guard);
        }
    }

    /**
     * @throws ValidationException
     */
    public function validated(Validated $event): void
    {
        $user = $event->user;
        if (! $user instanceof AdminManageable || (! $user->isSuspended() && ! $user->isLocked())) {
            return;
        }
        $this->record(SecurityEvent::BLOCKED_LOGIN, $user instanceof Model ? $user->getKey() : null, null, $event->guard);
        $message = $user->isSuspended() ? 'This account is suspended.' : 'This account is temporarily locked. Try again later or contact support.';

        throw ValidationException::withMessages(['email' => $message, 'data.email' => $message]);
    }

    public function login(Login $event): void
    {
        $user = $event->user;
        $this->record(SecurityEvent::LOGIN_SUCCEEDED, $user instanceof Model ? $user->getKey() : null, null, $event->guard);
        if ($user instanceof Model && $user instanceof AdminManageable) {
            $user->newQuery()->whereKey($user->getKey())->update(['failed_login_count' => 0, 'last_login_at' => now()]);
        }
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function identifier(array $credentials): ?string
    {
        $value = $credentials['email'] ?? $credentials['username'] ?? null;

        return is_string($value) ? Str::limit(Str::lower($value), 250, '') : null;
    }

    private function record(string $type, mixed $userId, ?string $identifier, ?string $guard): void
    {
        try {
            SecurityEvent::query()->create([
                'type' => $type,
                'user_id' => is_int($userId) || is_string($userId) ? $userId : null,
                'identifier' => $identifier,
                'guard' => $guard,
                'ip' => request()->ip(),
            ]);
        } catch (Throwable) {
            // never break a login because telemetry failed (e.g. table not migrated yet)
        }
    }
}

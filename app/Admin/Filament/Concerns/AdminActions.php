<?php

declare(strict_types=1);

namespace App\Admin\Filament\Concerns;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Shared pieces for admin actions: the mandatory reason field, the current
 * admin, and turning refusals from the services into notifications.
 */
final class AdminActions
{
    public static function reasonField(string $name = 'reason'): Textarea
    {
        return Textarea::make($name)
            ->label('Reason (recorded in the audit log)')
            ->required()
            ->minLength(AdminAudit::MIN_REASON)
            ->maxLength(500)
            ->rows(2)
            ->dehydrated();
    }

    public static function admin(): AccessSubject
    {
        $admin = app(AdminGate::class)->admin();
        if ($admin === null) {
            throw new AuthorizationException('Not signed in to the admin panel.');
        }

        return $admin;
    }

    /**
     * Run a service call; show refusals as a notification instead of an error page.
     *
     * @param  Closure(): mixed  $callback
     */
    public static function attempt(Closure $callback, ?string $success = null): bool
    {
        try {
            $callback();
        } catch (AccessControlException|AuthorizationException $e) {
            Notification::make()->danger()->title('Not done')->body($e->getMessage())->send();

            return false;
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not done')->body(implode(' ', $e->validator->errors()->all()))->send();

            return false;
        }
        if ($success !== null) {
            Notification::make()->success()->title($success)->send();
        }

        return true;
    }

    public static function reason(mixed $data): string
    {
        return is_array($data) && is_string($data['reason'] ?? null) ? $data['reason'] : '';
    }
}

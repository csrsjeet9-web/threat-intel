<?php

declare(strict_types=1);

namespace App\Admin\Http\Middleware;

use App\Admin\Accounts\Impersonation;
use App\Admin\Contracts\AdminManageable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * In the app's "web" (and "api") group: signs out suspended or locked accounts
 * on their next request (whatever login path they used) and sends accounts with
 * a forced password reset to the reset page.
 */
final class EnsureAccountIsUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard((string) config('admin-panel.app_guard', 'web'));
        $user = $guard->user();
        if (! $user instanceof AdminManageable) {
            return $next($request);
        }
        $impersonating = $request->hasSession() && $request->session()->has(Impersonation::SESSION_KEY);

        if ($user->isSuspended() || $user->isLocked()) {
            $guard->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            abort_if($request->expectsJson(), 403, 'Account unavailable.');

            return redirect()->to('/')->with('status', 'Your account is not available. Contact support.');
        }

        if (! $impersonating && $user->mustResetPassword() && ! $this->allowed($request)) {
            abort_if($request->expectsJson(), 403, 'Password reset required.');
            $target = (string) config('admin-panel.password_reset.redirect_to', 'password.request');

            return redirect()->to(Route::has($target) ? route($target) : $target)
                ->with('status', 'Please choose a new password to continue.');
        }

        return $next($request);
    }

    private function allowed(Request $request): bool
    {
        $name = $request->route()?->getName();
        if ($name === null) {
            return false;
        }
        foreach ((array) config('admin-panel.password_reset.allowed_routes', []) as $pattern) {
            if (is_string($pattern) && Str::is($pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}

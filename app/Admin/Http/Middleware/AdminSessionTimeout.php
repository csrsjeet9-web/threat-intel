<?php

declare(strict_types=1);

namespace App\Admin\Http\Middleware;

use App\Admin\Accounts\Impersonation;
use App\Admin\Settings\SettingsRepository;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Panel middleware: signs the admin out after the idle timeout from the
 * security settings (ASVS session timeouts) and ends any impersonation.
 */
final class AdminSessionTimeout
{
    public const KEY = 'admin_panel.last_seen';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly Impersonation $impersonation,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Filament::auth();
        if ($request->hasSession() && $guard->check()) {
            $session = $request->session();
            $idle = max(1, (int) $this->settings->get('security', 'admin_idle_minutes')) * 60;
            $last = $session->get(self::KEY);
            if (is_int($last) && now()->getTimestamp() - $last > $idle) {
                $this->impersonation->stop($session, 'admin_logged_out');
                $guard->logout();
                $session->forget(self::KEY);
                $session->regenerateToken();

                return redirect()->guest(Filament::getLoginUrl() ?? '/');
            }
            $session->put(self::KEY, now()->getTimestamp());
        }

        return $next($request);
    }
}

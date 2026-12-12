<?php

declare(strict_types=1);

namespace App\Admin\Http\Middleware;

use App\Admin\Accounts\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * In the app's "web" group: ends an impersonation that expired, was revoked or
 * whose admin signed out of the panel, and makes sure the banner is shown.
 */
final readonly class HandleImpersonation
{
    public function __construct(private Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $session = $request->session();
        $reason = $this->impersonation->shouldEnd($session);
        if ($reason !== null) {
            $this->impersonation->stop($session, $reason);

            return redirect()->to('/')->with('status', 'Impersonation ended ('.str_replace('_', ' ', $reason).').');
        }

        $response = $next($request);

        if ($this->impersonation->current($session) !== null && (bool) config('admin-panel.impersonation.inject_banner', true)) {
            $this->injectBanner($response);
        }

        return $response;
    }

    private function injectBanner(SymfonyResponse $response): void
    {
        if (! $response instanceof Response) {
            return;
        }
        $type = (string) $response->headers->get('Content-Type', 'text/html');
        $content = $response->getContent();
        if (! str_contains($type, 'text/html') || ! is_string($content) || str_contains($content, 'data-admin-impersonation-banner')) {
            return;
        }
        $banner = view('components.admin-panel.impersonation-banner')->render();
        $patched = preg_replace('/<body\b[^>]*>/i', '$0'.str_replace(['\\', '$'], ['\\\\', '\\$'], $banner), $content, 1);
        if (is_string($patched)) {
            $response->setContent($patched);
        }
    }
}

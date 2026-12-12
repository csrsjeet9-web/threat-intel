<?php

declare(strict_types=1);

namespace App\Authorization;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/**
 * Environment attributes (env.*) for policy conditions:
 *   now        'Y-m-d H:i:s' in the app timezone (comparable with timestamp columns)
 *   time       'H:i' in the business timezone (abac.environment.timezone)
 *   weekday    1 (Mon) .. 7 (Sun) in the business timezone
 *   ip         client IP as Laravel resolves it (configure TrustProxies!)
 *   mfa_level  0 none, 1 password, 2 second factor, 3 phishing-resistant (set by your login code)
 *   channel    'web' or 'console'
 */
final class EnvironmentResolver
{
    public function __construct(
        private readonly Container $app,
        private readonly Config $config,
    ) {}

    /**
     * @param  array<string, mixed>  $overrides  replace individual env attributes (simulators, tests)
     * @return array<string, mixed>
     */
    public function attributes(array $overrides = []): array
    {
        $request = $this->app->bound('request') ? $this->app->make('request') : null;
        $request = $request instanceof Request ? $request : null;

        $appTz = $this->config->get('app.timezone', 'UTC');
        $businessTz = $this->config->get('abac.environment.timezone') ?? $appTz;
        $now = CarbonImmutable::now(is_string($appTz) ? $appTz : 'UTC');
        $local = $now->setTimezone(is_string($businessTz) ? $businessTz : 'UTC');

        return array_replace([
            'now' => $now->format('Y-m-d H:i:s'),
            'time' => $local->format('H:i'),
            'weekday' => (int) $local->format('N'),
            'ip' => $request?->ip(),
            'mfa_level' => $this->mfaLevel($request),
            'channel' => $this->app->runningInConsole() ? 'console' : 'web',
        ], $overrides);
    }

    private function mfaLevel(?Request $request): int
    {
        if ($request === null) {
            return 0;
        }
        $fromAttributes = $request->attributes->get('abac.mfa_level');
        if (is_int($fromAttributes)) {
            return $fromAttributes;
        }
        $key = $this->config->get('abac.environment.mfa_session_key', 'auth.mfa_level');
        if (is_string($key) && $request->hasSession()) {
            $level = $request->session()->get($key, 0);

            return is_numeric($level) ? (int) $level : 0;
        }

        return 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Admin\Monitoring;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Authorization\Contracts\AccessSubject;
use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Read-only facts for the System page, the scheduler heartbeat, the backup
 * status written by the weekly dump job, and the maintenance-mode switch.
 */
final class SystemInfo
{
    public function __construct(
        private readonly Application $app,
        private readonly Config $config,
        private readonly CacheFactory $cache,
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @return array<string, string>
     */
    public function versions(): array
    {
        $versions = ['PHP' => PHP_VERSION, 'Laravel' => $this->app->version()];
        foreach (['filament/filament' => 'Filament', 'livewire/livewire' => 'Livewire', 'laravel/pennant' => 'Pennant', 'laravel/sanctum' => 'Sanctum'] as $package => $label) {
            if (InstalledVersions::isInstalled($package)) {
                $versions[$label] = (string) InstalledVersions::getPrettyVersion($package);
            }
        }

        return $versions;
    }

    /**
     * @return array<string, string>
     */
    public function drivers(): array
    {
        return [
            'Environment' => (string) $this->app->environment(),
            'Debug mode' => (bool) $this->config->get('app.debug') ? 'ON (turn off in production)' : 'off',
            'Database' => (string) DB::connection()->getDriverName(),
            'Cache' => (string) $this->config->get('cache.default'),
            'Queue' => (string) $this->config->get('queue.default'),
            'Session' => (string) $this->config->get('session.driver'),
            'Mail' => (string) $this->config->get('mail.default'),
        ];
    }

    /**
     * @return array{pending: int|null, failed: int|null, heartbeat: string|null, heartbeat_ok: bool}
     */
    public function queueAndSchedule(): array
    {
        $count = function (string $table): ?int {
            try {
                return Schema::hasTable($table) ? (int) DB::table($table)->count() : null;
            } catch (Throwable) {
                return null;
            }
        };
        $beat = $this->cache->store()->get($this->heartbeatKey());

        return [
            'pending' => $this->config->get('queue.default') === 'database' ? $count('jobs') : null,
            'failed' => $count('failed_jobs'),
            'heartbeat' => is_int($beat) ? date('Y-m-d H:i:s', $beat) : null,
            'heartbeat_ok' => is_int($beat) && now()->getTimestamp() - $beat < 180,
        ];
    }

    public function recordHeartbeat(): void
    {
        $this->cache->store()->put($this->heartbeatKey(), now()->getTimestamp(), 3600);
    }

    /**
     * @return array{recorded: bool, ok: bool, finished_at: string|null, age_days: float|null, stale: bool, file: string|null, size: string|null, message: string|null}
     */
    public function backupStatus(): array
    {
        $path = (string) $this->config->get('admin-panel.backups.status_path');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($data) || ! isset($data['finished_at']) || ! is_string($data['finished_at'])) {
            return ['recorded' => false, 'ok' => false, 'finished_at' => null, 'age_days' => null, 'stale' => true, 'file' => null, 'size' => null, 'message' => 'No backup has been recorded yet.'];
        }
        $age = (now()->getTimestamp() - (int) strtotime($data['finished_at'])) / 86400;

        return [
            'recorded' => true,
            'ok' => (bool) ($data['ok'] ?? false),
            'finished_at' => $data['finished_at'],
            'age_days' => round($age, 1),
            'stale' => $age > (float) $this->config->get('admin-panel.backups.max_age_days', 8),
            'file' => isset($data['file']) && is_string($data['file']) ? $data['file'] : null,
            'size' => isset($data['size']) && is_scalar($data['size']) ? (string) $data['size'] : null,
            'message' => isset($data['message']) && is_string($data['message']) ? $data['message'] : null,
        ];
    }

    public function isDown(): bool
    {
        return $this->app->isDownForMaintenance();
    }

    /**
     * Put the app into maintenance mode. The acting admin gets the bypass cookie
     * so the panel stays reachable; the secret is returned once and never stored by us.
     */
    public function enableMaintenance(AccessSubject $admin, string $reason): string
    {
        $this->gate->authorize($admin, 'system.maintenance');
        $secret = Str::random(40);
        $this->audit->write($admin, $reason, 'system.maintenance_on', 'system', 'maintenance', ['down' => false], ['down' => true], function () use ($secret): void {
            Artisan::call('down', ['--secret' => $secret, '--retry' => 60]);
        });
        Cookie::queue(MaintenanceModeBypassCookie::create($secret));

        return $secret;
    }

    public function disableMaintenance(AccessSubject $admin, string $reason): void
    {
        $this->gate->authorize($admin, 'system.maintenance');
        $this->audit->write($admin, $reason, 'system.maintenance_off', 'system', 'maintenance', ['down' => true], ['down' => false], function (): void {
            Artisan::call('up');
        });
    }

    private function heartbeatKey(): string
    {
        return (string) $this->config->get('admin-panel.monitoring.heartbeat_cache_key', 'admin-panel:schedule-heartbeat');
    }
}

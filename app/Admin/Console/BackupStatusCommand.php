<?php

declare(strict_types=1);

namespace App\Admin\Console;

use App\Admin\Monitoring\SystemInfo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Called by the weekly database dump job (see docs/ADMIN-PANEL.md, "Backups"):
 *   php artisan admin-panel:backup-status --record --ok --file=db-2026-11-22.dump.age --size=48M
 *   php artisan admin-panel:backup-status --record --failed --message="pg_dump exit 1"
 * Without --record it prints the current status (exit 1 when missing, failed or stale).
 */
#[Description('Record or show the status of the weekly database backup')]
#[Signature('admin-panel:backup-status
        {--record : Record the result of a backup run}
        {--ok : The run succeeded}
        {--failed : The run failed}
        {--file= : Name of the dump (no secrets, no full URLs)}
        {--size= : Size, e.g. 48M}
        {--message= : Short note}')]
final class BackupStatusCommand extends Command
{
    public function handle(SystemInfo $info): int
    {
        if ($this->option('record')) {
            $path = (string) config('admin-panel.backups.status_path');
            File::ensureDirectoryExists(dirname($path));
            $data = [
                'ok' => (bool) $this->option('ok') && ! $this->option('failed'),
                'finished_at' => now()->toIso8601String(),
                'file' => $this->stringOption('file'),
                'size' => $this->stringOption('size'),
                'message' => $this->stringOption('message'),
            ];
            File::put($path, (string) json_encode($data, JSON_PRETTY_PRINT));
            $this->info('Backup status recorded.');

            return self::SUCCESS;
        }
        $status = $info->backupStatus();
        $this->table(['Key', 'Value'], collect($status)->map(fn ($v, $k) => [$k, is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v])->values()->all());

        return $status['ok'] && ! $status['stale'] ? self::SUCCESS : self::FAILURE;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? mb_substr($value, 0, 200) : null;
    }
}

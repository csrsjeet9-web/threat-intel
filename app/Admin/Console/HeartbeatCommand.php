<?php

declare(strict_types=1);

namespace App\Admin\Console;

use App\Admin\Monitoring\SystemInfo;
use Illuminate\Console\Command;

/** Scheduled every minute by AdminServiceProvider; the System page shows its age. */
final class HeartbeatCommand extends Command
{
    protected $signature = 'admin-panel:heartbeat';

    protected $description = 'Record that the scheduler is running (shown on the admin System page)';

    public function handle(SystemInfo $info): int
    {
        $info->recordHeartbeat();

        return self::SUCCESS;
    }
}

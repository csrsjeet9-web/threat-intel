<?php

declare(strict_types=1);

namespace App\Admin\Console;

use App\Admin\Monitoring\SystemInfo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Scheduled every minute by AdminServiceProvider; the System page shows its age. */
#[Description('Record that the scheduler is running (shown on the admin System page)')]
#[Signature('admin-panel:heartbeat')]
final class HeartbeatCommand extends Command
{
    public function handle(SystemInfo $info): int
    {
        $info->recordHeartbeat();

        return self::SUCCESS;
    }
}

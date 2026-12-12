<?php

declare(strict_types=1);

namespace App\Admin\Filament\Pages;

use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Widgets\RecentAdminActions;
use App\Admin\Filament\Widgets\RecentImpersonations;
use App\Admin\Filament\Widgets\SecurityOverview;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Security dashboard';

    public static function canAccess(): bool
    {
        return app(AdminGate::class)->can('admin.access');
    }

    public function getWidgets(): array
    {
        return [SecurityOverview::class, RecentAdminActions::class, RecentImpersonations::class];
    }
}

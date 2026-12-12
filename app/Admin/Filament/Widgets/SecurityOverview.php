<?php

declare(strict_types=1);

namespace App\Admin\Filament\Widgets;

use App\Admin\Authorization\AdminGate;
use App\Admin\Models\AdminImpersonation;
use App\Admin\Models\SecurityEvent;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

class SecurityOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return app(AdminGate::class)->can('dashboard.view');
    }

    protected function getStats(): array
    {
        /** @var class-string<Model> $model */
        $model = config('admin-panel.user_model', User::class);
        $failed = SecurityEvent::query()->where('type', SecurityEvent::LOGIN_FAILED)->where('created_at', '>=', now()->subDay())->count();
        $lockouts = SecurityEvent::query()->where('type', SecurityEvent::LOCKOUT)->where('created_at', '>=', now()->subDay())->count();

        return [
            Stat::make('Failed logins (24h)', (string) $failed)->description($lockouts.' lockouts')->color($failed > 50 ? 'danger' : 'gray'),
            Stat::make('Locked accounts', (string) $model::query()->where('locked_until', '>', now())->count()),
            Stat::make('Suspended accounts', (string) $model::query()->whereNotNull('suspended_at')->count()),
            Stat::make('Active impersonations', (string) AdminImpersonation::query()->active()->count())
                ->description(AdminImpersonation::query()->where('started_at', '>=', now()->subDays(7))->count().' in the last 7 days'),
        ];
    }
}

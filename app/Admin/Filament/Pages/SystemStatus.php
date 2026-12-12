<?php

declare(strict_types=1);

namespace App\Admin\Filament\Pages;

use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Concerns\AdminPageAccess;
use App\Admin\Monitoring\SystemInfo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Versions, drivers, queue/scheduler health, backup status and the maintenance switch. */
class SystemStatus extends Page
{
    use AdminPageAccess;

    protected static string $adminPermission = 'system.view';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static string|UnitEnum|null $navigationGroup = 'Monitoring';

    protected static ?string $navigationLabel = 'System';

    protected static ?string $title = 'System';

    protected static ?string $slug = 'system';

    protected static ?int $navigationSort = 42;

    protected string $view = 'admin-panel.filament.system-status';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $info = app(SystemInfo::class);

        return [
            'versions' => $info->versions(),
            'drivers' => $info->drivers(),
            'queue' => $info->queueAndSchedule(),
            'backup' => $info->backupStatus(),
            'down' => $info->isDown(),
        ];
    }

    protected function getHeaderActions(): array
    {
        $gate = app(AdminGate::class);
        $info = app(SystemInfo::class);

        return [
            Action::make('maintenanceOn')->label('Enable maintenance mode')->color('danger')->icon(Heroicon::OutlinedWrenchScrewdriver)
                ->visible(fn (): bool => ! $info->isDown() && $gate->can('system.maintenance'))
                ->requiresConfirmation()->modalDescription('Visitors get a 503 page. You keep access through a bypass cookie.')
                ->schema([AdminActions::reasonField()])
                ->action(function (array $data) use ($info): void {
                    $secret = null;
                    AdminActions::attempt(function () use ($info, $data, &$secret): void {
                        $secret = $info->enableMaintenance(AdminActions::admin(), AdminActions::reason($data));
                    });
                    if ($secret !== null) {
                        Notification::make()->warning()->persistent()->title('Maintenance mode is on')
                            ->body('Bypass URL for other admins (shown once): '.url($secret))->send();
                    }
                }),
            Action::make('maintenanceOff')->label('Disable maintenance mode')->color('success')
                ->visible(fn (): bool => $info->isDown() && $gate->can('system.maintenance'))
                ->requiresConfirmation()->schema([AdminActions::reasonField()])
                ->action(fn (array $data) => AdminActions::attempt(fn () => $info->disableMaintenance(AdminActions::admin(), AdminActions::reason($data)), 'The app is live again')),
        ];
    }
}

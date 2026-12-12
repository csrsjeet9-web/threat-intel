<?php

use App\Admin\Accounts\AccountManager;
use App\Admin\Features\FeatureFlags;
use App\Admin\Filament\Pages\SystemStatus;
use App\Admin\Filament\Resources\Logs\Pages\ListAuditLogs;
use App\Admin\Filament\Resources\Logs\Pages\ListDecisionLogs;
use App\Admin\Filament\Widgets\RecentAdminActions;
use App\Admin\Filament\Widgets\SecurityOverview;
use App\Admin\Monitoring\CsvExport;
use App\Admin\Monitoring\SystemInfo;
use App\Admin\Settings\SettingsRepository;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessAuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Tests\Support\Admin\AdminFixtures;

uses(RefreshDatabase::class);

beforeEach(fn () => AdminFixtures::boot());

it('writes an audit row with actor and reason for every kind of admin write', function () {
    $super = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));
    $user = AdminFixtures::user();
    $accounts = app(AccountManager::class);

    $accounts->updateProfile($super, $user, 'Typo in name', 'Fixed Name', $user->email);
    $accounts->unlock($super, $user, 'Phone verified');
    $accounts->forcePasswordReset($super, $user, 'Breach response', false);
    $accounts->revokeSessions($super, $user, 'Breach response');
    app(SettingsRepository::class)->save($super, 'Harden sessions', 'security', ['session_lifetime' => 60]);
    app(FeatureFlags::class)->set($super, 'Pilot', 'new-dashboard', 'user', (string) $user->id, true);

    $rows = AccessAuditLog::query()->whereIn('event', [
        'user.profile_updated', 'user.unlocked', 'user.password_reset_forced', 'user.sessions_revoked', 'settings.updated', 'feature.set',
    ])->get();
    expect($rows)->toHaveCount(6)
        ->and($rows->pluck('actor_id')->unique()->all())->toBe([(string) $super->id])
        ->and($rows->every(fn ($r) => strlen((string) $r->reason) >= 5))->toBeTrue();
});

it('exports the filtered audit log as CSV and audits the export', function () {
    $super = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));
    app(SettingsRepository::class)->save($super, '=HYPERLINK("http://evil")', 'security', ['session_lifetime' => 90]);

    Livewire::test(ListAuditLogs::class)->callAction('export')->assertFileDownloaded();
    expect(AccessAuditLog::query()->where('event', 'log.exported')->exists())->toBeTrue();

    $csv = CsvExport::download('x.csv', AccessAuditLog::query()->where('event', 'settings.updated'), ['reason'], fn ($r) => [$r->reason]);
    ob_start();
    $csv->sendContent();
    expect(ob_get_clean())->toContain("'=HYPERLINK");
});

it('hides export from roles without audit.export and the logs from roles without audit.view', function () {
    AdminFixtures::signIn(AdminFixtures::admin('support'));
    $this->get('/admin/audit-log')->assertForbidden();

    AdminFixtures::signIn(AdminFixtures::admin('security-admin'));
    Livewire::test(ListDecisionLogs::class)->assertActionVisible('export');
});

it('neutralises spreadsheet formulas in CSV cells', function () {
    expect(CsvExport::cell('=1+1'))->toBe("'=1+1")
        ->and(CsvExport::cell('@SUM(A1)'))->toBe("'@SUM(A1)")
        ->and(CsvExport::cell('-2'))->toBe("'-2")
        ->and(CsvExport::cell('plain'))->toBe('plain')
        ->and(CsvExport::cell(['a' => 1]))->toBe('{"a":1}');
});

it('resolves feature flags user > tenant > global > default and purges Pennant on change', function () {
    $super = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));
    $flags = app(FeatureFlags::class);
    $alice = AdminFixtures::user(tenant: 1);
    $bob = AdminFixtures::user(tenant: 2);

    expect(Feature::for($alice)->active('new-dashboard'))->toBeFalse();
    $flags->set($super, 'Beta for everyone', 'new-dashboard', 'global', null, true);
    expect(Feature::for($alice)->active('new-dashboard'))->toBeTrue();   // stored value was purged
    $flags->set($super, 'Not for tenant 2', 'new-dashboard', 'tenant', '2', false);
    $flags->set($super, 'Bob pilots', 'new-dashboard', 'user', (string) $bob->id, true);

    expect(Feature::for($alice)->active('new-dashboard'))->toBeTrue()
        ->and(Feature::for(AdminFixtures::user(tenant: 2))->active('new-dashboard'))->toBeFalse()
        ->and(Feature::for($bob)->active('new-dashboard'))->toBeTrue();
});

it('keeps tenant config-admins to their own tenant when toggling flags', function () {
    $config = AdminFixtures::signIn(AdminFixtures::admin('config-admin', tenant: 1));
    $flags = app(FeatureFlags::class);

    expect(fn () => $flags->set($config, 'Everyone', 'new-dashboard', 'global', null, true))->toThrow(AccessControlException::class)
        ->and(fn () => $flags->set($config, 'Other tenant', 'new-dashboard', 'tenant', '2', true))->toThrow(AccessControlException::class);
    $flags->set($config, 'Our tenant', 'new-dashboard', 'tenant', '1', true);
    expect(Feature::for(AdminFixtures::user(tenant: 1))->active('new-dashboard'))->toBeTrue();
});

it('shows system information and toggles maintenance mode with a reason, audited', function () {
    $super = AdminFixtures::signIn(AdminFixtures::admin('super-admin'));
    $this->get('/admin/system')->assertOk()->assertSee('Filament')->assertSee('No backup has been recorded yet.');

    try {
        Livewire::test(SystemStatus::class)
            ->callAction('maintenanceOn', ['reason' => 'Database upgrade'])
            ->assertHasNoActionErrors();
        expect(app()->isDownForMaintenance())->toBeTrue()
            ->and(AccessAuditLog::query()->where('event', 'system.maintenance_on')->value('reason'))->toBe('Database upgrade');

        app(SystemInfo::class)->disableMaintenance($super, 'Upgrade finished');
        expect(app()->isDownForMaintenance())->toBeFalse();
    } finally {
        Artisan::call('up');
    }
});

it('does not let config-admins toggle maintenance', function () {
    $config = AdminFixtures::signIn(AdminFixtures::admin('config-admin'));
    Livewire::test(SystemStatus::class)->assertActionHidden('maintenanceOn');
    expect(fn () => app(SystemInfo::class)->enableMaintenance($config, 'Not allowed'))->toThrow(AuthorizationException::class);
});

it('records backup runs and the scheduler heartbeat', function () {
    config(['admin-panel.backups.status_path' => storage_path('framework/testing/backup-status.json')]);
    $this->artisan('admin-panel:backup-status', ['--record' => true, '--ok' => true, '--file' => 'db-2026-11-22.dump.age', '--size' => '48M'])->assertSuccessful();
    $this->artisan('admin-panel:backup-status')->assertSuccessful();
    expect(app(SystemInfo::class)->backupStatus())->toMatchArray(['ok' => true, 'stale' => false, 'file' => 'db-2026-11-22.dump.age']);

    $this->travel(9)->days();
    expect(app(SystemInfo::class)->backupStatus()['stale'])->toBeTrue();
    $this->artisan('admin-panel:backup-status')->assertFailed();

    $this->artisan('admin-panel:heartbeat')->assertSuccessful();
    expect(app(SystemInfo::class)->queueAndSchedule()['heartbeat_ok'])->toBeTrue();
    @unlink(storage_path('framework/testing/backup-status.json'));
});

it('renders the dashboard widgets', function () {
    AdminFixtures::signIn(AdminFixtures::admin('super-admin'));
    $this->get('/admin')->assertOk()->assertSee('Security dashboard');
    Livewire::test(SecurityOverview::class)->assertSee('Failed logins (24h)')->assertSee('Active impersonations');
    Livewire::test(RecentAdminActions::class)->assertOk();
});

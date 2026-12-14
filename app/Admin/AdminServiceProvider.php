<?php

declare(strict_types=1);

namespace App\Admin;

use App\Admin\AccessControl\AclAdmin;
use App\Admin\AccessControl\GroupAdmin;
use App\Admin\AccessControl\PolicyAdmin;
use App\Admin\AccessControl\Simulator;
use App\Admin\Accounts\AccountManager;
use App\Admin\Accounts\Impersonation;
use App\Admin\Accounts\Invitations;
use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Admin\Authorization\AdminPolicies;
use App\Admin\Branding\Branding;
use App\Admin\Console\BackupStatusCommand;
use App\Admin\Console\HeartbeatCommand;
use App\Admin\Features\FeatureFlags;
use App\Admin\Http\Controllers\InvitationController;
use App\Admin\Http\Controllers\StopImpersonationController;
use App\Admin\Http\Middleware\EnsureAccountIsUsable;
use App\Admin\Http\Middleware\HandleImpersonation;
use App\Admin\Listeners\LoginSecurity;
use App\Admin\Monitoring\SystemInfo;
use App\Admin\Settings\SettingsRepository;
use App\Admin\Templates\TemplateAdmin;
use App\Admin\Templates\TemplateRenderer;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Validated;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * Register in bootstrap/providers.php AFTER App\Authorization\AbacServiceProvider:
 *   App\Admin\AdminServiceProvider::class,
 *   App\Admin\AdminPanelProvider::class,
 */
final class AdminServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $guard = (string) config('admin-panel.guard', 'admin');
        if (config("auth.guards.{$guard}") === null) {
            config(["auth.guards.{$guard}" => ['driver' => 'session', 'provider' => 'users']]);
        }
        self::registerPolicies();

        $this->app->singleton(TemplateRenderer::class);
        foreach ([
            AdminGate::class, AdminAudit::class, SettingsRepository::class, Branding::class, FeatureFlags::class,
            AccountManager::class, Impersonation::class, Invitations::class,
            PolicyAdmin::class, AclAdmin::class, GroupAdmin::class, Simulator::class,
            TemplateAdmin::class, SystemInfo::class, LoginSecurity::class,
        ] as $service) {
            $this->app->scoped($service);
        }
    }

    /** Append the role-matrix policies to abac.policies (idempotent). Tests call this after resetting abac.policies. */
    public static function registerPolicies(): void
    {
        /** @var list<array<string, mixed>> $existing */
        $existing = array_values(array_filter(
            (array) config('abac.policies', []),
            fn (mixed $p): bool => ! (is_array($p) && is_string($p['key'] ?? null) && str_starts_with($p['key'], 'admin-')),
        ));
        config(['abac.policies' => [...$existing, ...AdminPolicies::build((array) config('admin-panel', []))]]);
    }

    public function boot(): void
    {
        $this->registerRoutes();
        // Class-string callables: LoginSecurity (and the encrypter behind SettingsRepository)
        // is only built when an event fires, so the app boots without an APP_KEY.
        Event::listen(Failed::class, [LoginSecurity::class, 'failed']);
        Event::listen(Validated::class, [LoginSecurity::class, 'validated']);
        Event::listen(Login::class, [LoginSecurity::class, 'login']);

        if ((bool) config('admin-panel.register_web_middleware', true)) {
            /** @var Router $router */
            $router = $this->app->make('router');
            $router->pushMiddlewareToGroup('web', HandleImpersonation::class);
            $router->pushMiddlewareToGroup('web', EnsureAccountIsUsable::class);
        }

        $this->app->make(FeatureFlags::class)->register();
        $this->applySettings();

        if ($this->app->runningInConsole()) {
            $this->commands([HeartbeatCommand::class, BackupStatusCommand::class]);
            $this->app->booted(function (): void {
                $this->app->make(Schedule::class)->command('admin-panel:heartbeat')->everyMinute()->withoutOverlapping();
            });
        }
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }
        Route::middleware('web')->group(function (): void {
            Route::get('invitation/{invitation}', [InvitationController::class, 'show'])
                ->whereNumber('invitation')->middleware(['signed', 'throttle:30,1'])->name('admin-panel.invitation.show');
            Route::post('invitation/{invitation}', [InvitationController::class, 'store'])
                ->whereNumber('invitation')->middleware(['signed', 'throttle:6,1'])->name('admin-panel.invitation.store');
            Route::post('admin-panel/impersonation/stop', StopImpersonationController::class)
                ->name('admin-panel.impersonation.stop');
        });
    }

    /**
     * Security, mail and branding settings that change framework behaviour.
     * Read lazily or guarded, so a fresh install without the tables still boots.
     */
    private function applySettings(): void
    {
        Password::defaults(function (): Password {
            $settings = $this->app->make(SettingsRepository::class);
            $rule = Password::min(max(8, (int) $settings->get('security', 'password_min_length')))->max(255);
            if ((bool) $settings->get('security', 'password_mixed_case')) {
                $rule->mixedCase();
            }
            if ((bool) $settings->get('security', 'password_uncompromised')) {
                $rule->uncompromised();
            }

            return $rule;
        });

        try {
            $settings = $this->app->make(SettingsRepository::class);
            config(['session.lifetime' => (int) $settings->get('security', 'session_lifetime')]);
            $from = $settings->get('mail', 'from_address');
            if (is_string($from) && $from !== '') {
                config(['mail.from.address' => $from]);
            }
            $fromName = $settings->get('mail', 'from_name');
            if (is_string($fromName) && $fromName !== '') {
                config(['mail.from.name' => $fromName]);
            }
            $password = $settings->get('mail', 'smtp_password');
            if (is_string($password) && $password !== '') {
                config(['mail.mailers.smtp.password' => $password]);
            }
            $name = $settings->get('branding', 'app_name');
            if (is_string($name) && $name !== '') {
                config(['app.name' => $name]);
            }
        } catch (Throwable) {
            // not migrated yet
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Admin;

use App\Admin\Branding\Branding as BrandingService;
use App\Admin\Filament\AdminLogin;
use App\Admin\Filament\Pages\Branding;
use App\Admin\Filament\Pages\Dashboard;
use App\Admin\Filament\Pages\EmailTemplates;
use App\Admin\Filament\Pages\PolicySimulator;
use App\Admin\Filament\Pages\Settings;
use App\Admin\Filament\Pages\SystemStatus;
use App\Admin\Filament\Resources\Acl\AccessControlEntryResource;
use App\Admin\Filament\Resources\Features\FeatureFlagResource;
use App\Admin\Filament\Resources\Groups\AccessGroupResource;
use App\Admin\Filament\Resources\Logs\AuditLogResource;
use App\Admin\Filament\Resources\Logs\DecisionLogResource;
use App\Admin\Filament\Resources\Policies\AccessPolicyResource;
use App\Admin\Filament\Resources\Users\UserResource;
use App\Admin\Http\Middleware\AdminSessionTimeout;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Throwable;

/**
 * The Filament panel at /admin. Access: FilamentUser::canAccessPanel() =
 * ABAC admin.access (and not suspended/locked); MFA is required; the panel
 * signs in on its own guard; every resource and page asks AdminGate.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $mfa = [];
        if ((bool) config('admin-panel.mfa.app', true)) {
            $mfa[] = AppAuthentication::make()->recoverable();
        }
        if ((bool) config('admin-panel.mfa.email', true)) {
            $mfa[] = EmailAuthentication::make();
        }

        return $panel
            ->id('admin')
            ->path((string) config('admin-panel.path', 'admin'))
            ->authGuard((string) config('admin-panel.guard', 'admin'))
            ->login(AdminLogin::class)
            ->profile(isSimple: false)
            ->multiFactorAuthentication($mfa, isRequired: (bool) config('admin-panel.mfa.required', true))
            ->brandName(fn (): string => self::branding(fn (BrandingService $b): string => $b->name(), (string) config('app.name')))
            ->brandLogo(fn (): ?string => self::branding(fn (BrandingService $b): ?string => $b->logoUrl(), null))
            ->favicon(fn (): ?string => self::branding(fn (BrandingService $b): ?string => $b->faviconUrl(), null))
            ->colors(fn (): array => ['primary' => Color::hex(self::branding(fn (BrandingService $b): string => $b->primaryColor(), '#4f46e5'))])
            ->resources([
                UserResource::class,
                AccessPolicyResource::class,
                AccessGroupResource::class,
                AccessControlEntryResource::class,
                FeatureFlagResource::class,
                AuditLogResource::class,
                DecisionLogResource::class,
            ])
            ->pages([
                Dashboard::class,
                PolicySimulator::class,
                Settings::class,
                Branding::class,
                EmailTemplates::class,
                SystemStatus::class,
            ])
            ->navigationGroups(['Accounts', 'Access control', 'Configuration', 'Monitoring'])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                AdminSessionTimeout::class,
            ], isPersistent: true);
    }

    /**
     * Branding reads the database; fall back while it is not migrated.
     *
     * @template T
     *
     * @param  \Closure(BrandingService): T  $read
     * @param  T  $fallback
     * @return T
     */
    private static function branding(\Closure $read, mixed $fallback): mixed
    {
        try {
            return $read(app(BrandingService::class));
        } catch (Throwable) {
            return $fallback;
        }
    }
}

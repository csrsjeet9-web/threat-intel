<?php

declare(strict_types=1);

namespace App\Admin\Concerns;

use App\Admin\Authorization\AdminGate;
use App\Admin\Models\UserSession;
use Carbon\CarbonInterface;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use SensitiveParameter;

/**
 * Add to the User model next to ActsAsAccessSubject:
 *
 *   class User extends Authenticatable implements AccessSubject, AdminManageable, FilamentUser,
 *       HasAppAuthentication, HasAppAuthenticationRecovery, HasEmailAuthentication
 *   {
 *       use ActsAsAccessSubject, AdminManagedUser, HasFactory, Notifiable;
 *
 * Columns come from migration 2026_11_23_000001. Never add them to #[Fillable].
 *
 * @property CarbonInterface|null $suspended_at
 * @property string|null $suspension_reason
 * @property CarbonInterface|null $locked_until
 * @property int $failed_login_count
 * @property CarbonInterface|null $last_login_at
 * @property CarbonInterface|null $password_reset_required_at
 * @property string|null $app_authentication_secret
 * @property list<string>|null $app_authentication_recovery_codes
 * @property bool $has_email_authentication
 */
trait AdminManagedUser
{
    public function initializeAdminManagedUser(): void
    {
        $this->mergeCasts([
            'suspended_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password_reset_required_at' => 'datetime',
            'failed_login_count' => 'integer',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'has_email_authentication' => 'boolean',
        ]);
        $this->makeHidden(['app_authentication_secret', 'app_authentication_recovery_codes']);
    }

    public static function bootAdminManagedUser(): void
    {
        // A new password satisfies a forced reset.
        static::saving(function (self $user): void {
            if ($user->exists && $user->isDirty('password')) {
                $user->password_reset_required_at = null;
            }
        });
    }

    /** Filament: open the panel only with the ABAC ability, never while suspended or locked. */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isSuspended() || $this->isLocked()) {
            return false;
        }

        return app(AdminGate::class)->allows($this, 'admin.access');
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function mustResetPassword(): bool
    {
        return $this->password_reset_required_at !== null;
    }

    public function adminHasMultiFactor(): bool
    {
        return filled($this->app_authentication_secret) || (bool) $this->has_email_authentication;
    }

    /**
     * Rows of the database session driver's table for this user.
     *
     * @return HasMany<UserSession, $this>
     */
    public function adminSessions(): HasMany
    {
        return $this->hasMany(UserSession::class, 'user_id');
    }

    // Filament app (TOTP) authentication

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return (string) $this->getAttribute('email');
    }

    /**
     * @return array<string>|null
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  array<string>|null  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes === null ? null : array_values($codes);
        $this->save();
    }

    // Filament email-code authentication

    public function hasEmailAuthentication(): bool
    {
        return (bool) $this->has_email_authentication;
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->has_email_authentication = $condition;
        $this->save();
    }
}

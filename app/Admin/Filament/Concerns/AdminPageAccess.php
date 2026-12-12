<?php

declare(strict_types=1);

namespace App\Admin\Filament\Concerns;

use App\Admin\Authorization\AdminGate;

/**
 * For custom Filament pages: set protected static string $adminPermission.
 */
trait AdminPageAccess
{
    public static function canAccess(): bool
    {
        return app(AdminGate::class)->can(static::$adminPermission);
    }
}

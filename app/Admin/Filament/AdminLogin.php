<?php

declare(strict_types=1);

namespace App\Admin\Filament;

use Filament\Auth\Pages\Login;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Component;

/**
 * The panel login without "remember me": every admin session starts with a
 * password + MFA challenge, so "has a second factor and is signed in on the
 * panel guard" really means "passed MFA" (see AdminGate::withMfaContext).
 */
class AdminLogin extends Login
{
    protected function getRememberFormComponent(): Component
    {
        return Hidden::make('remember')->default(false)->dehydrateStateUsing(fn (): bool => false);
    }
}

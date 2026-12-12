<?php

declare(strict_types=1);

namespace App\Admin\Http\Controllers;

use App\Admin\Accounts\Impersonation;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** POST /admin-panel/impersonation/stop (web middleware, CSRF-protected). */
final class StopImpersonationController
{
    public function __invoke(Request $request, Impersonation $impersonation): RedirectResponse
    {
        $impersonation->stop($request->session(), 'stopped');
        $panel = Filament::getPanel('admin', isStrict: false);

        return redirect()->to($panel?->getUrl() ?? '/');
    }
}

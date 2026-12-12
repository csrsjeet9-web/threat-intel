<?php

declare(strict_types=1);

namespace App\Admin\Http\Controllers;

use App\Admin\Accounts\Invitations;
use App\Admin\Branding\Branding;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * GET/POST /invitation/{invitation}?token=..&expires=..&signature=..
 * Both routes sit behind the "signed" middleware; the token is checked again.
 */
final class InvitationController
{
    public function __construct(private readonly Invitations $invitations) {}

    public function show(Request $request, int $invitation): View
    {
        $found = $this->invitations->findUsable($invitation, (string) $request->query('token'));
        abort_if($found === null, 404);

        return view('admin-panel.invitation', [
            'invitation' => $found,
            'branding' => app(Branding::class)->toArray(),
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, int $invitation): RedirectResponse
    {
        $token = (string) $request->query('token');
        $found = $this->invitations->findUsable($invitation, $token);
        abort_if($found === null, 404);

        $user = $this->invitations->accept($found, $token, (string) $request->input('password'), (string) $request->input('password_confirmation'));
        if ($user instanceof Authenticatable) {
            Auth::guard((string) config('admin-panel.app_guard', 'web'))->login($user);
            $request->session()->regenerate();
        }

        return redirect()->to('/');
    }
}

<?php

declare(strict_types=1);

namespace App\Admin\Accounts;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Admin\Branding\Branding;
use App\Admin\Models\AdminInvitation;
use App\Admin\Templates\TemplatedMail;
use App\Authorization\AccessControl;
use App\Authorization\AuditTrail;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessGroup;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Invite-only onboarding: a temporary signed URL (expires after
 * admin-panel.invitations.expires_hours) carrying a random single-use token
 * whose SHA-256 is stored. Accepting creates the account in the invitation's
 * tenant with the invited roles.
 */
final class Invitations
{
    public function __construct(
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
        private readonly AccessControl $access,
        private readonly AuditTrail $trail,
        private readonly Config $config,
    ) {}

    /**
     * @param  list<string>  $roles
     * @return array{invitation: AdminInvitation, url: string}
     */
    public function invite(AccessSubject $admin, string $reason, string $email, string $name, array $roles = [], int|string|null $tenantId = null): array
    {
        $this->gate->authorize($admin, 'users.invite');
        $email = Str::lower(trim($email));
        $userModel = $this->userModel();
        validator(['email' => $email, 'name' => $name, 'roles' => $roles], [
            'email' => ['required', 'email:rfc', 'max:255', 'unique:'.(new $userModel)->getTable().',email'],
            'name' => ['required', 'string', 'max:255'],
            'roles' => ['array'],
            'roles.*' => ['string', 'max:64'],
        ])->validate();

        $adminTenant = $this->gate->tenantOf($admin);
        if ($tenantId !== null && (string) $tenantId !== (string) $adminTenant && ! $this->gate->crossTenant($admin)) {
            throw AccessControlException::because('You can only invite into your own tenant.');
        }
        $tenant = $tenantId ?? $adminTenant;
        $this->assertRolesAssignable($admin, $roles, $tenant);

        $token = Str::random(48);
        $expires = now()->addHours((int) $this->config->get('admin-panel.invitations.expires_hours', 72));

        /** @var AdminInvitation $invitation */
        $invitation = $this->audit->write($admin, $reason, 'user.invited', 'admin_invitations', null, null,
            fn (?AdminInvitation $i): array => ['id' => $i?->id, 'email' => $email, 'tenant_id' => $tenant, 'roles' => $roles, 'expires_at' => (string) $expires],
            function () use ($admin, $email, $name, $roles, $tenant, $token, $expires): AdminInvitation {
                $invitation = new AdminInvitation;
                $invitation->forceFill([
                    'email' => $email, 'name' => $name, 'tenant_id' => $tenant, 'roles' => $roles,
                    'token_hash' => hash('sha256', $token), 'invited_by' => $admin->accessSubjectId(), 'expires_at' => $expires,
                ])->save();

                return $invitation;
            });

        $url = URL::temporarySignedRoute('admin-panel.invitation.show', $expires, ['invitation' => $invitation->id, 'token' => $token]);
        Mail::to($email)->send(TemplatedMail::fromKey('user.invitation', [
            'name' => $name,
            'app_name' => app(Branding::class)->name(),
            'inviter' => $admin instanceof Model ? (string) $admin->getAttribute('name') : 'An administrator',
            'action_url' => $url,
            'expires_at' => $expires->diffForHumans(now(), CarbonInterface::DIFF_ABSOLUTE),
        ]));

        return ['invitation' => $invitation, 'url' => $url];
    }

    public function revoke(AccessSubject $admin, string $reason, AdminInvitation $invitation): void
    {
        $this->gate->authorize($admin, 'users.invite');
        $this->audit->write($admin, $reason, 'user.invitation_revoked', 'admin_invitations', $invitation->id, ['email' => $invitation->email], null,
            fn () => $invitation->forceFill(['revoked_at' => now()])->save());
    }

    public function findUsable(int|string $id, string $token): ?AdminInvitation
    {
        $invitation = AdminInvitation::query()->find($id);
        if ($invitation === null || ! hash_equals($invitation->token_hash, hash('sha256', $token)) || ! $invitation->isUsable()) {
            return null;
        }

        return $invitation;
    }

    /**
     * @throws ValidationException
     */
    public function accept(AdminInvitation $invitation, string $token, string $password, string $passwordConfirmation): Model
    {
        validator(['password' => $password, 'password_confirmation' => $passwordConfirmation], [
            'password' => ['required', 'confirmed', Password::defaults()],
        ])->validate();
        $userModel = $this->userModel();

        return $this->trail->as(null, "Invitation #{$invitation->id} accepted", fn (): Model => DB::transaction(function () use ($invitation, $token, $password, $userModel): Model {
            /** @var AdminInvitation $fresh */
            $fresh = AdminInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            if (! $fresh->isUsable() || ! hash_equals($fresh->token_hash, hash('sha256', $token))) {
                throw ValidationException::withMessages(['password' => 'This invitation is no longer valid.']);
            }
            if ($userModel::query()->where('email', $fresh->email)->exists()) {
                throw ValidationException::withMessages(['password' => 'An account with this email already exists.']);
            }
            /** @var Model&AccessSubject $user */
            $user = new $userModel;
            $tenantKey = (string) $this->config->get('abac.tenancy.subject_attribute', 'tenant_id');
            $user->forceFill([
                'name' => $fresh->name,
                'email' => $fresh->email,
                'password' => $password,
                $tenantKey => $fresh->tenant_id,
                'email_verified_at' => now(),
            ])->save();
            foreach ($fresh->roles ?? [] as $slug) {
                $group = AccessGroup::query()->where('kind', 'role')->where('slug', $slug)
                    ->when($fresh->tenant_id === null, fn ($q) => $q->whereNull('tenant_id'), fn ($q) => $q->where('tenant_id', $fresh->tenant_id))
                    ->first();
                if ($group !== null) {
                    $this->access->addMember($group, $user, null, "Invitation #{$fresh->id}");
                }
            }
            $fresh->forceFill(['accepted_at' => now(), 'user_id' => $user->getKey()])->save();
            $this->trail->record('user.invitation_accepted', 'admin_invitations', (string) $fresh->id, null, ['user_id' => $user->getKey()]);

            return $user;
        }));
    }

    /**
     * @param  list<string>  $roles
     */
    private function assertRolesAssignable(AccessSubject $admin, array $roles, mixed $tenant): void
    {
        if ($roles === []) {
            return;
        }
        $this->gate->authorize($admin, 'users.attributes');
        $privileged = (array) $this->config->get('admin-panel.privileged_roles', []);
        $isSuper = in_array('super-admin', (array) ($admin->accessSubjectAttributes()['roles'] ?? []), true);
        foreach ($roles as $role) {
            if (in_array($role, $privileged, true) && ! $isSuper) {
                throw AccessControlException::because("Only a super-admin can invite with the '{$role}' role.");
            }
            $exists = AccessGroup::query()->where('kind', 'role')->where('slug', $role)
                ->when($tenant === null, fn ($q) => $q->whereNull('tenant_id'), fn ($q) => $q->where('tenant_id', $tenant))
                ->exists();
            if (! $exists) {
                throw ValidationException::withMessages(['roles' => "No role '{$role}' in this tenant."]);
            }
        }
    }

    /**
     * @return class-string<Model>
     */
    private function userModel(): string
    {
        /** @var class-string<Model> $model */
        $model = $this->config->get('admin-panel.user_model', 'App\\Models\\User');

        return $model;
    }
}

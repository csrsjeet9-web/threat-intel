<?php

declare(strict_types=1);

namespace App\Admin\Authorization;

/**
 * Turns the role matrix in config/admin-panel.php into ABAC policies (config
 * source, so they cannot be edited or disabled from the panel):
 *
 *   admin-role-<role>        allow the role's permissions on "admin-panel"
 *   admin-guard-<roles>      deny each permission to anyone holding none of the roles
 *                            that list it, so no other allow (e.g. a '*' wildcard
 *                            policy) can widen the matrix; deny always wins
 *   admin-requires-mfa       deny everything but admin.access below the MFA level
 *   admin-protect-admins     only a super-admin acts on accounts holding an admin role
 *   admin-no-self-service    no suspending, re-roling, impersonating or MFA-resetting yourself
 *   admin-never-impersonate-admins
 *
 * AdminServiceProvider appends these to abac.policies at boot.
 */
final class AdminPolicies
{
    /** Account actions that change or take over the target account. */
    public const array ACCOUNT_WRITE_ACTIONS = [
        'users.update', 'users.attributes', 'users.suspend', 'users.unlock', 'users.password-reset',
        'users.mfa-reset', 'users.sessions', 'users.impersonate', 'users.tokens',
    ];

    public const array SELF_SERVICE_DENIED = ['users.attributes', 'users.suspend', 'users.impersonate', 'users.mfa-reset'];

    /**
     * @param  array<string, mixed>  $config  config('admin-panel')
     * @return list<array<string, mixed>>
     */
    public static function build(array $config): array
    {
        /** @var array<string, list<string>> $roles */
        $roles = (array) ($config['roles'] ?? []);
        /** @var list<string> $catalog */
        $catalog = array_keys((array) ($config['permissions'] ?? []));
        $type = AdminArea::TYPE;
        $policies = [];

        foreach ($roles as $role => $permissions) {
            $policies[] = [
                'key' => "admin-role-{$role}",
                'description' => "Admin panel: what the {$role} role may do.",
                'effect' => 'allow',
                'actions' => in_array('*', $permissions, true) ? ['*'] : $permissions,
                'resource_type' => $type,
                'condition' => self::hasRole($role),
                'priority' => 500,
            ];
        }

        // Group permissions by the exact set of roles allowed to use them.
        $byRoleSet = [];
        foreach ($catalog as $permission) {
            $allowed = [];
            foreach ($roles as $role => $permissions) {
                if (in_array('*', $permissions, true) || in_array($permission, $permissions, true)) {
                    $allowed[] = $role;
                }
            }
            sort($allowed);
            $byRoleSet[implode('.', $allowed)][] = $permission;
        }
        foreach ($byRoleSet as $set => $permissions) {
            $allowed = $set === '' ? [] : explode('.', $set);
            $policies[] = [
                'key' => substr('admin-guard-'.($set === '' ? 'nobody' : $set), 0, 128),
                'description' => 'Admin panel: deny these permissions to anyone without one of: '.($set === '' ? '(no role)' : implode(', ', $allowed)).'.',
                'effect' => 'deny',
                'actions' => $permissions,
                'resource_type' => $type,
                'condition' => $allowed === [] ? true : ['not' => self::hasAnyRole($allowed)],
                'priority' => 900,
            ];
        }

        $mfa = (array) ($config['mfa'] ?? []);
        if ((bool) ($mfa['required'] ?? true)) {
            $policies[] = [
                'key' => 'admin-requires-mfa',
                'description' => 'Admin panel: every action except opening the panel needs a second factor.',
                'effect' => 'deny',
                'actions' => array_values(array_diff($catalog, ['admin.access'])),
                'resource_type' => $type,
                'condition' => ['lt' => [['attr' => 'env.mfa_level'], (int) ($mfa['level'] ?? 2)]],
                'priority' => 950,
            ];
        }

        $policies[] = [
            'key' => 'admin-protect-admins',
            'description' => 'Admin panel: only a super-admin changes accounts that hold an admin role.',
            'effect' => 'deny',
            'actions' => self::ACCOUNT_WRITE_ACTIONS,
            'resource_type' => $type,
            'condition' => ['all' => [
                ['in' => [['attr' => 'resource.classification'], ['super-admin', 'admin']]],
                ['not' => self::hasRole('super-admin')],
            ]],
            'priority' => 900,
        ];
        $policies[] = [
            'key' => 'admin-no-self-service',
            'description' => 'Admin panel: nobody suspends, re-roles, impersonates or resets the MFA of their own account.',
            'effect' => 'deny',
            'actions' => self::SELF_SERVICE_DENIED,
            'resource_type' => $type,
            'condition' => ['eq' => [['attr' => 'resource.owner_id'], ['attr' => 'subject.id']]],
            'priority' => 900,
        ];
        $policies[] = [
            'key' => 'admin-never-impersonate-admins',
            'description' => 'Admin panel: accounts holding an admin role (super-admins included) are never impersonated.',
            'effect' => 'deny',
            'actions' => ['users.impersonate'],
            'resource_type' => $type,
            'condition' => ['in' => [['attr' => 'resource.classification'], ['super-admin', 'admin']]],
            'priority' => 900,
        ];

        return $policies;
    }

    /**
     * @return array<string, mixed>
     */
    private static function hasRole(string $role): array
    {
        return ['contains' => [['attr' => 'subject.roles'], $role]];
    }

    /**
     * @param  list<string>  $roles
     * @return array<string, mixed>
     */
    private static function hasAnyRole(array $roles): array
    {
        return ['any' => array_map(self::hasRole(...), $roles)];
    }
}

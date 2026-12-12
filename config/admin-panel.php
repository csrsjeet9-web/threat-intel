<?php

use App\Models\User;

/*
|--------------------------------------------------------------------------
| Admin panel (claude-kit module admin-panel)
|--------------------------------------------------------------------------
| A Filament panel at /admin on top of the abac-acl module. Every admin action
| is an ABAC decision on the pseudo-resource type "admin-panel" (App\Admin\Authorization\AdminArea);
| the role matrix below is turned into ABAC policies at boot (see AdminPolicies).
| Read docs/ADMIN-PANEL.md before changing anything here.
*/

return [

    'path' => env('ADMIN_PANEL_PATH', 'admin'),

    // The panel logs in on its own session guard (same users table), so a password-only
    // login to the main app never counts as an admin login and the MFA challenge always runs.
    'guard' => 'admin',

    // The user-facing guard: impersonation logs into this one.
    'app_guard' => 'web',

    'user_model' => env('ADMIN_PANEL_USER_MODEL', User::class),

    // Filament app (TOTP) and email-code MFA. Required for every panel user.
    'mfa' => [
        'required' => env('ADMIN_PANEL_MFA_REQUIRED', true),
        'app' => true,
        'email' => true,
        // The ABAC env.mfa_level an MFA-verified admin request carries (2 = second factor).
        'level' => 2,
    ],

    /*
    | Role matrix. Roles are ABAC roles (access_groups, kind "role") in the admin's tenant.
    | Every permission must be listed in 'permissions'. super-admin gets '*'.
    | AdminPolicies turns this into: one allow policy per role, plus deny guards so that
    | no other policy (e.g. a "tenant-admin-full-access" widened to resource_type '*') can widen it.
    */
    'roles' => [
        'super-admin' => ['*'],
        'security-admin' => [
            'admin.access', 'dashboard.view',
            'users.view', 'users.attributes', 'users.suspend', 'users.unlock', 'users.password-reset',
            'users.mfa-reset', 'users.sessions', 'users.tokens',
            'policies.view', 'policies.manage', 'policies.simulate',
            'groups.view', 'groups.manage', 'acl.view', 'acl.manage',
            'settings.view', 'settings.security.manage',
            'audit.view', 'audit.export', 'decisions.view', 'system.view',
        ],
        'support' => [
            'admin.access', 'dashboard.view',
            'users.view', 'users.invite', 'users.update', 'users.unlock', 'users.password-reset',
            'users.sessions', 'users.impersonate',
            'groups.view',
        ],
        'config-admin' => [
            'admin.access', 'dashboard.view',
            'settings.view', 'settings.general.manage', 'settings.mail.manage', 'settings.integrations.manage',
            'features.manage', 'branding.manage', 'templates.view', 'templates.manage', 'system.view',
        ],
    ],

    // Admin roles that only a super-admin may assign or remove (no self-escalation).
    'privileged_roles' => ['super-admin', 'security-admin', 'support', 'config-admin'],

    // The permission catalog. AdminGate refuses names that are not listed here.
    'permissions' => [
        'admin.access' => 'Open the admin panel',
        'admin.cross-tenant' => 'Act on accounts and policies of every tenant',
        'dashboard.view' => 'See the security dashboard',
        'users.view' => 'List and view accounts',
        'users.invite' => 'Invite new users',
        'users.update' => 'Edit name and email',
        'users.attributes' => 'Edit ABAC attributes: roles, department, clearance, tenant',
        'users.suspend' => 'Suspend and reactivate accounts',
        'users.unlock' => 'Unlock accounts locked by failed logins',
        'users.password-reset' => 'Force a password reset',
        'users.mfa-reset' => 'Reset a user\'s MFA',
        'users.sessions' => 'View and revoke sessions',
        'users.impersonate' => 'Log in as a user (time-limited, audited)',
        'users.tokens' => 'List and revoke API tokens',
        'policies.view' => 'View ABAC policies',
        'policies.manage' => 'Create, edit, enable, disable and delete tenant policies',
        'policies.manage-global' => 'Manage policies for resource type * or admin-panel, or for all tenants',
        'policies.simulate' => 'Use the policy simulator',
        'groups.view' => 'View roles and groups',
        'groups.manage' => 'Manage roles, groups and membership',
        'acl.view' => 'Browse ACL entries',
        'acl.manage' => 'Grant and revoke ACL entries',
        'settings.view' => 'See settings',
        'settings.general.manage' => 'Change general settings',
        'settings.security.manage' => 'Change security settings',
        'settings.mail.manage' => 'Change mail settings',
        'settings.integrations.manage' => 'Change integration settings',
        'features.manage' => 'Toggle feature flags',
        'branding.manage' => 'Change branding',
        'templates.view' => 'See email templates',
        'templates.manage' => 'Edit and test email templates',
        'audit.view' => 'Read the audit log',
        'audit.export' => 'Export audit and decision logs',
        'decisions.view' => 'Read the access-decision log',
        'system.view' => 'See system information',
        'system.maintenance' => 'Toggle maintenance mode',
    ],

    'impersonation' => [
        'max_minutes' => 30,                 // hard ceiling; the security setting can only lower it
        'redirect_to' => '/',
        'inject_banner' => true,             // add the banner to HTML responses if the layout lacks it
    ],

    // ACL grants from the panel go through AccessControl::grant() with the admin as the
    // delegating actor, so the module's delegation rules apply: the admin needs "share" on
    // the record and can only grant permissions they hold. false = trusted back office
    // (actor null; still audited with the admin as actor and the reason).
    'acl' => [
        'delegate_as_actor' => true,
    ],

    'invitations' => [
        'expires_hours' => 72,
    ],

    // Route the "password reset required" middleware sends users to (name or path), and routes it lets through.
    'password_reset' => [
        'redirect_to' => 'password.request',
        'allowed_routes' => ['password.*', 'user-password.*', 'logout', 'admin-panel.*', 'livewire.*'],
    ],

    // Add EnsureAccountIsUsable + HandleImpersonation to the "web" middleware group automatically.
    'register_web_middleware' => true,

    /*
    | Typed settings, stored in app_settings (encrypted when secret), cached, audited.
    | type: string | text | int | bool | email | url | color | select | secret
    | Secrets are write-only: the panel never sends them back to the browser.
    */
    'settings' => [
        'cache_key' => 'admin-panel:settings',
        'groups' => [
            'general' => [
                'label' => 'General',
                'permission' => 'settings.general.manage',
                'fields' => [
                    'support_email' => ['type' => 'email', 'default' => null, 'label' => 'Support email'],
                    'terms_url' => ['type' => 'url', 'default' => null, 'label' => 'Terms of service URL'],
                    'registration_open' => ['type' => 'bool', 'default' => true, 'label' => 'Allow self-registration'],
                    'default_locale' => ['type' => 'select', 'default' => 'en', 'options' => ['en' => 'English', 'nl' => 'Nederlands', 'de' => 'Deutsch', 'fr' => 'Français'], 'label' => 'Default locale'],
                ],
            ],
            'security' => [
                'label' => 'Security',
                'permission' => 'settings.security.manage',
                'fields' => [
                    'password_min_length' => ['type' => 'int', 'default' => 12, 'min' => 8, 'max' => 128, 'label' => 'Minimum password length'],
                    'password_mixed_case' => ['type' => 'bool', 'default' => false, 'label' => 'Require mixed case'],
                    'password_uncompromised' => ['type' => 'bool', 'default' => true, 'label' => 'Reject breached passwords (HIBP k-anonymity)'],
                    'session_lifetime' => ['type' => 'int', 'default' => 120, 'min' => 5, 'max' => 1440, 'label' => 'Session lifetime (minutes)'],
                    'lockout_threshold' => ['type' => 'int', 'default' => 10, 'min' => 3, 'max' => 100, 'label' => 'Failed logins before lockout'],
                    'lockout_minutes' => ['type' => 'int', 'default' => 15, 'min' => 1, 'max' => 1440, 'label' => 'Lockout duration (minutes)'],
                    'impersonation_minutes' => ['type' => 'int', 'default' => 15, 'min' => 1, 'max' => 30, 'label' => 'Impersonation time limit (minutes)'],
                    'admin_idle_minutes' => ['type' => 'int', 'default' => 30, 'min' => 5, 'max' => 480, 'label' => 'Admin idle timeout (minutes)'],
                ],
            ],
            'mail' => [
                'label' => 'Mail',
                'permission' => 'settings.mail.manage',
                'fields' => [
                    'from_address' => ['type' => 'email', 'default' => null, 'label' => 'From address'],
                    'from_name' => ['type' => 'string', 'default' => null, 'max' => 100, 'label' => 'From name'],
                    'smtp_password' => ['type' => 'secret', 'default' => null, 'label' => 'SMTP password'],
                ],
            ],
            'integrations' => [
                'label' => 'Integrations',
                'permission' => 'settings.integrations.manage',
                'fields' => [
                    'analytics_site_id' => ['type' => 'string', 'default' => null, 'max' => 64, 'label' => 'Analytics site id'],
                    'slack_webhook_url' => ['type' => 'secret', 'default' => null, 'label' => 'Slack webhook URL'],
                    'payment_api_key' => ['type' => 'secret', 'default' => null, 'label' => 'Payment provider API key'],
                ],
            ],
            // Edited on the Branding page, not the Settings page.
            'branding' => [
                'label' => 'Branding',
                'permission' => 'branding.manage',
                'hidden' => true,
                'fields' => [
                    'app_name' => ['type' => 'string', 'default' => null, 'max' => 60, 'label' => 'Application name'],
                    'primary_color' => ['type' => 'color', 'default' => '#4f46e5', 'label' => 'Primary colour'],
                    'logo_path' => ['type' => 'string', 'default' => null, 'max' => 255, 'label' => 'Logo'],
                    'favicon_path' => ['type' => 'string', 'default' => null, 'max' => 255, 'label' => 'Favicon'],
                ],
            ],
        ],
    ],

    'branding' => [
        'disk' => 'public',
        'directory' => 'branding',
        // No SVG: an SVG is a document that can carry script.
        'logo_mimes' => ['image/png', 'image/jpeg', 'image/webp'],
        'logo_max_kb' => 512,
        'favicon_mimes' => ['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'],
        'favicon_max_kb' => 64,
    ],

    /*
    | Feature flags (Laravel Pennant). Resolution: user override > tenant override > global > default.
    */
    'features' => [
        'new-dashboard' => ['description' => 'The redesigned dashboard', 'default' => false],
        'beta-exports' => ['description' => 'CSV exports for everyone', 'default' => false],
    ],

    /*
    | Email/notification templates. Placeholders are {{ name }}; a placeholder's type is
    | text (HTML-escaped) or url (http/https only, else "#"). Bodies are Markdown with raw
    | HTML stripped; nothing is ever compiled as Blade.
    */
    'templates' => [
        'user.invitation' => [
            'name' => 'Invitation',
            'placeholders' => ['name' => 'text', 'app_name' => 'text', 'inviter' => 'text', 'action_url' => 'url', 'expires_at' => 'text'],
            'sample' => ['name' => 'Ada Lovelace', 'app_name' => 'Example', 'inviter' => 'Grace', 'action_url' => 'https://example.test/invitation/abc', 'expires_at' => '3 days'],
            'subject' => 'You are invited to {{ app_name }}',
            'body' => "Hello {{ name }},\n\n{{ inviter }} invited you to **{{ app_name }}**.\n\n[Accept the invitation]({{ action_url }})\n\nThe link expires in {{ expires_at }}.",
        ],
        'account.suspended' => [
            'name' => 'Account suspended',
            'placeholders' => ['name' => 'text', 'app_name' => 'text', 'support_email' => 'text'],
            'sample' => ['name' => 'Ada Lovelace', 'app_name' => 'Example', 'support_email' => 'support@example.test'],
            'subject' => 'Your {{ app_name }} account is suspended',
            'body' => "Hello {{ name }},\n\nYour account has been suspended. Contact {{ support_email }} if you think this is a mistake.",
        ],
        'account.password-reset-required' => [
            'name' => 'Password reset required',
            'placeholders' => ['name' => 'text', 'app_name' => 'text', 'action_url' => 'url'],
            'sample' => ['name' => 'Ada Lovelace', 'app_name' => 'Example', 'action_url' => 'https://example.test/reset'],
            'subject' => 'Please choose a new {{ app_name }} password',
            'body' => "Hello {{ name }},\n\nAn administrator asked you to choose a new password.\n\n[Choose a new password]({{ action_url }})",
        ],
    ],

    'monitoring' => [
        'export_max_rows' => 50000,
        'heartbeat_cache_key' => 'admin-panel:schedule-heartbeat',
    ],

    // Written by `php artisan admin-panel:backup-status --record ...` from the weekly dump job.
    'backups' => [
        'status_path' => storage_path('app/private/backups/status.json'),
        'max_age_days' => 8,
    ],
];

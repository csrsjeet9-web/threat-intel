<?php

/*
|--------------------------------------------------------------------------
| ABAC + ACL access control (claude-kit module abac-acl)
|--------------------------------------------------------------------------
| Decision order for any model that implements ProtectedResource:
|   tenant guard -> ACL deny -> (policy error) -> ABAC deny -> ACL allow -> ABAC allow -> default deny
| See docs/ACCESS-CONTROL.md.
*/

return [

    // Master switch for the Gate hook. When false, Gate checks fall through to
    // ordinary policies (whereAccessible() keeps working).
    'enabled' => env('ABAC_ENABLED', true),

    'gate' => [
        // Deny with 404 instead of 403, so "not yours" looks like "not there".
        'deny_as_not_found' => true,
    ],

    'tenancy' => [
        // A subject only ever reaches resources of its own tenant. This runs
        // before every rule and no ACL entry or policy can override it.
        // Null never equals null: while this is on, a user or record WITHOUT a
        // tenant reaches nothing. Single-tenant apps: set enabled to false.
        'enabled' => env('ABAC_TENANCY', true),
        'subject_attribute' => 'tenant_id',
        'resource_attribute' => 'tenant_id',
    ],

    'acl' => [
        // ACL permission bits. NEVER renumber; only append new permissions.
        // Actions that are not listed here are decided by policies only.
        'permissions' => [
            'view' => 1,
            'update' => 2,
            'delete' => 4,
            'share' => 8,
            'comment' => 16,
        ],
    ],

    // Where policies come from: this file and/or the access_policies table.
    'policy_sources' => ['config', 'database'],

    /*
    | Attribute catalog. Policies may only reference these (checked on save and
    | by `php artisan abac:validate`). Resource attributes must also be mapped
    | to columns in the model's accessAttributeColumns().
    */
    'attributes' => [
        'subject' => ['id', 'tenant_id', 'department', 'clearance', 'roles', 'groups'],
        'resource' => ['id', 'type', 'owner_id', 'tenant_id', 'classification', 'status', 'department', 'clearance_required'],
        'env' => ['now', 'time', 'weekday', 'ip', 'mfa_level', 'channel'],
    ],

    /*
    | Code-reviewed policies (version-controlled; changes go through PRs).
    | Each: key, effect allow|deny, actions (list or ['*']), resource_type ('*' or a
    | morph alias), condition (JSON DSL, see docs), priority (higher first), description.
    */
    'policies' => [
        [
            'key' => 'owner-full-access',
            'description' => 'Owners can view, edit, delete and share their own records.',
            'effect' => 'allow',
            'actions' => ['view', 'update', 'delete', 'share', 'comment'],
            'resource_type' => '*',
            'condition' => ['eq' => [['attr' => 'resource.owner_id'], ['attr' => 'subject.id']]],
            'priority' => 100,
            // A wildcard allow, reviewed: it only matches records whose owner_id is the
            // subject, and null never equals null, so types without an owner are unaffected.
            // Without this flag abac:validate warns about every allow on '*'.
            'wildcard_type_reviewed' => true,
        ],
        [
            'key' => 'tenant-admin-full-access',
            'description' => 'Tenant admins can do anything to the listed resource types inside their own tenant (deny policies still apply).',
            'effect' => 'allow',
            'actions' => ['*'],
            // Deliberately an explicit list, empty by default. With '*' this allow would
            // silently cover every resource type added later (and any pseudo-resource such
            // as an admin area). Add each type here when you decide admins should manage it:
            // 'resource_type' => ['document', 'invoice'],
            'resource_type' => [],
            'condition' => ['contains' => [['attr' => 'subject.roles'], 'admin']],
            'priority' => 90,
        ],

        // Examples (uncomment and adapt):
        //
        // [
        //     'key' => 'clearance-required',
        //     'description' => 'Nobody below the required clearance sees a record, owner included.',
        //     'effect' => 'deny', 'actions' => ['*'], 'resource_type' => 'document',
        //     'condition' => ['lt' => [['attr' => 'subject.clearance'], ['attr' => 'resource.clearance_required']]],
        //     'priority' => 200,
        // ],
        // [
        //     'key' => 'confidential-needs-mfa',
        //     'effect' => 'deny', 'actions' => ['view', 'update'], 'resource_type' => 'document',
        //     'condition' => ['all' => [
        //         ['in' => [['attr' => 'resource.classification'], ['confidential', 'secret']]],
        //         ['lt' => [['attr' => 'env.mfa_level'], 2]],
        //     ]],
        // ],
        // [
        //     'key' => 'department-reads-internal',
        //     'effect' => 'allow', 'actions' => ['view'], 'resource_type' => 'document',
        //     'condition' => ['all' => [
        //         ['eq' => [['attr' => 'resource.classification'], 'internal']],
        //         ['eq' => [['attr' => 'resource.department'], ['attr' => 'subject.department']]],
        //     ]],
        // ],
        // [
        //     'key' => 'archived-is-read-only',
        //     'effect' => 'deny', 'actions' => ['update', 'delete'], 'resource_type' => '*',
        //     'condition' => ['eq' => [['attr' => 'resource.status'], 'archived']],
        // ],
    ],

    'cache' => [
        // Database policies are cached in the app cache; flushed on every change.
        // Use a store shared by all servers (redis, database) in production.
        'store' => env('ABAC_CACHE_STORE'),
        'ttl' => 300,
        'key' => 'abac:policies',
        // Memoise decisions for the rest of the request (flushed on any change).
        'memoize_decisions' => true,
    ],

    'audit' => [
        // Refuse policy/ACL/group changes that have no reason (set it via AuditTrail::as()).
        'require_reason' => false,

        'decisions' => [
            'driver' => env('ABAC_DECISION_LOG', 'database'), // database | log | none
            'channel' => null,          // log channel when driver = log
            'sample_allow' => 0.0,      // fraction of allows to log
            'sample_deny' => 1.0,       // fraction of denies to log
            'always_log_sensitive_denies' => true,
        ],

        // Resources whose classification is in this list are "sensitive".
        'sensitive_classifications' => ['confidential', 'secret'],
    ],

    'environment' => [
        // Business timezone for env.time and env.weekday (null = app.timezone).
        'timezone' => null,
        // Session key your login/2FA code sets: 0 none, 1 password, 2 second factor, 3 phishing-resistant.
        'mfa_session_key' => 'auth.mfa_level',
    ],

    /*
    | Optional PostgreSQL row-level-security mirror (defence in depth; off by default).
    | Set before running the RLS migration. modes:
    |   tenant      tenant isolation only (safe with any ABAC policy)
    |   tenant_acl  tenant + (owner or ACL allow) and not ACL deny: only if no ABAC
    |               allow policy grants wider access than owner/ACL for that table
    */
    'rls' => [
        'enabled' => env('ABAC_RLS_ENABLED', false),
        'tables' => [
            // 'documents' => ['type' => 'document', 'mode' => 'tenant_acl', 'tenant_column' => 'tenant_id', 'owner_column' => 'owner_id', 'key' => 'id'],
            // 'access_control_entries' => ['mode' => 'tenant', 'tenant_column' => 'tenant_id'],
        ],
    ],

    'arch' => [
        // Controller actions that may skip an authorization call (Str::is patterns on "Class@method").
        'allow_without_authorization' => [
            // 'App\Http\Controllers\Auth\*',
            // 'App\Http\Controllers\Settings\*',
        ],
    ],
];

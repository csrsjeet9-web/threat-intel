# Admin panel: Filament back office on ABAC

An admin panel is the most powerful screen in an app. One stolen admin session can read every
account, so a panel needs the same care as the login page, or more. This kit ships an optional module,
`modules/admin-panel/`, that gives a Laravel 13 app a back office at `/admin`. It is built with
[Filament](https://filamentphp.com) 5 and uses the **abac-acl** module (`docs/ACCESS-CONTROL.md`)
to decide every action, so the admin rules sit next to the app's own rules.

Exact install steps are in `modules/admin-panel/INSTALL.md`. This page covers:
- what each screen does,
- who may use it (the role matrix),
- the security design and its OWASP ASVS 5.0 mapping,
- how to extend the panel,
- prompts for Claude Code.

## 1. The ideas in plain English

- **Admin roles** are ordinary abac-acl roles named `super-admin`, `security-admin`, `support` and
  `config-admin`. A person is an admin because they hold one of these roles in their tenant.
- **Admin permissions** are small, named rights such as `users.suspend` or `settings.mail.manage`.
  The role matrix in `config/admin-panel.php` says which role gets which permissions. Every screen and
  every button asks for exactly one permission.
- **The ABAC engine decides.** "May Alice suspend Bob?" is asked as an ABAC question: action
  `users.suspend` on the resource type `admin-panel`. The resource carries Bob's tenant, Bob's id and
  whether Bob is himself an admin. Policies such as "only a super-admin may touch another admin"
  and "nobody suspends themselves" are ordinary ABAC deny policies. The tenant guard keeps an admin
  inside their own tenant.
- **Two factors, always.** Every admin action except opening the panel is denied unless the request
  carries a second factor (`env.mfa_level >= 2`). The panel has its own login, with TOTP or an emailed
  code required, and its own session guard, so being signed in to the main app never counts as an
  admin login.
- **Every change has a reason.** Each write asks "why?" and stores the answer in the abac-acl audit
  log, together with who did it and the before and after values. Secrets are always redacted.
  Destructive actions (suspend, revoke, delete, maintenance) also ask for confirmation.
- **Least privilege.** Support staff can help users (unlock, impersonate) but cannot touch security
  settings or policies. Config admins can change branding but not accounts. Only a super-admin acts
  across tenants or on other admins.

## 2. Choices and why

| Choice | Picked | Why | Rejected |
|---|---|---|---|
| Panel framework | Filament 5.11.4 (Livewire 4) | Laravel-native, server-rendered (no admin API to secure separately), first-party MFA (TOTP + email codes + recovery codes), tables and forms with authorization hooks, active project | Nova (paid, closed), a custom Inertia admin (much more code to secure), Backpack (smaller ecosystem) |
| Authorization | abac-acl via one pseudo-resource `admin-panel` | One engine, one audit trail, one simulator; denies win | Filament Shield / spatie/laravel-permission (a second permission system next to ABAC) |
| Settings | Own `SettingsRepository` (about 250 lines) | Typed fields declared in config, per-group ABAC permission, write-only encrypted secrets, cache invalidated on every write, audit with redaction, all in one place | spatie/laravel-settings: a good package, but it needs a class plus a migration per group and has no notion of per-group admin permission, write-only secrets or redacted audit, so we would wrap most of it anyway |
| Feature flags | Laravel Pennant 1.28 + an overrides table | First-party; `Feature::active()` everywhere; the overrides table gives global / tenant / user levels and an audit trail | Hosted flag services (another vendor holding user ids) |
| Email templates | Markdown in the database with `{{ placeholder }}` | Admins can edit text without being able to run code | Blade in the database (an admin with template access could run PHP) |

Filament 5.12.0 was released on 2026-11-21, the day before verification, so the module pins
`~5.11.4`. Move up after two weeks, once the tests pass on the new version.

## 3. Screens

The sidebar shows only what the signed-in admin may use. A hidden screen is also denied on the
server: every Filament ability maps to a permission, and an ability with no mapping is denied.

| Screen | URL (`/admin/...`) | What it does | Permission(s) |
|---|---|---|---|
| Dashboard | `/` | Widgets: failed logins and lockouts (24 h), locked and suspended accounts, active impersonations (and the count for the last 7 days), latest admin actions, latest impersonations | `dashboard.view` (the two "latest" widgets need `audit.view`) |
| **Accounts** | | | |
| Users | `users` | Search and filter accounts (status, role, department), limited to the admin's tenant unless cross-tenant; **Invite** (signed link, expires in 72 h, invited roles applied on acceptance) | `users.view`, `users.invite` |
| User: edit | `users/{id}/edit` | Name and email; ABAC attributes (roles, department, clearance, tenant); actions: **Suspend / Reactivate**, **Unlock**, **Force password reset** (optionally emails a reset link), **Reset MFA**, **Impersonate** (reason + minutes) | `users.update`, `users.attributes`, `users.suspend`, `users.unlock`, `users.password-reset`, `users.mfa-reset`, `users.impersonate` |
| User: Sessions tab | relation manager | Device, IP and last activity of each session (database session driver); revoke one or all | `users.sessions` |
| User: API tokens tab | relation manager | Sanctum tokens with abilities and last use; revoke. Hidden when Sanctum is not installed | `users.tokens` |
| **Access control** | | | |
| Policies | `policies` | CRUD for database ABAC policies. Conditions come from a **builder** (attribute, operator, value, combined with all/any) or a **JSON editor**, and are validated by abac-acl's `ConditionValidator` before saving. Editing bumps the version. Enable or disable; delete. Config policies (code-reviewed, in `config/abac.php` and the admin matrix) are not editable here, and a database policy may not reuse their keys | `policies.view`, `policies.manage` (+ `policies.manage-global` for resource type `*`, `admin-panel`, or all tenants) |
| Policy simulator | `policy-simulator` | Pick a user, action, resource type and record (or type attributes), optionally an MFA level. The **real** decision point returns the effect, the reason, every applicable policy with "matched / not matched", and the ACL entries. Nothing is logged as a real decision | `policies.simulate` |
| Roles & groups | `groups` | CRUD for roles and groups; members tab to add or remove. Only a super-admin changes membership of admin roles | `groups.view`, `groups.manage` |
| ACL entries | `acl-entries` | Browse per-record grants (record, grantee, permissions, expiry, granted by); **Grant** and **Revoke** through abac-acl's `AccessControl`, with the admin as delegating actor | `acl.view`, `acl.manage` |
| **Configuration** | | | |
| Settings | `settings` | One tab per settings group (General, Security, Mail, Integrations). Typed fields with validation. Secrets show only "set / not set" and can be replaced or cleared, never read | `settings.view` + the group's `settings.<group>.manage` |
| Feature flags | `feature-flags` | Each flag with its default and overrides; set or clear globally (cross-tenant admins), per tenant or per user | `features.manage` |
| **Customisation** | | | |
| Branding | `branding` | App name, primary colour, logo, favicon. Used by the panel and, through `<x-admin-panel.branding-head />`, by the main app. Uploads are PNG/JPEG/WebP (ICO for favicons), never SVG, checked by content | `branding.manage` |
| Email templates | `email-templates` | Edit subject and Markdown body per template; the list of allowed placeholders; **Preview** with sample data (sandboxed iframe); **Send test** to your own address | `templates.view`, `templates.manage` |
| **Monitoring** | | | |
| Audit log | `audit-log` | abac-acl `access_audit_logs` plus admin events: who, what, target, reason, before/after. Filters; **Export CSV** | `audit.view`, `audit.export` |
| Access decisions | `access-decisions` | abac-acl `access_decision_logs`: denies (and sampled allows) with the reason and matched policies; **Export CSV** | `decisions.view`, `audit.export` |
| System | `system` | PHP, Laravel, Filament and database versions; cache, queue, session and mail drivers; scheduler heartbeat; failed jobs; last backup (age, size, status); **Maintenance mode** on/off with a bypass link for admins | `system.view`, `system.maintenance` |

## 4. Role matrix

This is the default in `config/admin-panel.php` (`roles`). `AdminPolicies` turns it into ABAC
policies when the app boots. A permission that a role does not list is denied to that role, even if
some other policy would allow it (for example a `tenant-admin-full-access` policy someone widened to `*`; the stock one ships with no resource types).

| Permission | What it allows | super-admin | security-admin | support | config-admin |
|---|---|:-:|:-:|:-:|:-:|
| `admin.access` | Open the admin panel | yes | yes | yes | yes |
| `admin.cross-tenant` | Act on accounts and policies of every tenant | yes | - | - | - |
| `dashboard.view` | See the security dashboard | yes | yes | yes | yes |
| `users.view` | List and view accounts | yes | yes | yes | - |
| `users.invite` | Invite new users | yes | - | yes | - |
| `users.update` | Edit name and email | yes | - | yes | - |
| `users.attributes` | Edit ABAC attributes: roles, department, clearance, tenant | yes | yes | - | - |
| `users.suspend` | Suspend and reactivate accounts | yes | yes | - | - |
| `users.unlock` | Unlock accounts locked by failed logins | yes | yes | yes | - |
| `users.password-reset` | Force a password reset | yes | yes | yes | - |
| `users.mfa-reset` | Reset a user's MFA | yes | yes | - | - |
| `users.sessions` | View and revoke sessions | yes | yes | yes | - |
| `users.impersonate` | Log in as a user (time-limited, audited) | yes | - | yes | - |
| `users.tokens` | List and revoke API tokens | yes | yes | - | - |
| `policies.view` | View ABAC policies | yes | yes | - | - |
| `policies.manage` | Create, edit, enable, disable and delete tenant policies | yes | yes | - | - |
| `policies.manage-global` | Policies for resource type `*` or `admin-panel`, or for all tenants | yes | - | - | - |
| `policies.simulate` | Use the policy simulator | yes | yes | - | - |
| `groups.view` | View roles and groups | yes | yes | yes | - |
| `groups.manage` | Manage roles, groups and membership | yes | yes | - | - |
| `acl.view` | Browse ACL entries | yes | yes | - | - |
| `acl.manage` | Grant and revoke ACL entries | yes | yes | - | - |
| `settings.view` | See settings | yes | yes | - | yes |
| `settings.general.manage` | Change general settings | yes | - | - | yes |
| `settings.security.manage` | Change security settings | yes | yes | - | - |
| `settings.mail.manage` | Change mail settings | yes | - | - | yes |
| `settings.integrations.manage` | Change integration settings | yes | - | - | yes |
| `features.manage` | Toggle feature flags | yes | - | - | yes |
| `branding.manage` | Change branding | yes | - | - | yes |
| `templates.view` | See email templates | yes | - | - | yes |
| `templates.manage` | Edit and test email templates | yes | - | - | yes |
| `audit.view` | Read the audit log | yes | yes | - | - |
| `audit.export` | Export audit and decision logs | yes | yes | - | - |
| `decisions.view` | Read the access-decision log | yes | yes | - | - |
| `system.view` | See system information | yes | yes | - | yes |
| `system.maintenance` | Toggle maintenance mode | yes | - | - | - |

Rules that apply to every role, enforced as ABAC deny policies and again in the service code:

| Policy key | Rule |
|---|---|
| `admin-requires-mfa` | Every permission except `admin.access` is denied below MFA level 2 |
| `admin-protect-admins` | Only a super-admin changes an account that holds any admin role (edit, suspend, unlock, reset, sessions, tokens) |
| `admin-no-self-service` | Nobody suspends, re-roles, impersonates or resets the MFA of their own account |
| `admin-never-impersonate-admins` | Accounts holding any admin role, super-admins included, are never impersonated |
| `admin-guard-*` | One deny per group of permissions: denied to anyone holding none of the roles that list them |
| (service code) | Only a super-admin assigns or removes an admin role, or invites with one. Admins without `admin.cross-tenant` see and change only their own tenant |

Separation of duties: the person who sets security policy (security-admin) is not the person who
helps users (support), so no single non-super-admin role can both change rules and act as a user.
Keep super-admins few: two people is a good target, and their accounts should use TOTP, not email codes.

## 5. Security design

### Authorization path

```
Filament page/action ──► AuthorizesWithAdminGate / AdminPageAccess ──► AdminGate::decide(admin, permission, target)
                                                                         │ builds AdminArea {type admin-panel,
                                                                         │   tenant_id, owner_id, classification}
                                                                         │ sets env.mfa_level from the admin guard
                                                                         ▼
                                                              abac-acl PolicyDecisionPoint (tenant guard,
                                                              ACL, policies, deny-overrides, default deny)
Service layer (AccountManager, PolicyAdmin, SettingsRepository, FeatureFlags, AclAdmin, ...)
  └─ calls AdminGate::authorize again, so a Livewire request that skips the UI is still checked
```

- Every check happens on the server (Livewire). Hiding a button is a convenience, not a control.
- The services authorize on their own. They are safe to call from a job or a console command, as
  long as you pass the real admin in.
- The target is classified as `super-admin`, `admin` or `standard` from its roles at decision time,
  so promoting someone takes effect immediately.

### Authentication and sessions

- **Separate guard.** The panel uses the `admin` session guard on the same users table. A main-app
  login never opens the panel, and a panel logout ends any impersonation.
- **Mandatory MFA.** Filament's app (TOTP, with recovery codes) and email-code MFA are set with
  `isRequired`. The MFA secret and recovery codes are encrypted casts and are hidden from
  serialization. `AdminGate` reports MFA level 2 only for the user signed in on the admin guard,
  and only when that user has a factor set up.
- **No remember-me** on the admin login.
- **Idle timeout** (`security.admin_idle_minutes`, default 30) enforced by `AdminSessionTimeout`.
  The session lifetime setting is applied to `session.lifetime`.
- **Lockout.** After `lockout_threshold` failed logins (default 10), the account is locked for
  `lockout_minutes`. Failures, lockouts and successful logins are stored in `security_events`.
- **Account state is checked on every request.** `EnsureAccountIsUsable` (added to the `web` group)
  signs out suspended or locked users, and sends users who must change their password to the reset
  page. Suspending a user also deletes their database sessions and ends any impersonation of them.
- **Password rules** come from the Security settings group and apply to the whole app through
  `Password::defaults()`: minimum length 12, optional mixed case, and a breached-password check
  (HIBP k-anonymity) on by default.

### Impersonation

- Requires `users.impersonate`, a reason, and a time limit. The limit is the smallest of the requested
  minutes, the `security.impersonation_minutes` setting and the 30-minute ceiling in config.
- Never applies to admins (any admin role), to suspended accounts, or to yourself.
- It works by pointing the `web` guard's session at the target, so no `Login` event fires and the
  target's remember token is never touched. The admin stays signed in on the panel, and the
  admin's own app session is restored afterwards.
- A banner, "You are signed in as X, Y minutes left, Stop", shows on every page of the main app.
  It is injected automatically if the layout does not include it.
- The impersonation ends on Stop, on expiry, on panel logout, or if the target is suspended. The
  start and the end are audited, and `admin_impersonations` keeps the history.

### Data protection

- **Secrets** (SMTP password, webhook URLs, API keys) are encrypted with `APP_KEY`, and only the
  ciphertext is cached. They are never sent to the browser: the form shows "set" and offers Replace or
  Clear. In the audit log they appear as `[redacted]`. Rotate `APP_KEY` with `APP_PREVIOUS_KEYS`, or
  the secrets will become unreadable.
- **Email templates** cannot run code.
  - Only declared placeholders are allowed; `{!!`, `<?` and unknown `{{ x }}` are rejected on save.
  - Bodies are Markdown with raw HTML stripped and unsafe links removed.
  - Values are HTML-escaped. URL placeholders allow only `http`, `https` and `mailto`.
  - The preview renders in a sandboxed iframe.
- **Uploads**:
  - The type is checked by content (finfo + getimagesize), not by the extension.
  - Each upload gets a random file name.
  - Size limits apply.
  - SVG is never accepted, because an SVG can carry script.
- **CSV exports** neutralise formulas: a cell starting with `= + - @`, a tab or a CR gets a leading
  `'`. Exports are capped at 50 000 rows and audited.
- **Invitations** use a signed, expiring URL with a random single-use token. Only the token's
  SHA-256 hash is stored, and both routes are rate-limited.

### Audit

Every write goes through `AdminAudit::write()` into abac-acl's `access_audit_logs`. Each row records:
- the actor (the admin),
- the event and the target,
- the **reason** (required, at least 5 characters),
- the before and after values,
- the IP address and the time.

Policy, ACL and group changes are also audited by abac-acl itself, with their version numbers.
Denied admin attempts land in `access_decision_logs` like any other denied decision.

## 6. Standards mapping (OWASP ASVS 5.0.0)

Admin-related requirements, using ASVS 5.0.0 numbering. When you copy an ID into a SPEC, check its
wording and level against the official text (https://github.com/OWASP/ASVS).

| ASVS 5.0 | Level | Requirement (short) | How this module meets it | Evidence |
|---|---|---|---|---|
| V8.2.1 | 1 | Function-level access needs explicit permission | Every Filament ability maps to a permission; unmapped abilities are denied; services authorize again | `RoleMatrixTest`, `PanelAccessTest` |
| V8.2.2 | 1 | Data-level access (IDOR) | Target-aware decisions (owner, tenant, classification); tenant-scoped queries | `AccountActionsTest`, `RoleMatrixTest` |
| V8.3.1 | 1 | Enforce at a trusted service layer | `AdminGate` inside the services, not only the UI | `AccountActionsTest` (calls services directly) |
| V8.3.2 | 3 | Authorization changes apply immediately | Role and policy changes flush the ABAC caches and the `AdminGate` memo; account state is re-checked on every request | `PolicyEditorTest`, `AccessControlAdminTest`, `AccountActionsTest` |
| V8.4.1 | 2 | Cross-tenant controls | ABAC tenant guard; `admin.cross-tenant` only for super-admin; tenant checks on invites, flags and policies | `RoleMatrixTest` tenant cases |
| V8.4.2 | 3 | Layered admin interface security | Separate guard, mandatory MFA, idle timeout, deny guards. Not covered: device posture and network restriction. Put `/admin` behind a VPN or IP allow-list at the proxy for L3 | `PanelAccessTest` |
| V6.3.3 | 2 | MFA to access the application | Mandatory TOTP or email code for the panel; every permission except `admin.access` denied without it | `PanelAccessTest` (MFA policy) |
| V6.3.1 | 1 | Brute-force and credential-stuffing controls | Lockout counter and lock duration, plus the login form's own throttling | `AccountActionsTest` (lockout) |
| V6.2.1 / V6.2.12 | 1 / 2 | Password length; check against breached passwords | `Password::defaults()` from settings: min 12, `uncompromised()` | `SettingsTest` |
| V6.4.4 | 2 | Lost MFA factor: re-proof identity | Admin "Reset MFA" with reason and audit; the identity check is a **process** you must define | process |
| V7.3.1 / V7.3.2 | 2 | Inactivity timeout and maximum session lifetime | `admin_idle_minutes` for the panel; `session_lifetime` for the app (an idle lifetime: add an absolute cap if you need V7.3.2 strictly) | `SessionsAndTokensTest` (idle timeout) |
| V7.4.2 | 1 | End sessions when an account is disabled | Suspend deletes sessions; `EnsureAccountIsUsable` signs the user out on the next request | `AccountActionsTest` |
| V7.4.5 | 2 | Admins can end a user's sessions | Sessions tab: revoke one or all | `SessionsAndTokensTest` |
| V7.5.1 | 2 | Re-authenticate before sensitive changes | **Not implemented** in the panel (actions ask for a reason, not a password). See section 9 | - |
| V13.3.1 | 2 | Secrets managed securely | Encrypted, write-only, redacted. App-level encryption with `APP_KEY`, not a vault: keep infrastructure secrets in env or a vault | `SettingsTest` |
| V1.3.7 | 2 | No template injection | Placeholders only, never Blade; unknown tokens rejected | `TemplateTest` |
| V1.3.1 | 1 | Sanitize untrusted HTML | Markdown with HTML stripped and unsafe links removed; escaped values | `TemplateTest` |
| V1.2.10 | 3 | CSV / formula injection | Formula prefix neutralised in exports | `MonitoringTest` |
| V5.2.1 / V5.2.2 | 1 | Upload size; type checked by content | Size limits; finfo + getimagesize; no SVG | `BrandingTest` |
| V16.2.1 | 2 | Log metadata (who, what, when, where) | Actor, target, reason, before/after, IP, time | `MonitoringTest` (every write audited with actor and reason) |
| V16.3.1 | 2 | Log authentication events | `security_events`: login, failure, lockout | `AccountActionsTest` |
| V16.3.2 | 2 | Log failed authorization | Admin denies go to `access_decision_logs` | abac-acl tests |
| V16.3.3 | 2 | Log security-control bypass attempts | Impersonation start/end, maintenance toggles, MFA resets audited | `ImpersonationTest`, `MonitoringTest` |
| V2.3.5 | 3 | Multi-user approval for high-value actions | **Not implemented**: suggested for policy changes and super-admin grants | - |

OWASP Top 10:2025 A01 (broken access control) and A07 (authentication failures) are the main risks
this module addresses.

## 7. Install (after abac-acl)

The short version is below. `modules/admin-panel/INSTALL.md` has the exact commands.

1. Install abac-acl and make its tests pass.
2. Run `composer require "filament/filament:~5.11.4" "laravel/pennant:^1.28" -W`. Add Sanctum if you
   want the API-token tab. If dist downloads are blocked, Composer clones instead (`--prefer-source`).
3. Copy `app/Admin`, the config, both migrations, the views and the tests.
4. Register `AdminServiceProvider` and `AdminPanelProvider` after `AbacServiceProvider`.
5. Add the interfaces and the `AdminManagedUser` trait to `User`. Add the branding head and the
   impersonation banner to the main layout.
6. Set `SESSION_DRIVER=database`, then run `php artisan migrate` and `php artisan abac:validate`.
7. Create the four roles and make one user super-admin. Sign in at `/admin` and set up MFA.
8. Add the `schedule:run` cron and the backup status call (section 8). Add `app/Admin` to PHPStan.

## 8. Backups (Supabase / Postgres)

The System page shows the last backup recorded by `php artisan admin-panel:backup-status --record`,
and warns when it is older than `backups.max_age_days` (8). The panel never runs the backup itself,
because the database password does not belong in the web process.

Here is a weekly job on the app host. A GitHub Actions job can run the same commands, but it then
has to write the status somewhere the app can read it.

```bash
#!/usr/bin/env bash
# /etc/cron.weekly/db-backup  (or a scheduler entry). SUPABASE_DB_URL uses the direct or session pooler
# connection, read from the environment, never from the command line in a log.
set -euo pipefail
cd /path/to/app
file="db-$(date -u +%F).dump"
if pg_dump "$SUPABASE_DB_URL" --format=custom --no-owner --no-privileges --file="/backups/$file"; then
  size=$(du -h "/backups/$file" | cut -f1)
  php artisan admin-panel:backup-status --record --ok --file="$file" --size="$size"
else
  php artisan admin-panel:backup-status --record --failed --message="pg_dump failed"
fi
```

Copy the dump off the host, and encrypt it, for example with `age` or `gpg`. Test a restore every
quarter with `pg_restore` into a scratch database. A backup you have never restored is a hope, not a
backup. Supabase's own daily backups (and PITR on paid plans) come in addition to this, not instead of it.

## 9. Extending the panel

**A settings group.**
1. Add `settings.groups.<group>` to the config, with a `label`, a `permission` and `fields` (types:
   `string`, `text`, `int`, `bool`, `email`, `url`, `color`, `select`, `secret`).
2. Add the permission to `permissions` and to the roles that need it.
3. Read the value with `app(SettingsRepository::class)->get('<group>', '<key>')`. The Settings page
   picks the group up as a new tab.

**An admin resource for a new model.**
1. Add `<model>.view` / `<model>.manage` permissions to the catalog and the roles.
2. Create a Filament resource that `use AuthorizesWithAdminGate` and maps each ability in
   `adminPermissions()`.
3. Scope `getEloquentQuery()` to the admin's tenant, unless the admin is cross-tenant. Copy the code
   from `UserResource`.
4. Write through a service that calls `AdminGate::authorize()` and `AdminAudit::write()` with a
   reason from `AdminActions::reasonField()`.

**A feature flag.**
1. Add it to `admin-panel.features`, with a description and a default.
2. Use `Feature::active('<flag>')` in code, or `@feature('<flag>')` in Blade.
3. Admins toggle it on the Feature flags screen.

**Re-authentication before sensitive actions (V7.5.1, recommended for L2+).**
Wrap the destructive actions (suspend, MFA reset, role changes, policy changes) in a step that
checks a fresh TOTP code. A good place is a shared `AdminActions::confirmWithMfa()` helper.

## 10. Prompts for Claude Code

Paste these as they are and replace the CAPS. Each one ends with the checks that make "done" mean something.

**Install the module**
```
Install the kit module at KIT_PATH/modules/admin-panel into this app, following its INSTALL.md exactly.
abac-acl must already be installed: if app/Authorization or config/abac.php is missing, stop and tell me.
- composer require "filament/filament:~5.11.4" "laravel/pennant:^1.28" -W (add laravel/sanctum:^4.5 only
  if I say so). If dist downloads fail, retry with --prefer-source and tell me.
- Copy app/Admin, config/admin-panel.php, both migrations, the views and tests/Feature/Admin +
  tests/Support/Admin. Register AdminServiceProvider and AdminPanelProvider AFTER AbacServiceProvider.
- Update App\Models\User with the interfaces and AdminManagedUser trait from INSTALL.md step 5; do not
  add any admin column to the fillable list.
- Add <x-admin-panel.branding-head /> and <x-admin-panel.impersonation-banner /> to LAYOUT_FILE.
- Show me both migrations and wait for my OK before php artisan migrate.
Then run: php artisan abac:validate, php artisan test, vendor/bin/phpstan analyse (with app/Admin in
paths), vendor/bin/pint --test. Report the results; do not create the first super-admin yourself.
```

**Add a settings group**
```
Add a settings group GROUP ("LABEL") to config/admin-panel.php with these fields: FIELDS (name, type,
default, limits). Secrets use type "secret". Add permission settings.GROUP.manage to the permissions
catalog and to ROLES only. Use the values in CODE_LOCATION via
app(SettingsRepository::class)->get('GROUP', 'KEY'), never env() at runtime.
Tests first in tests/Feature/Admin/SettingsTest.php style: a role without the permission is denied
(UI and SettingsRepository::save), values round-trip with the right types, invalid values are rejected,
secrets never appear in formState() or the audit row, the cache is invalidated after save.
Then run php artisan test --filter=Admin, abac:validate, phpstan, pint --test.
```

**Add an ABAC-protected admin resource for a new model**
```
Add a Filament admin resource for MODEL to the admin panel (docs/ADMIN-PANEL.md section 9).
- Permissions: add MODEL_SLUG.view and MODEL_SLUG.manage to admin-panel.permissions and to ROLES.
- Resource in app/Admin/Filament/Resources/PLURAL/: use AuthorizesWithAdminGate and map EVERY Filament
  ability you use (viewAny, view, create, update, delete, ...) in adminPermissions(); unmapped = denied.
  Scope getEloquentQuery() to the admin's tenant unless AdminGate::crossTenant() (copy UserResource).
- All writes go through a service in app/Admin/ that calls AdminGate::authorize() and
  AdminAudit::write() with a reason; destructive actions use requiresConfirmation() and
  AdminActions::reasonField().
- If MODEL is itself an abac-acl ProtectedResource, also keep its own policies in force: the admin must
  pass both the admin permission and Gate::authorize(ACTION, $record) unless I say otherwise.
Tests first (Pest + Livewire, tests/Feature/Admin/RoleMatrixTest.php style): each role sees/does
exactly what the matrix says, another tenant's record is 404/denied, no MFA = denied, every write
leaves an audit row with the reason. Plan first and show me the plan.
Then run php artisan test, abac:validate, phpstan, pint --test.
```

**Add a feature flag**
```
Add feature flag FLAG ("DESCRIPTION", default DEFAULT) to admin-panel.features. Gate CODE_LOCATION with
Feature::active('FLAG') (Blade: @feature('FLAG')). Do not define the flag with Feature::define elsewhere;
FeatureFlags registers all declared flags.
Tests: default applies; a global, tenant and user override each win in the order user > tenant >
global > default; a config-admin of tenant 1 cannot set it for tenant 2 or globally; each change is
audited with the reason. Then run php artisan test --filter=Admin, phpstan, pint --test.
```

**Review admin security**
```
Review the admin panel (app/Admin, config/admin-panel.php, the admin views and tests) against
docs/ADMIN-PANEL.md sections 4-6 and OWASP ASVS 5.0 V6, V7, V8 and V16. Check in particular:
- every Filament resource/page/action/relation manager maps to a permission (no default allow), and the
  service behind it calls AdminGate::authorize itself;
- every write requires a reason and writes an audit row; secrets never reach the browser, logs or audit;
- the role matrix in config matches the table in docs/ADMIN-PANEL.md; nobody but super-admin can grant
  admin roles, act cross-tenant or touch other admins; nobody can impersonate an admin or themselves;
- MFA is required and the MFA level comes only from the admin guard; idle timeout and lockout work;
- templates cannot run code, uploads cannot be SVG/HTML, CSV export neutralises formulas;
- any policy with resource_type '*' (including in config/abac.php) that could reach 'admin-panel'.
Run php artisan test --filter=Admin and abac:validate. Report as a table: ASVS 5.0 id, finding,
severity, fix. Do not change code in this pass.
```

## 11. Limits and known gaps

- **No re-authentication step** before sensitive actions (V7.5.1) and **no four-eyes approval**
  (V2.3.5). Both are worth adding for L2 and L3 apps.
- **Audit log tenancy.** abac-acl's `access_audit_logs` has no `tenant_id` column, so the audit
  and decision viewers are for `audit.view` holders (super-admin and security-admin) and are not
  filtered by tenant. In a multi-tenant SaaS where tenant admins must see only their own audit
  trail, add a `tenant_id` column to abac-acl first.
- **Wildcards in your own policies.** A config or database `allow` policy with resource type `*`
  would reach `admin-panel`. The `admin-guard-*` deny policies keep the matrix tight anyway, but
  avoid broad `*` allows, and remember that a `*` **deny** can lock admins out (which is why `*` needs
  `policies.manage-global`).
- **Email MFA** is only as strong as the mailbox. Require TOTP for super-admins (process), or
  set `admin-panel.mfa.email` to `false`.
- **Not tested automatically:**
  - the real browser MFA challenge screens (Filament's own tests cover them),
  - real SMTP delivery,
  - the HIBP network call,
  - Postgres-specific behaviour of the admin tables (the suite ran on SQLite),
  - Fortify's login path, which is covered only through `EnsureAccountIsUsable`.

## Sources

- **Filament 5 documentation:** https://filamentphp.com/docs. Panels, multi-factor
  authentication, resources, authorization.
- **Laravel 13 documentation:** https://laravel.com/docs. Authentication, sessions,
  Pennant, Sanctum, encryption, password validation.
- **OWASP ASVS 5.0.0:** https://github.com/OWASP/ASVS. Chapters V6, V7, V8 and V16.
- **OWASP Cheat Sheets:**
  - Authorization: https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html
  - Multifactor Authentication: https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html
  - Session Management: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
  - CSV Injection: https://owasp.org/www-community/attacks/CSV_Injection
- **NIST SP 800-63B:** https://pages.nist.gov/800-63-4/sp800-63b.html. Authenticators,
  re-authentication.
- **The kit's `docs/ACCESS-CONTROL.md`:** how the ABAC engine underneath works.

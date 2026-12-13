# Access control: ABAC + per-record ACL

Broken access control is the top web risk (OWASP Top 10:2025 A01). This kit ships an optional
module, `modules/abac-acl/`, that gives a Laravel app one place where every "may this person do
this to this record?" question is answered, the same way for single records and for lists, with an
audit trail. Install steps are in `modules/abac-acl/INSTALL.md`. This page explains the ideas, the
design, how to write policies, how it maps to ASVS and NIST, the threats it does and does not cover,
and prompts for Claude Code.

## 1. The ideas in plain English

- **Subject**: who is asking. A user, with attributes such as id, tenant, roles, department, clearance.
- **Resource**: what they want to touch. A record, with attributes such as owner, tenant,
  classification (public / internal / confidential / secret) and status.
- **Action**: what they want to do: view, update, delete, share, export, approve ...
- **Environment**: the circumstances: time of day, weekday, IP address, how strongly they logged in
  (MFA level).
- **Policy** (ABAC rule): "allow / deny ACTIONS on RESOURCE TYPE when CONDITION".
  Example: *deny everything on documents when the user's clearance is below the document's.*
  Policies express organisation-wide rules. NIST SP 800-162 defines ABAC exactly this way: subject
  attributes, object attributes, environment conditions, and a policy that relates them.
- **ACL entry** (access control list): "this specific person / role / group may do these things to
  this one record, until this date". That is what a "Share" button creates. ACLs express
  exceptions and sharing that no general rule could predict.
- **Default deny**: if no rule says yes, the answer is no.
- **Deny overrides**: if any rule says no, the answer is no, whatever else says yes.
- **Null is not a value**: an attribute that is not set (no tenant, no owner, no department) never
  equals anything, not even another unset attribute. Two people without a department are not "in the
  same department"; a user without a tenant is not "in the same tenant" as a record without one.
- **Tenant**: one customer organisation in a multi-tenant app. People never reach another tenant's
  data, whatever their role.

ABAC alone cannot express "Alice shared this one file with Bob". An ACL alone cannot express "nobody
sees secret files without clearance". Together they cover both, and the order in which they are
combined is the whole security argument (section 3).

## 2. Choosing an approach

| Option | What it gives you | Cost and moving parts | Lists ("show me what I may see") | Fit |
|---|---|---|---|---|
| **Laravel policies and gates only** | Rules as PHP methods per model | Free, built in | You write a matching query by hand for each list | Small apps with owner-only rules |
| **This module (default)**: native engine on top of Gates | Data-driven ABAC (config or DB), per-record ACL with roles/groups/expiry, tenant guard, audit, caching | Free, no extra service, about 3,200 lines of commented PHP you own | `whereAccessible()` compiles the same rules into SQL | Most kit apps: one Laravel app, Postgres/Supabase, sharing + org rules |
| [spatie/laravel-permission](https://spatie.be/docs/laravel-permission/v6/introduction) (v8.5, PHP ^8.3, Laravel 12/13) | Roles and permissions (RBAC), teams | Free package | Not per record | Pure RBAC. Can feed roles *into* this module (override `accessMemberships()`) |
| [casbin/laravel-authz](https://packagist.org/packages/casbin/laravel-authz) (v5.1, Apache-2.0, Laravel 10-13) | Configurable model (ACL, RBAC, ABAC) via PERM model files and matcher expressions; DB adapter | Free package, Casbin's model language to learn | No SQL push-down: you filter lists yourself | Teams that already know Casbin or need its model flexibility |
| [Cerbos](https://cerbos.dev/blog/open-source-vs-paid-cerbos) PDP | YAML policies, tested and versioned outside the app; PHP SDK; "query plan" turns a policy into a DB filter | Engine Apache-2.0 and free; runs as a separate service/container; Cerbos Hub (paid) for management | Yes (query plan + adapter) | Several services sharing one policy set, policy owners who are not PHP developers |
| [Open Policy Agent](https://www.openpolicyagent.org/docs) (CNCF graduated) | General policy engine, Rego language; [partial evaluation for SQL data filtering](https://www.openpolicyagent.org/docs/filtering/partial-evaluation) | Free; separate service; no official PHP SDK (HTTP API) | Yes (partial evaluation) | Platform teams already running OPA for infrastructure |
| [OpenFGA](https://openfga.dev/) (CNCF incubating since [Nov 2025](https://www.cncf.io/blog/2025/11/11/openfga-becomes-a-cncf-incubating-project/)), Zanzibar-style ReBAC | Relationships ("viewer of folder X implies viewer of every document in it") | Free; separate service and datastore; you must keep relationship tuples in sync with your tables | `ListObjects` returns ids (capped, default 1,000) | Deep sharing hierarchies (folders, orgs, projects) like Google Drive |

**Recommendation: use this module.** It costs nothing, adds no service to run, and answers list
queries in SQL, which is where most access-control leaks happen. Move to Cerbos when several
services must share one policy set or non-developers own the policies; to OpenFGA when sharing is
inherited through deep hierarchies. Both are free to self-host. The module's `Decision` object and
`whereAccessible()` scope are the seams to swap behind: replace the PDP call with a call to the Cerbos
PDP and the compiled SQL with Cerbos' query plan, and controllers do not change.

## 3. Design

### Architecture (NIST SP 800-162 vocabulary)

```
 Controller / Blade / Inertia                  (PEP: policy enforcement point)
   Gate::authorize('update', $doc), @can, $user->can(), can: middleware
   Document::query()->whereAccessible($user, 'view')
        │                                   │
        ▼                                   ▼
 Gate::before ─► GateHook ─► PolicyDecisionPoint (PDP)    AccessQueryFilter (same rules as SQL)
                                 │   uses
                                 ├─ PolicyRepository  (PAP: config/abac.php + access_policies, cached)
                                 ├─ AclRepository     (access_control_entries, per request)
                                 ├─ Subject / resource / environment attributes (PIP)
                                 └─ DecisionLogger, AuditTrail
```

### Decision order

For a subject, action and record:

| Step | Check | Result if it matches | Why here |
|---|---|---|---|
| 0 | Not logged in | deny `unauthenticated` | |
| 1 | **Tenant guard**: subject tenant ≠ record tenant, or either has no tenant | deny `tenant_mismatch` | A hard wall. No ACL row or policy can cross it, even one written to the DB by a bug. Null never equals null, so a tenant-less admin cannot reach tenant-less records. Single-tenant apps set `abac.tenancy.enabled = false` (`ABAC_TENANCY=false`) |
| 2 | **ACL deny** for this user, one of their roles or groups | deny `acl_deny` | Someone deliberately blocked this person on this record (conflict of interest, legal hold) |
| 3 | A policy is **malformed** | deny `policy_error` | Fail closed: a broken rule must not silently allow |
| 4 | **ABAC deny** policy matches | deny `policy_deny` | Mandatory organisation rules beat discretionary sharing: a user must not be able to share a secret file with an uncleared colleague |
| 5 | **ACL allow** | allow `acl_allow` | The record was shared with this person |
| 6 | **ABAC allow** policy matches | allow `policy_allow` | Owner, role, department ... rules |
| 7 | nothing matched | deny `default_deny` | Default deny |

In XACML terms (OASIS XACML 3.0 core, appendix C) this is the **deny-overrides** combining algorithm
with a deny-biased enforcement point: any deny, or any error (XACML's "Indeterminate"), wins; no
applicable permit means deny (like `deny-unless-permit`). XACML's other algorithms
(`permit-overrides`, `first-applicable`, `only-one-applicable`) were rejected: each lets a single
allow, or rule order, override a mandatory deny, which is exactly the misconfiguration that causes
breaches. Policy `priority` therefore only orders evaluation and the `matched` list; it never lets
an allow beat a deny. Steps 2 and 4 can be swapped without changing any outcome (both deny); ACL deny
goes first so the reason names the most specific rule.

Every decision returns `Decision { allowed, reason, matched }`, where `matched` lists rule ids such
as `acl:42` or `policy:clearance-required@v3`, so a denial can be explained and an audit row tells
you which version of which rule decided.

### Lists use the same rules

`Document::query()->whereAccessible($user, 'view')` adds one WHERE clause:

```
tenant_id = :subject_tenant
AND NOT (<each deny policy, compiled>)
AND NOT EXISTS (ACL deny row for this user/role/group, this permission, not expired)
AND (EXISTS (ACL allow row ...) OR <each allow policy, compiled>)
```

Subject, environment and action attributes are known when the query is built, so they become
constants; resource attributes become columns (partial evaluation, the same idea as OPA's and
Cerbos' query plans). The result: one query, correct pagination totals, no N+1, no "fetch 100 rows
then hide 30". A test (`agrees with the PDP row by row`) checks on a randomised data set that the
SQL and the PHP decision pick exactly the same rows for every user and action. A condition that
cannot be expressed in SQL (for example `ip_in` on a column) throws `UnsupportedQueryCondition`
instead of guessing.

### Caching and invalidation

- Database policies are cached in the Laravel cache (`abac.cache.ttl`, default 300 s) and in memory
  for the request. Saving or deleting an `AccessPolicy` forgets both. With several app servers, use
  a shared cache store (redis or database), or the TTL is your worst-case delay.
- ACL entries are never cached across requests: one query per record (or one per list via
  `preload()`), memoised for the request only.
- Decisions are memoised per request (subject, action, record). Any policy, ACL, group or membership
  change flushes the memo, so a revoke takes effect within the same request (ASVS 8.3.2).
- Services are bound `scoped`, so Octane workers and queue jobs start clean.

### Audit

- `access_audit_logs`: every create/update/delete of a policy, ACL entry, group and membership, with
  actor, tenant, reason, IP, and before/after values. `tenant_id` (indexed) is the target's tenant,
  else the actor's, so a tenant admin's audit screen can filter to their own tenant;
  `AuditTrail::record()` takes an explicit tenant as its sixth argument. Append-only: the models refuse update/delete, and on
  PostgreSQL a trigger refuses UPDATE, DELETE and TRUNCATE.
- `access_decision_logs`: access decisions, with the record's tenant (indexed). Denials sampled at `sample_deny` (default 1.0), allows at
  `sample_allow` (default 0.0); denials on sensitive records (classification in
  `sensitive_classifications`) are always written. UI ability probes (`Abilities`) are not logged.
  Set `driver` to `log` to send them to a log channel and on to your SIEM instead.
- Reasons: wrap admin changes in `app(AuditTrail::class)->as($admin, 'SEC-123 offboarding', fn () => ...)`.
  `abac.audit.require_reason = true` refuses any change without one.

### Data model

```mermaid
erDiagram
    users ||--o{ access_group_user : "member of"
    access_groups ||--o{ access_group_user : has
    users {
        bigint id PK
        bigint tenant_id "subject.tenant_id"
        string department "subject.department"
        smallint clearance "subject.clearance"
    }
    access_groups {
        bigint id PK
        bigint tenant_id
        string kind "role | group"
        string slug "ACL principal id"
    }
    access_group_user {
        bigint access_group_id FK
        bigint user_id FK
    }
    access_policies {
        bigint id PK
        string key UK
        string effect "allow | deny"
        json actions "['view'] or ['*']"
        string resource_type "'document' or '*'"
        json condition "DSL, never code"
        int priority
        bool enabled
        int version "bumped on change"
        bigint tenant_id "null = all tenants"
    }
    access_control_entries {
        bigint id PK
        bigint tenant_id
        string resource_type "morph alias"
        string resource_id
        string principal_type "user | role | group"
        string principal_id "user id or slug"
        int permissions "bitmask: view=1 update=2 delete=4 share=8 comment=16"
        string effect "allow | deny"
        timestamp expires_at
        string granted_by
        text reason
    }
    access_audit_logs {
        bigint id PK
        string actor_id
        string tenant_id "target's, else actor's"
        string event "policy.updated, acl.granted ..."
        json before
        json after
        text reason
    }
    access_decision_logs {
        bigint id PK
        string user_id
        string tenant_id
        string action
        string resource_type
        string resource_id
        bool allowed
        string reason
        json matched
    }
    documents ||--o{ access_control_entries : "resource_type + resource_id"
    users ||--o{ access_control_entries : "principal_type = user"
    access_groups ||--o{ access_control_entries : "principal_type = role/group (slug)"
```

`documents` stands for any protected table; it needs a tenant column and usually an owner column.

## 4. Writing policies

### Where they live

- `config/abac.php` → `policies`: rules that ship with the code, reviewed in PRs. Default: owners have
  full access to their own records; tenant admins (`admin` role) have full access inside their tenant
  **to the resource types listed in that policy, none by default** (`'resource_type' => []`). Add each
  type when you decide admins should manage it, e.g. `['document', 'invoice']`.
- `access_policies` table: rules changed at runtime by an admin screen. Validated on save, versioned,
  audited.
- Both are checked by `php artisan abac:validate` (run it in CI).
- `resource_type` is `'*'`, one type, or (in config) a list of types. **Avoid `'*'` on allow
  policies**: it silently covers every resource type added later, including pseudo-resources such
  as an admin area, so a new feature ships already open to whoever that allow names. `'*'` is fine
  for deny policies (a new type is then closed, not open). `abac:validate` warns about every allow on
  `'*'`; a config policy you have reviewed can carry `'wildcard_type_reviewed' => true` to silence the
  warning (the stock owner rule does: it only matches when `resource.owner_id` equals the subject).

### The condition language

A condition is JSON, evaluated by a small interpreter. It is never PHP, never `eval`, never a
string of code. Anything malformed is rejected on save and denied at runtime.

| Form | Meaning |
|---|---|
| `true` / `false` | always / never |
| `{"all": [c1, c2]}` / `{"any": [...]}` / `{"not": c}` | and / or / not |
| `{"eq": [a, b]}`, `ne` | equal / not equal. Null never equals anything, not even null, here and in `in`, `contains`, ordering and the tenant guard; `ne` is simply "not eq" |
| `{"in": [a, [x, y]]}`, `not_in` | a is one of the list |
| `gt`, `gte`, `lt`, `lte` | numbers with numbers, strings with strings (times "09:30", datetimes "2026-11-22 09:30:00") |
| `{"between": [a, low, high]}` | inclusive |
| `{"contains": [list_or_text, item]}` | e.g. roles contain "admin" |
| `{"exists": [a]}` | attribute is set |
| `{"is_null": [a]}` | attribute is not set: the only way to match "no owner", "no department" |
| `{"ip_in": [{"attr": "env.ip"}, ["10.0.0.0/8"]]}` | IP in CIDR ranges (not usable in list queries) |
| `{"attr": "subject.department"}` | an attribute reference, roots `subject`, `resource`, `env`, `action` |

No type juggling: `"abc"` is not `0`, `"05"` is not `5`; the only allowance is an integer id against
its digit string. Limits: 12 levels deep, 200 nodes. Attributes must be in `abac.attributes`.

Attributes available by default:
- `subject`: `id`, `tenant_id`, `department`, `clearance`, `roles` (role slugs), `groups` (group slugs);
  add more by overriding `extraAccessAttributes()` on User and listing them in `abac.attributes.subject`.
- `resource`: whatever the model maps in `accessAttributeColumns()` (columns only, so the SQL filter
  can use them), plus `type`.
- `env`: `now`, `time`, `weekday` (1 = Monday), `ip`, `mfa_level` (0-3, from the session key your 2FA
  code sets), `channel` (`web` / `console`).

### Worked example: from business rule to policy

Business rule: *"Finance staff may approve invoices under 10,000 in their own department, only during
office hours, only after two-factor login. Nobody approves their own invoice."*

```php
[
    'key' => 'finance-approves-small-invoices',
    'effect' => 'allow', 'actions' => ['approve'], 'resource_type' => 'invoice',
    'condition' => ['all' => [
        ['contains' => [['attr' => 'subject.roles'], 'finance']],
        ['eq'  => [['attr' => 'resource.department'], ['attr' => 'subject.department']]],
        ['lt'  => [['attr' => 'resource.amount_cents'], 1_000_000]],
        ['between' => [['attr' => 'env.time'], '08:00', '18:00']],
        ['gte' => [['attr' => 'env.mfa_level'], 2]],
    ]],
],
[
    'key' => 'no-self-approval',   // a deny, so no other allow can override it
    'effect' => 'deny', 'actions' => ['approve'], 'resource_type' => 'invoice',
    'condition' => ['eq' => [['attr' => 'resource.owner_id'], ['attr' => 'subject.id']]],
    'priority' => 100,
],
```

Write the "nobody" part as a separate deny: then it holds even if someone later adds a broader allow.
For each policy write tests for the allowed case, each condition failing on its own, and the deny.

### Protecting a model

```php
class Document extends Model implements ProtectedResource
{
    use HasAccessControl;

    public function accessAttributeColumns(): array
    {
        return ['id' => 'id', 'owner_id' => 'user_id', 'tenant_id' => 'tenant_id',
                'classification' => 'classification', 'status' => 'status'];
    }
}

// Controller
public function index(Request $request, Abilities $abilities)
{
    $docs = Document::query()->whereAccessible($request->user(), 'view')->latest()->paginate(20);
    $can = $abilities->forMany($request->user(), $docs->items(), ['update', 'delete', 'share']);

    return Inertia::render('Documents/Index', [
        'documents' => $docs->through(fn ($d) => [...$d->only('id', 'title'), 'can' => $can[$d->id]]),
    ]);
}

public function update(UpdateDocumentRequest $request, Document $document)
{
    Gate::authorize('update', $document);   // 404 if not allowed (abac.gate.deny_as_not_found)
    $document->update($request->validated());
    ...
}

// Create: type-level check with the attributes the new record will have
Gate::authorize('create', [Document::class, ['classification' => $request->input('classification')]]);

// Sharing
app(AccessControl::class)->grant($document, 'user', $bob->id, ['view', 'comment'],
    actor: $request->user(), reason: 'review', expiresAt: now()->addWeek());
```

`Gate::authorize`, `$this->authorize()`, `$user->can()`, `@can`, `can:` route middleware and
`Gate::allows()` all reach the engine. In `HandleInertiaRequests::share()`, share only global
abilities (e.g. `'can' => ['createDocument' => $user?->can('create', Document::class)]`); pass
per-record abilities with the page props as above. The React UI uses them to hide buttons; the server
checks again on every request.

## 5. Standards mapping

ASVS 5.0.0 chapter V8 (Authorization) and related requirements. Levels from the official 5.0.0 data.

| ASVS 5.0 | Level | Requirement (short) | How this module meets it | Evidence |
|---|---|---|---|---|
| V8.1.1 | 1 | Document function- and data-level rules | Policies in config/DB with descriptions; SPEC permissions table | `config/abac.php`, SPEC |
| V8.1.2 | 2 | Document field-level rules | Not automated: list field rules in SPEC; enforce in API Resources with `$user->can()` | your SPEC + tests |
| V8.1.3 / V8.1.4 | 3 | Document environmental attributes and how they are used | `abac.attributes.env` catalogue; section 4 | this page |
| V8.2.1 | 1 | Function-level access needs explicit permission | Default deny; arch test that every controller action authorizes | `AuthorizationArchTest` |
| V8.2.2 | 1 | Data-level access (IDOR/BOLA) | Per-record decision, `whereAccessible()` for lists, 404 on deny | `IdorAndTenantTest`, `PolicyAndListingTest` |
| V8.2.3 | 2 | Field-level access (BOPLA) | Not automated (see V8.1.2); keep `owner_id`/`tenant_id` out of `$fillable` (V15.3.3) | your tests |
| V8.2.4 | 3 | Adaptive controls from environment attributes | `env.time`, `env.ip`, `env.mfa_level` in policies | MFA test |
| V8.3.1 | 1 | Enforce at a trusted service layer | Server-side PDP; UI abilities are hints only | design |
| V8.3.2 | 3 | Changes apply immediately | Cache flush on every change, ACL not cached across requests | `CacheAndAuditTest` |
| V8.3.3 | 3 | Decide on the originating subject, not an intermediary | Pass the user to jobs and check as them (see threats) | your jobs |
| V8.4.1 | 2 | Cross-tenant controls | Tenant guard before every rule, in PHP and SQL; optional RLS | tenant tests, `tests/Pgsql` |
| V8.4.2 | 3 | Layered admin interface security | Out of scope; see admin UI notes | |
| V16.3.2 | 2 | Log failed authorization (L3: all decisions) | `access_decision_logs`; set `sample_allow = 1.0` for L3 | `CacheAndAuditTest` |
| V16.2.1 | 2 | Log metadata: when, where, who, what | user, tenant, action, resource, reason, matched rules, IP, time | migration |
| V16.4.2 | 2 | Logs protected from modification | Append-only models + Postgres triggers | `tests/Pgsql` |
| V15.3.5 | 2 | Strict types and comparisons | DSL never juggles types | `ConditionEvaluatorTest` |
| V2.3.5 | 3 | Multi-user approval for high-value flows | Suggested for policy changes (admin UI) | process |

NIST:
- **SP 800-162** (*Guide to ABAC Definition and Considerations*, 2014, updates Feb 2019): the
  subject/object/environment/policy model and the PEP/PDP/PIP/PAP split used above; its advice to
  govern attributes (who sets each attribute and how trustworthy it is) is why attributes are a
  declared catalogue and why `tenant_id`, `clearance` and roles are never mass-assignable.
- **SP 800-178** (*A Comparison of ABAC Standards for Data Service Applications: XACML and NGAC*,
  Oct 2016): the trade-offs behind combining algorithms (XACML) and relationship/assignment-based
  models (NGAC, the ancestor of ReBAC tools like OpenFGA). The module takes XACML's deny-overrides and
  NGAC's idea of explicit assignments (ACL entries, group membership) without either standard's
  full machinery.

OWASP Authorization Cheat Sheet recommendations and where they land: *Enforce least privileges*
(no grant beyond your own permissions, expiry), *Deny by default* (step 7), *Validate the
permissions on every request* (arch test, no cross-request decision cache), *Prefer attribute and
relationship based access control over RBAC* (this module), *Ensure lookup IDs are not accessible
even when guessed* (404 + IDOR tests), *Verify that authorization checks are performed in the right
location* (server-side, list queries), *Exit safely when authorization checks fail* (fail closed on
errors), *Implement appropriate logging*, *Create unit and integration test cases for authorization
logic* (the module's tests and the patterns below).

## 6. Threat model notes

| Threat | Example | Mitigation in the module | What you still must do |
|---|---|---|---|
| IDOR / BOLA | Change `/documents/41` to `/documents/42` | Every Gate check goes through the PDP; denial is a 404 | Authorize in every action (arch test enforces a call exists, not that it is the right one) |
| List leak | Index shows other people's rows, or totals reveal them | `whereAccessible()` filters in SQL | Use it for every list, search, export, count, autocomplete |
| Cross-tenant access | Admin of tenant A opens tenant B record | Tenant guard first; ACL rows and policies cannot override it; optional RLS | Never let users set `tenant_id`; scope uniqueness rules per tenant |
| Privilege escalation via sharing | Bob (view+share) grants himself or Carol delete | Delegation requires `share` and only permissions the actor holds | Don't call `grant()` with `actor: null` from user-facing code |
| Lock-out via deny | A sharer adds a deny entry on the owner | Refused for delegated grants | |
| Privilege escalation via attributes | Mass-assigning `role`, `clearance`, `tenant_id`, `owner_id` | The test fixture keeps them out of `$fillable` | Keep them out of `$fillable`/`validated()`; audit who changes them |
| Super-admin bypass | `Gate::before(fn ($u) => $u->isAdmin() ? true : null)` added later | Engine's hook returns a final answer for protected models | Don't add bypasses; grant admins via an allow policy so deny rules (clearance, legal hold) still apply |
| Confused deputy | A queued export job runs "as system" and exports everything | `channel = console` attribute; `AuditTrail` actor | Pass the requesting user's id into the job, reload the user, check as them (ASVS 8.3.3) |
| Wildcard resource type | An allow on `resource_type: '*'` written for documents also opens every type added later | Stock admin policy lists types (none by default); `abac:validate` warns on wildcard allows | Use `'*'` only on denies; list types on allows |
| Null matching null | A tenant-less admin "matches" tenant-less records; an unset owner "matches" an unset subject id | Null never equals null in the evaluator, the SQL compiler and the tenant guard; explicit `is_null` | Single-tenant apps turn tenancy off instead of leaving tenants null |
| Policy misconfiguration | Typo in an attribute name makes a deny never match; `actions: ['*']` allow | Attribute catalogue, validation on save and in CI, deny-overrides, default deny, versioned audit | Review `*` allows; write a test per policy; two-person approval for allow-widening or deny-removing changes |
| Broken policy | Bad JSON in the DB | Fails closed for that resource type/action (`policy_error`) | Monitor `policy_error` in decision logs |
| Stale decisions | Revoked user keeps access | Flush on change; ACL never cached across requests | Shared cache store across servers |
| Expensive conditions (DoS) | Huge nested condition | Depth 12 / 200 nodes limits | |
| Client-side enforcement | Hiding the button only | Abilities are hints; server re-checks | |
| Log tampering | Deleting audit rows | Append-only models and triggers | Ship logs to a separate system (ASVS 16.4.3) |
| Time-of-check/time-of-use | Decide, then the record changes before the write | | Do check and write in one transaction; re-check inside it for money or approvals |

Not covered: field-level authorization (decide in API Resources / form requests), rate limiting,
authentication strength itself (the module only reads `mfa_level`), inherited sharing through deep
hierarchies (use OpenFGA if you need it).

### PostgreSQL / Supabase notes

- Keep Laravel's tables in a private schema (for example `app`, via `search_path`) that is not in
  Supabase's exposed schemas, so the Data API cannot reach them at all. Then RLS is defence in depth
  against your own bugs, not the front door.
- The optional RLS mirror (`..._000004_create_access_rls_mirror.php`, off by default) adds a
  restrictive tenant policy to listed tables and, in `tenant_acl` mode, owner-or-ACL row policies. It
  does **not** mirror ABAC policies, so use `tenant_acl` only on tables where no allow policy grants
  more than owner/ACL access; `tenant` mode is always safe.
- RLS is ignored for superusers and roles with `BYPASSRLS`. Check:
  `select rolname, rolsuper, rolbypassrls from pg_roles where rolname = current_user;`
  Connect Laravel as a dedicated role without those. The migration uses `FORCE ROW LEVEL SECURITY`
  so the table owner is covered too.
- `SetDatabaseAccessContext` sets `app.user_id`, `app.tenant_id`, `app.roles`, `app.groups` per
  request and clears them after. With Supabase's transaction pooler (port 6543) session settings can
  leak between clients: use the session pooler or direct connection (port 5432), or wrap work in a
  transaction with `set_config(..., true)`.
- Queue workers and the console have no request context, so RLS shows them nothing. Give them their
  own role (and a reviewed reason), or set the context for the user a job acts for.
- Verified locally on PostgreSQL 16 with a non-superuser owner role and a private schema
  (`tests/Pgsql`); not verified against a hosted Supabase project.

## 7. Admin UI suggestions

- **Policies**: list with key, effect, actions, type, enabled, version, last changed by/why. Edit with
  a structured condition builder (attribute dropdowns from `abac.attributes`, operator dropdowns), not
  a raw JSON box. Show validation errors from `ConditionValidator` live. Require a reason. Show a diff
  before saving. Optional: two-person approval for changes that widen an allow or disable a deny.
- **Explain**: "Why can't Bob open INV-42?" runs the PDP and shows `reason` and `matched` rules.
  For "what if" questions pass environment overrides to the non-logging check:
  `$pdp->check($bob, 'view', $invoice, [], ['mfa_level' => 2, 'time' => '22:00'])`. Overridden
  decisions are never memoised, so they cannot leak into enforcement in the same request.
  "Who can see INV-42?" runs `effectivePermissions()` for the tenant's users. Both are read-only and
  admin-only.
- **Dry run**: before enabling a policy, show how many records each role would gain or lose access to
  (run `whereAccessible()->count()` with and without it in a rolled-back transaction).
- **Sharing panel** on a record: `AccessControl::entriesFor()` as "Shared with" rows (principal,
  permissions, expires, granted by, reason), an add form (people/role/group picker limited to the
  tenant, permission checkboxes limited to what the current user holds, expiry presets), and revoke.
- **Groups and roles**: membership screens through `addMember()`/`removeMember()`; offboarding as one
  action that removes memberships and user ACL entries, with a reason.
- **Audit**: filterable views of `access_audit_logs` and denied `access_decision_logs`, export for
  reviews. No edit or delete buttons.
- Protect all of it with its own policy (`resource_type` for the admin area, MFA required) and
  consider separate admin hosts/networks for ASVS 8.4.2.

## 8. Acceptance-criteria pattern for SPEC.md

Paste into a feature's SPEC (Permissions table + ACs) and replace the words in CAPS:

```markdown
### Access control (ASVS 5.0: V8.2.1, V8.2.2, V8.4.1, V16.3.2)

| Who | view | create | update | delete | share | Rule (policy key / ACL) |
|---|---|---|---|---|---|---|
| Owner | yes | yes | yes | yes | yes | owner-full-access |
| Shared with (user/role/group) | per grant | no | per grant | per grant | per grant | ACL |
| ROLE in same tenant | ... | ... | ... | ... | ... | POLICY-KEY |
| Anyone in another tenant | no | no | no | no | no | tenant guard |
| Guest | no | no | no | no | no | default deny |

- AC-n: IF a user requests a RESOURCE they may not view (another user's, another tenant's, or
  non-existent) THEN THE SYSTEM SHALL respond 404 and SHALL NOT reveal any of its fields.
- AC-n: WHEN a user lists RESOURCES THE SYSTEM SHALL return only records they may view, and the
  total count SHALL count only those.
- AC-n: IF a user without update permission submits an update to a RESOURCE THEN THE SYSTEM SHALL
  respond 404 and leave the record unchanged.
- AC-n: WHEN an owner shares a RESOURCE with a user in the same tenant THE SYSTEM SHALL let that user
  perform exactly the granted actions, until the expiry if one is set.
- AC-n: IF an owner revokes a share THEN THE SYSTEM SHALL refuse the next request by that user.
- AC-n: IF a user tries to share a RESOURCE with someone in another tenant, or to grant a permission
  they do not hold THEN THE SYSTEM SHALL refuse and record nothing.
- AC-n: WHILE DENY-CONDITION holds (e.g. clearance below the record's) THE SYSTEM SHALL deny ACTIONS
  on the RESOURCE even to its owner and to users it was shared with.
- AC-n: WHEN an access request is denied THE SYSTEM SHALL write a decision log entry with user,
  action, record, reason and time.
```

Each AC becomes a Pest test with the AC id in its name; the module's feature tests are templates for
them.

## 9. Prompts for Claude Code

Paste these as they are; replace CAPS. Each ends with the checks that make "done" mean something.

**Install the module**
```
Install the kit module at KIT_PATH/modules/abac-acl into this app, following its INSTALL.md exactly:
copy the files, register App\Authorization\AbacServiceProvider, make App\Models\User implement
AccessSubject with the ActsAsAccessSubject trait. Before running migrations, show me the four
migrations and wait for my OK; tell me if users already has tenant_id/department/clearance.
Do not add tenant_id, clearance or department to the User fillable list.
Then run: php artisan abac:validate, vendor/bin/pest, vendor/bin/phpstan analyse, vendor/bin/pint --test.
If AuthorizationArchTest fails, list the controller actions it names and propose a fix for each;
do not add them to the allowlist without asking me.
```

**Add a protected resource**
```
Make MODEL a protected resource using the abac-acl module (docs/ACCESS-CONTROL.md section 4).
- Implement ProtectedResource with HasAccessControl; map ATTRIBUTES in accessAttributeColumns();
  add a morph alias 'ALIAS'; keep owner/tenant columns out of $fillable and set them server-side.
- Every controller action: Gate::authorize(ACTION, $model) or whereAccessible() for lists; Inertia
  props get per-record abilities via Abilities::forMany().
- Tests first (they must fail before the code exists): guest 401, other user 404 on show/update/
  delete (IDOR), other tenant 404, list returns only accessible rows with the right total,
  owner allowed. Use tests/Feature/Abac/IdorAndTenantTest.php as the pattern.
Plan first and show me the plan.
```

**Write a policy from a business rule**
```
Business rule: "RULE IN PLAIN WORDS".
Translate it into abac-acl policies (docs/ACCESS-CONTROL.md section 4). Rules:
- Use only attributes in config abac.attributes; if you need a new one, say which, where its
  value comes from and who can change it, and wait for my OK.
- Put every "never / nobody / except" part in a separate deny policy.
- Show me the policy JSON and a truth table (rows = example users and records, columns = actions)
  before writing code.
- Then write Pest tests: one allowed case, one case per condition failing on its own, the deny
  overriding an owner and an ACL share, and whereAccessible() returning the same rows as the Gate.
- Run php artisan abac:validate and the tests.
```

**Review access control**
```
Review this branch for broken access control. Use the security-reviewer agent if available.
Check, and cite file:line for each finding:
1. Every route/controller action authorizes (Gate::authorize/can middleware/whereAccessible); every
   list, search, export, count and autocomplete uses whereAccessible().
2. No model with owner/tenant/role/clearance columns accepts them from request input.
3. No Gate::before bypass, no policy method duplicating engine rules, no grant() with actor: null
   in user-facing code, no raw DB queries on protected tables without the tenant filter.
4. New policies: attributes exist, deny parts are deny policies, no unexplained '*'.
5. Jobs and commands acting for a user check as that user.
6. Tests exist for IDOR (404), other tenant, list leak, revoke, and each new policy.
Report as a table: ASVS 5.0 id, finding, severity, fix. Do not change code in this pass.
```

**Add an ACL sharing UI**
```
Add a "Share" panel to the MODEL show page (React + Inertia) using App\Authorization\AccessControl.
- Server: routes for list/grant/revoke, each authorized with 'share' on the record; grant() and
  revoke() always pass actor: $request->user() and a reason; validate principal type, permissions
  (only from config abac.acl.permissions) and an optional future expiry.
- Props: entriesFor() rows (principal name, permissions, expires, granted by) and the current user's
  effectivePermissions() so the form only offers permissions they hold.
- Principal picker searches users/roles/groups in the current tenant only.
- Tests first: owner can share and revoke; a viewer without share gets 404/403; sharing with
  another tenant is refused; granting a permission you lack is refused; revoke takes effect on the
  next request; an expired share stops working; audit rows have actor and reason.
Plan first; show me the routes and the props shape before writing components.
```

## Sources

- NIST SP 800-162, Guide to Attribute Based Access Control (ABAC) Definition and Considerations:
  https://nvlpubs.nist.gov/nistpubs/specialpublications/NIST.SP.800-162.pdf ,
  https://www.nist.gov/publications/guide-attribute-based-access-control-abac-definition-and-considerations-1
- NIST SP 800-178, A Comparison of ABAC Standards for Data Service Applications (XACML and NGAC):
  https://csrc.nist.gov/pubs/sp/800/178/final , https://nvlpubs.nist.gov/nistpubs/SpecialPublications/NIST.SP.800-178.pdf
- OASIS XACML 3.0 core (combining algorithms, Indeterminate): https://docs.oasis-open.org/xacml/3.0/xacml-3.0-core-spec-en.html
- OWASP ASVS 5.0.0 (V8 Authorization, V16 Logging): https://github.com/OWASP/ASVS
- OWASP Authorization Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html
- OWASP Top 10:2025 A01 Broken Access Control: https://owasp.org/Top10/2025/A01_2025-Broken_Access_Control/index.html
- spatie/laravel-permission: https://spatie.be/docs/laravel-permission/v6/introduction , https://packagist.org/packages/spatie/laravel-permission
- casbin/laravel-authz: https://packagist.org/packages/casbin/laravel-authz , https://github.com/php-casbin/php-casbin
- Cerbos open source vs paid: https://cerbos.dev/blog/open-source-vs-paid-cerbos ; Cerbos vs OpenFGA (query plan, ListObjects): https://www.cerbos.dev/cerbos-vs-openfga
- OPA data filtering / partial evaluation: https://www.openpolicyagent.org/docs/filtering/partial-evaluation
- OpenFGA CNCF incubation: https://www.cncf.io/blog/2025/11/11/openfga-becomes-a-cncf-incubating-project/

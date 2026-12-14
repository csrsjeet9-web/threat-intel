# TASKS 001: Threat Intelligence Live Updates, core release

Spec: ./SPEC.md   Design: ./DESIGN.md   Threats: ./THREATS.md   Status: Approved (2026-12-13)   <!-- Draft -> Approved -->
Rules: one task = one vertical slice = one prompt = tests first = one commit. Keep the gate green after each task.
Every task lists the acceptance tests that must exist and pass before it is done. `/clear` between tasks.

This is the stage 3 task list that MASTER-PROMPT S3 calls `docs/TASKS.md` (BRIEF §7: kit paths). It adds
no requirement: every task traces to a SPEC AC (TI sub-ID), a DESIGN section, a THREATS.md mitigation or
a risk-register treatment. Order: MASTER §8 build order, Phase A, then B, then C.
The owner's answers to the stage 3 questions (2026-12-13) are applied below and listed under
**Stage 3 decisions**; DESIGN.md §12 records where they change the design (ADR-0011, ADR-0012).
E0 (module-ready, approved 2026-12-13): T01 and T02 extended, T02a and T03a added (suffixes, no
renumbering), T03 also guards module migrations; DESIGN.md §13, ADR-0013.

## Conventions for every task
- **Size:** under ~300 changed lines. If a task grows past that while implementing, stop and split it (`T22a`, `T22b`).
- **Tests first:** write the listed Pest tests, show them failing, then implement (MASTER-PROMPT S4).
  Test names start with the TI sub-ID (or threat ID) exactly as DESIGN §7 names them.
- **Done checks (every task):** `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` (level 8, no new
  baseline entries), `vendor/bin/pest` all green; VERIFY.md line for each TI ID covered; one commit.
  Only extra checks are listed per task.
- **Fixtures:** real samples only, under `tests/Fixtures/<source>/`, captured by a one-off fetch command
  **the owner runs** before the task starts (Claude gives the command, never invents payload fields).
  Each connector gets `valid.*` (trimmed real sample), `malformed.*` (the real sample with a required
  field removed or a count broken) and an oversize payload generated inside the test, not committed.
  Connector tests call `Http::preventStrayRequests()`.
- **Connector tasks** also follow the MASTER-PROMPT S4 connector rules: `config/sources.php` entry with
  `min_interval`, allowed hosts, licence (commercial, redistribution, attribution text), default TLP and
  Admiralty grade; cursor/ETag; newer-wins upsert; tests for normal, duplicate, older-update, malformed
  and oversize payloads. Each connector test file holds `TI-10.1 normalises the <key> fixture`,
  `TI-10.1 ... rejects the malformed fixture`, `TI-10.1 ... rejects the oversize fixture`, plus
  `TI-02.2` (duplicate) and `TI-03.1` (older update) cases for that source.
- **Check command (R-12):** where a task says "check command first", the owner runs the one-off fetch
  (URL, rate limit, robots.txt or terms as stated) and pastes the result before the task starts.
  Nothing is built on an unverified endpoint.
- **Library install tasks:** propose the package, show it exists on Packagist/npm, that its current
  release supports PHP 8.4 (or our Node), and `composer audit` / `npm audit` show no open advisory for
  it; install only after the owner approves (BRIEF §6, CLAUDE.md). Composer through
  `php C:/Users/User/bin/composer.phar` (CLAUDE.local.md), then check `composer.json` for the constraint.
- **Migrations:** DESIGN §3 groups tables into one migration per area; to keep tasks small, each task
  creates its own tables in its own migration (still additive, TI-54). Postgres-only DDL branches on
  `DB::getDriverName()` (DESIGN §1.7) and is tested in `tests/Pgsql` (needs the SB prompts).
- **Every model task:** `#[Fillable]` without `tenant_id`, `tlp`, `user_id`, `source_id` (001-T12);
  item models implement `ProtectedResource` with `HasAccessControl`, map `tlp` to `classification`
  (ADR-0005) and register their morph alias (ADR-0007); factories have one state per TLP.
- **Tables that reference `vulnerabilities`** (KEV, metrics, exploits, alerts, triage) extend the alias
  merge of T16 in the same task, with a `TI-03.2` case in `AliasMergeTest`.
- **Parallel:** tasks marked ∥ depend only on the tasks they name and can run in any order after them.

## Before the first task: set-up prompts
- **G prompts (GitHub, docs/kit/PROMPTS.md G1-G10):** there is no `origin` remote yet. MASTER-PROMPT says
  run G1-G10 before stage 4. Needed at the latest before: T10 (adds `abac:validate` to `ci.yml`), T86
  (TI-55: CI runs the whole suite), and before any push. G4 replaces the placeholder contact details in
  `SECURITY.md` and `public/.well-known/security.txt` (see docs/release/RELEASE-CHECKLIST.md).
- **SB prompts (Supabase, SB1-SB5, plus "Also enable pg_trgm and pg_partman; Redis is separate from
  Supabase (Horizon + Reverb)"):** MASTER-PROMPT says before stage 4. The default suite stays on SQLite
  in memory; these tasks have a `tests/Pgsql` part that needs SB2-SB3 done first:
  T06 (partitioned `raw_items`), T09 (`pg_trgm` and full-text indexes on `vulnerabilities.title`),
  T69 (triage partial unique index on pgsql), T70 (`inet`/`cidr`, GiST, partitioned
  `indicator_sightings`), T75 (`partitions:ensure` and the `pg_partman` check).

---

## Phase A (MVP): skeleton, Tier 1 vulnerability connectors, scoring, assets, live dashboard, email alerts

### A1. Core contracts and module rules
- [ ] **T01 Core contracts and domain events** - Phase A - ACs: TI-51, TI-50
  - Files: `app/Core/Contracts/{SourceConnector,Enricher,Scorer,Matcher,Notifier,Exporter,Importer,DashboardWidget}.php` (each with `VERSION`), `app/Core/Events/{ItemPublished,ItemRescored,AlertRaised,TriageChanged,AssetChanged,FindingOpened,FindingClosed}.php` (plain events here; broadcasting is added in T44), `app/Core/Sources/{Cursor,RawBatch,RawPayload,Licence}.php`, `tests/Unit/ArchTest.php`
  - Tests first: `tests/Unit/ArchTest.php`: `TI-51 contracts and events exist and declare VERSION`, `TI-51 events declare VERSION and contracts follow MAJOR.MINOR` (DESIGN §13.5), `TI-50 modules depend only on core contracts and events` (the DESIGN §13.4 allowlist, over `App\Modules` and `Tests\Support\Modules`; the dummy module of T02 makes it bite before a real module exists), `connectors do not use the Http facade` (DESIGN §3 arch rule)
  - Fixtures: none. Depends on: none.
  - E0 (DESIGN §13, ADR-0013): contract method shapes are in §13.5; record the final signatures there in this task.
- [ ] **T02 Module service provider and flags** - Phase A - ACs: TI-52 (depends on T01)
  - Files: `app/Core/Modules/{ModuleServiceProvider,ModuleRegistry}.php` (DESIGN §13.1-13.2: always load migrations, config and ABAC; register routes, Livewire, Filament, schedule and channels only when the flag is on globally), `config/modules.php` (`providers` list), `app/Http/Middleware/EnsureModuleEnabled.php` (alias `module:<name>`, 404 when off for the user or tenant), `app/Features/CoreFeed.php` (Pennant flag, DESIGN §3), `config/admin-panel.php` (flag declarations), `tests/Support/Modules/Dummy/*` (test-only module: one route, one menu item, one job, one channel, one migration)
  - Tests first: `tests/Feature/Modules/FeatureFlagTest.php`: `TI-52 a disabled module registers no routes, menus, jobs or channels`, `TI-52 an enabled module registers them` (equivalence classes: on / off), `TI-52 a module switched off for a tenant answers 404 and its queued job is dropped` (state table DESIGN §13.2: global off, global on + tenant off, global on + user off, on); `... a disabled module's migrations still run` (Q3)
  - Fixtures: none.
- [ ] **T02a Module ABAC registration and simulator** - Phase A - ACs: TI-53 (depends on T02)
  - Files: `app/Core/Modules/ModuleServiceProvider.php` (merges `Policies/abac.php` into the policy repository, registers morph aliases, DESIGN §13.3), `tests/Support/Modules/Dummy/{Policies/abac.php,Models/*}` (one `ProtectedResource` with one allow and one unlisted action), `config/abac.php` (default deny unchanged)
  - Tests first: `tests/Feature/Modules/AbacRegistrationTest.php`: `TI-53 an unregistered action is denied`, `TI-53 a module's policies are merged and its resource type appears in the policy simulator`, `TI-53 the simulator explains a default deny for a module action`, `... a module policy cannot override a core deny policy` (decision table: allow only / deny only / both / neither)
  - Fixtures: none.
- [ ] **T03 Migration guard** - Phase A - ACs: TI-54 ∥ (depends on none)
  - Files: `tests/Unit/MigrationsTest.php` only
  - Tests first: `TI-54 no migration after the baseline drops or renames a column` (scans `database/migrations` after the kit baseline, and `app/Modules/*/database/migrations` (DESIGN §13.2), for `dropColumn`, `renameColumn`, `drop(`, `dropIfExists` outside `down()`)
  - Fixtures: none.
- [ ] **T03a make:ti-module generator** - Phase A - ACs: TI-50, TI-55 (MODULE.md carries ID prefix, VERIFY and CHANGELOG sections) (depends on T02a, T03)
  - Files: `app/Console/Commands/MakeTiModule.php` (`make:ti-module <Name>`, DESIGN §13.6), `stubs/ti-module/*` (provider, config, routes, policies, migrations folder, starter test); MODULE.md is read from `docs/modules/_template/MODULE.md` (the only template)
  - Tests first: `tests/Feature/Modules/MakeTiModuleTest.php` (writes into a temporary base path, cleaned after each test): `TI-50 make:ti-module creates the full skeleton`, `TI-50 the generated module passes the module arch rule and boots behind its flag, off by default`, `TI-50 the generated MODULE.md has every template section`, `TI-50 make:ti-module refuses an existing or invalid name` (equivalence classes: StudlyCase / kebab / empty / path traversal `../X` / existing)
  - Fixtures: none.
- [ ] **T04 Strict CSP and safe Markdown (ADR-0012)** - Phase A - ACs: TI-23.2 (defence in depth); R-5, 001-T2 ∥ (depends on none; must land before T38, the first page that shows feed text)
  - Files: `app/Http/Middleware/ContentSecurityPolicy.php` (per-request nonce via `Vite::useCspNonce()`; `script-src 'self' 'nonce-…'` with no `'unsafe-inline'`/`'unsafe-eval'`; `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`, `form-action 'self'`, `connect-src` with the Reverb origin from config), `bootstrap/app.php` (web group), admin panel middleware in `app/Admin/AdminPanelProvider.php`, `config/livewire.php` (`csp_safe => true`), `config/security.php` or `config/app.php` (CSP sources as config, TI-56), `app/Support/SafeMarkdown.php` (`Str::markdown` with `html_input => 'escape'`, `allow_unsafe_links => false`, http/https links only, `rel="noopener noreferrer nofollow"`)
  - Tests first: `tests/Feature/Security/ContentSecurityPolicyTest.php`: `R-5 every web page sends a CSP with a script nonce and no unsafe-inline or unsafe-eval for scripts`, `R-5 the admin panel sends the same CSP`, `R-5 Livewire and Vite script tags carry the request nonce`, `R-5 the nonce changes on every request`; `tests/Unit/Support/SafeMarkdownTest.php`: `R-5 raw HTML in Markdown is escaped` (`<script>`, `<img onerror>`, `<iframe>`), `R-5 javascript:, data: and vbscript: links are removed` (equivalence classes, upper/mixed case, entity-encoded scheme), `R-5 http and https links get rel noopener noreferrer nofollow`
  - Fixtures: none.
  - Check by hand: `composer run dev`, open the dashboard, settings and `/admin` with the browser console open: no CSP violations; record in DESIGN §12 whether Flux or Filament needed `style-src-attr 'unsafe-inline'` (ADR-0012). Every later page task repeats the console check.

### A2. Skeleton: sources, fetch runs, raw items, gateway, TLP policies, health page
- [ ] **T05 Sources, licences and fetch runs tables** - Phase A - ACs: TI-41.1, TI-56 (sources part) (depends on T01)
  - Files: migration `create_sources_tables` (`sources`, `source_licences`, `fetch_runs`, DESIGN §1.2), `app/Models/{Source,SourceLicence,FetchRun}.php` (`FetchRun` is `MassPrunable`, 180 days), factories, `config/sources.php` (empty `sources` list, `precedence`), `database/seeders/SourceSeeder.php` (syncs `config/sources.php` into `sources` + `source_licences`)
  - Tests first: `tests/Feature/Sharing/LicenceTest.php`: `TI-41.1 every configured source has a licence record` (dataset over `config/sources.php`; empty until T22, so add a config-fixture case); `tests/Feature/Ingestion/RetentionTest.php`: `001-P7 prunes fetch runs older than 180 days` (boundary: 179 / 180 / 181 days)
  - Fixtures: none.
- [ ] **T06 Raw items table** - Phase A - ACs: TI-02.1 (storage part) (depends on T05) · **SB for the pg part**
  - Files: migration `create_raw_items_table` (SQLite plain table; pgsql `PARTITION BY RANGE (fetched_at)`, no FKs into it, ADR-0004), `app/Models/RawItem.php` (`MassPrunable` 90 days on SQLite), factory, `routes/console.php` (`model:prune` daily)
  - Tests first: `RetentionTest.php`: `001-P7 prunes raw items older than 90 days`; `tests/Unit/RawItemTest.php`: `V1.5.2 payload is read as JSON, never unserialised`; `tests/Pgsql/PartitionsTest.php`: `raw_items is partitioned by month` (run on demand)
  - Fixtures: none.
- [ ] **T07 Install cboxdk/laravel-ssrf** - Phase A - library task (depends on none)
  - Check: exists on Packagist, supports PHP 8.4 and Laravel 13, `composer audit` clean, licence compatible; owner approves; install; `composer show cboxdk/laravel-ssrf`.
  - Tests first: none new (gate stays green). Files: `composer.json`, `composer.lock`, published config if any.
- [ ] **T08 OutboundHttp gateway for sources** - Phase A - ACs: TI-05.1, TI-05.2 (source part), TI-05.3, TI-05.4 (depends on T05, T07)
  - Files: `app/Core/Http/OutboundHttp.php` (HTTPS only, per-purpose host allowlist, SSRF guard on the resolved IP with the connection pinned, redirects refused, streamed size cap, timeouts, conditional headers, log redaction of auth headers and key query parameters, ADR-0009), `app/Core/Http/OutboundRefused.php` (reasons `not_https`, `host_not_allowed`, `ssrf_blocked`, `oversize`), `config/limits.php` (response size default)
  - Tests first: `tests/Feature/Ingestion/OutboundHttpTest.php`: `TI-05.1 refuses a non-https url`, `TI-05.2 refuses a host not on the source allowlist before connecting`, `TI-05.3 stops reading an oversize response and fails the run` (boundary: cap - 1, cap, cap + 1 bytes), `TI-05.4 refuses private, loopback, link-local and metadata addresses` (equivalence classes: 10/8, 172.16/12, 192.168/16, 127/8, ::1, 169.254.169.254, fd00::/8, a host that resolves to one of them = rebinding), `TI-05.4 refuses a redirect`, `TI-43.2 never logs the request's auth header or key query parameter`
  - Fixtures: none (Http::fake responses, no source payloads).
- [ ] **T09 Vulnerability tables and item columns** - Phase A - ACs: (schema for TI-03, TI-10, TI-11, TI-40.1) (depends on T05) · **SB for the pg part**
  - Files: `app/Core/Database/ItemColumns.php` (Blueprint macro for the DESIGN §1.1 shared columns + dashboard index), migration `create_vulnerability_tables` (`vulnerabilities`, `vulnerability_aliases`, `vulnerability_metrics`; pg-only `pg_trgm` GIN and `tsvector` index on `title`), `app/Models/{Vulnerability,VulnerabilityAlias,VulnerabilityMetric}.php`, factories with TLP states, morph map entry `vulnerability` (`AppServiceProvider`, `Relation::enforceMorphMap`)
  - Tests first: `tests/Unit/Models/FillableTest.php`: `001-T12 item models never mass-assign tenant_id, tlp, user_id or source_id` (dataset over item models; grows with each later model task); `tests/Pgsql/SearchIndexTest.php`: `vulnerabilities.title has trigram and full-text indexes`
  - Fixtures: none.
- [ ] **T10 TLP policies in ABAC** - Phase A - ACs: TI-40.2 (matrix), TI-53, TI-40.1 (labels) (depends on T02, T02a, T09) · **G before push** (`ci.yml` step)
  - Files: `config/abac.php` (the nine policies of DESIGN §5, `audit.sensitive_classifications = ['amber','amber_strict','red']`), `database/seeders/FeedRoleSeeder.php` (ABAC roles `viewer`, `analyst`, `intel-lead`), `app/Models/Vulnerability.php` (`classification` from `tlp`), `.github/workflows/ci.yml` (`php artisan abac:validate` step)
  - Tests first: `tests/Feature/Sharing/TlpMatrixTest.php`: dataset `TI-40.2 {role} {tlp} view/notify/export/enrich` (decision table: 4 roles incl. admin-only x 5 TLP x 4 actions, AMBER with and without an ACL grant), `TI-40.2 a denied AMBER or RED check writes a decision-log entry` (V16.3.2); `AbacRegistrationTest.php`: `TI-53 abac:validate passes with the feed policies`
  - Fixtures: none.
- [ ] **T11 RED naming guard** - Phase A - ACs: TI-40.6 (depends on T10)
  - Files: `app/Actions/GrantItemAccess.php` (wraps `AccessControl::grant`, refuses a non-intel-lead principal on RED)
  - Tests first: `tests/Feature/Sharing/RedAccessTest.php`: `TI-40.6 refuses naming a non intel lead on RED` (user and group principals), `TI-40.6 viewer and analyst never see RED` (even with an ACL grant written directly)
  - Fixtures: none.
- [ ] **T12 Scheduler: dispatch due sources** - Phase A - ACs: TI-01 (depends on T05)
  - Files: `app/Console/Commands/DispatchDueSources.php` (`sources:dispatch-due`), `app/Jobs/FetchSourceJob.php` (shell: `WithoutOverlapping(sourceId)`, queue `ingest`), `app/Core/Sources/ConnectorRegistry.php` (config key -> class, never a class name from input), `routes/console.php` (every minute)
  - Tests first: `tests/Feature/Ingestion/ScheduleTest.php`: `TI-01 dispatches a due enabled source`, `TI-01 skips a source inside its min_interval` (boundary: min_interval - 1 s, = , + 1 s), `TI-01 never dispatches a disabled source`, `001-T19 does not run two fetches of one source at once`
  - Fixtures: none. Test double: `tests/Support/FakeSourceConnector.php` (test-only payload format, not a real source).
- [ ] **T13 Fetch run and failure handling** - Phase A - ACs: TI-04.1, TI-05.3 (run part) (depends on T08, T12)
  - Files: `app/Actions/RunSourceFetch.php` (fetch through `OutboundHttp`, schema check, raw items stored only after all checks pass, run status/reason), `app/Jobs/FetchSourceJob.php`, `app/Core/Events/SourceRunFailed.php`, `app/Listeners/NotifyAdminsOfFailedRun.php` (Filament database notification + mail to admins with `sources.view`), migration `create_notifications_table`
  - Tests first: `tests/Feature/Ingestion/FailedRunTest.php`: `TI-04.1 marks the run failed on http error / timeout / schema failure and keeps earlier data` (dataset of 3), `TI-04.1 notifies admins in the panel and by email`, `001-T16 a failed run commits no raw items` (fail-closed)
  - Fixtures: none (FakeSourceConnector).
- [ ] **T14 Volume anomaly check** - Phase A - ACs: TI-04.2, TI-04.3 (depends on T13)
  - Files: `app/Core/Ingestion/VolumeCheck.php`, `app/Actions/RunSourceFetch.php`
  - Tests first: `FailedRunTest.php`: `TI-04.2 keeps earlier data when volume is 6x the median`, `TI-04.2 ... when volume is 0.1x the median` (boundary values 5x / 5.01x / 0.2x / 0.19x), `TI-04.3 skips only the volume check with less than 7 days of history` (6 d 23 h vs 7 d; schema failure still fails)
  - Fixtures: none.
- [ ] **T15 Normalise and upsert (raw first, idempotent)** - Phase A - ACs: TI-02.1, TI-02.2 (depends on T09, T13)
  - Files: `app/Jobs/NormaliseRawItemsJob.php` (queue `normalise`, one transaction per batch), `app/Actions/{NormaliseRawItems,UpsertRecord}.php`, `app/Core/Records/{Record,VulnerabilityRecord,AliasRecord,MetricRecord}.php` (`identity()`, `modifiedAt()`), `content_hash` + `field_provenance` fill
  - Tests first: `tests/Feature/Ingestion/RawThenTypedTest.php`: `TI-02.1 stores the raw payload before typed rows`, `TI-02.2 processing the same raw input twice gives the same rows`, `V2.3.3 a failure mid-batch rolls the whole batch back`
  - Fixtures: none (records built in the test).
- [ ] **T16 Newer-wins per field and alias merge** - Phase A - ACs: TI-03.1, TI-03.2 (depends on T15)
  - Files: `app/Actions/UpsertRecord.php` (DESIGN §4.1 table, `precedence` tie-break, no event on no-change), `app/Actions/MergeVulnerabilities.php` (one transaction, audited)
  - Tests first: `tests/Feature/Ingestion/NewerWinsTest.php`: `TI-03.1 updates when incoming modified_at is newer`, `TI-03.1 leaves the record when equal`, `... when older`, `... when incoming is missing`, `... updates on hash change when both missing` (decision table = DESIGN §4.1 rows), `TI-03.1 same field same time: earlier source in precedence wins`; `tests/Feature/Ingestion/AliasMergeTest.php`: `TI-03.2 merges CVE, GHSA and EUVD ids into one vulnerability`, `TI-03.2 merges two existing vulnerabilities into the CVE one`
  - Fixtures: none.
  - If this goes past ~300 lines: split into T16a newer-wins, T16b alias merge.
- [ ] **T17 Source health list (admin)** - Phase A - ACs: TI-43.3 (depends on T13)
  - Files: `app/Actions/UpdateSourceHealth.php` (last success, lag, `error_rate_7d`, `items_per_day` after each run), `app/Admin/Filament/Resources/Sources/*` (list + Fetch runs relation manager, read-only), `app/Admin/Filament/Widgets/SourceHealth.php`, `config/admin-panel.php` (permissions `sources.view`, `sources.manage`, `webhook-hosts.manage` for super-admin, security-admin, config-admin as DESIGN §6; intel-lead not yet)
  - Tests first: `tests/Feature/Admin/SourceHealthTest.php`: `TI-43.3 shows last success, lag, error rate and items per day`, plus `support admin without sources.view gets 403` (edge: other admin role)
  - Fixtures: none.
- [ ] **T18 Source edit: enable, interval, commercial switch** - Phase A - ACs: TI-43.1 (admin part), TI-42, TI-01 (interval floor) (depends on T17)
  - Files: `app/Actions/ToggleSource.php` (reason, audited), `app/Admin/Filament/Resources/Sources/Pages/EditSource.php` (enable, interval >= min and <= 10080, default TLP, Admiralty reliability), Licence relation manager, `config/app.php` (`commercial` from `APP_COMMERCIAL`)
  - Tests first: `tests/Feature/Admin/SourceResourceTest.php`: `TI-43.1 intel lead and admin enable a source and set its interval` (admin half here; intel-lead half added in T20), `TI-43.1 refuses an interval below min_interval or above 7 days` (boundaries); `tests/Feature/Admin/CommercialSwitchTest.php`: `TI-42 refuses to enable a non-commercial source when APP_COMMERCIAL is true`, `TI-42 allows it when APP_COMMERCIAL is false`
  - Fixtures: none.
- [ ] **T19 Source API keys (write-only)** - Phase A - ACs: TI-43.2 (depends on T17)
  - Files: `config/admin-panel.php` (Integrations secret fields `nvd_api_key`, `abusech_auth_key`, `otx_api_key`, `vulncheck_api_token`), `app/Core/Sources/SourceCredentials.php` (reads `SettingsRepository` secret, falls back to the `.env` names in BRIEF §6), `.env.example` (names only if missing)
  - Tests first: `tests/Feature/Admin/SourceKeysTest.php`: `TI-43.2 only admins set keys`, `TI-43.2 a stored key is never shown again in panel, logs or exports`, `TI-43.2 the key is stored encrypted` (V11.3.2)
  - Fixtures: none.
- [ ] **T20 Intel-lead panel access (ADR-0008)** - Phase A - ACs: TI-43.1 (intel-lead part), TI-43.2, V8.2.1 (depends on T18, T19, T21)
  - Files: `config/admin-panel.php` (feed role `intel-lead` gets only `admin.access`, `sources.view`, `sources.manage`)
  - Tests first: `tests/Feature/Admin/IntelLeadPanelAccessTest.php`: dataset `ADR-0008 intel lead without an admin role gets 403 on {page}` over Users (list, edit), Roles & groups, Impersonation, Settings (incl. the Integrations tab), Webhook hosts, Feature flags; `ADR-0008 intel lead gets 200 on Sources index and edit`; `ADR-0008 intel lead sees no API key field or value on any page they can reach`; `ADR-0008 intel lead cannot save integrations settings and the stored key is unchanged`; `SourceResourceTest.php`: intel-lead half of `TI-43.1 ...`
  - Fixtures: none. Order: T21 runs before T20 so the Webhook hosts row exists.
- [ ] **T21 Webhook host allowlist and gateway webhook purpose** - Phase A - ACs: TI-05.2 (webhook part), TI-32.4 (allowlist part) (depends on T08, T17)
  - Files: migration `create_webhook_allowed_hosts_table`, `app/Models/WebhookAllowedHost.php`, `app/Core/Http/OutboundHttp.php` (purpose `webhook` reads this table), `app/Admin/Filament/Resources/WebhookAllowedHosts/*` (`webhook-hosts.manage`; hostname, max 253, no wildcard)
  - Tests first: `OutboundHttpTest.php`: `TI-05.2 refuses a webhook host not on the webhook allowlist`, `TI-05.2 a source host is not accepted as a webhook host` (the two lists stay separate, Q-18); `tests/Feature/Admin/WebhookAllowedHostTest.php`: `TI-32.4 admin adds a host; wildcards and invalid hostnames are refused`
  - Fixtures: none.
  - Build order inside A2: T05 → T06, T09 → T10 → T11; T07 → T08; T12 → T13 → T14 → T15 → T16; T17 → T18, T19, T21 → T20.

### A3. Tier 1 connectors (MASTER §3 #1-#11, in order)
- [ ] **T22 KEV entries table** - Phase A - ACs: TI-10.1 (schema) (depends on T16)
  - Files: migration `create_kev_entries_table`, `app/Models/KevEntry.php`, factory, `app/Core/Records/KevRecord.php`, `MergeVulnerabilities` (moves KEV rows)
  - Tests first: `AliasMergeTest.php`: `TI-03.2 merge moves KEV rows`; `FillableTest.php` dataset row `KevEntry`
  - Fixtures: none.
- [ ] **T23 CISA KEV connector** (worked connector, DESIGN §2.1) - Phase A - ACs: TI-10.1, TI-40.1, TI-41.1 (depends on T14, T22) · **check command first** (URL `www.cisa.gov/.../known_exploited_vulnerabilities.json`, R-12)
  - Files: `app/Core/Sources/CisaKev/CisaKevConnector.php`, `config/sources.php` (`cisa-kev`: 120/30 min, CLEAR, A, `www.cisa.gov`, 5 MB, CC0)
  - Tests first: `tests/Feature/Sources/CisaKevConnectorTest.php`: `TI-10.1 normalises the cisa-kev fixture`, `TI-10.1 rejects the malformed cisa-kev fixture` (missing `cveID`; count mismatch), `TI-10.1 rejects the oversize cisa-kev fixture`, `TI-02.2 ...`, `TI-03.1 ...`, `304 Not Modified gives a skipped run`; `tests/Feature/Sharing/TlpLabelTest.php`: `TI-40.1 labels ingested items with the source default TLP`; `LicenceTest.php` gains the `cisa-kev` row
  - Fixtures: `tests/Fixtures/cisa-kev/valid.json`, `malformed.json`, `xss.json` (real row with `<script>` put into `shortDescription`, used by T38)
- [ ] **T24 FIRST EPSS connector** - Phase A - ACs: TI-10.1 (depends on T23)
  - Files: `app/Core/Sources/FirstEpss/FirstEpssConnector.php`, `config/sources.php` (`first-epss`), writes `vulnerabilities.epss`/`epss_percentile` and `vulnerability_metrics` (append-only), `MergeVulnerabilities` (moves metrics)
  - Tests first: `tests/Feature/Sources/FirstEpssConnectorTest.php`: the connector set; `... appends an epss metric row per observation`; `AliasMergeTest.php`: `TI-03.2 merge moves metrics`
  - Fixtures: `tests/Fixtures/first-epss/valid.json`, `malformed.json`
- [ ] **T25 CVEProject cvelistV5 connector** - Phase A - ACs: TI-10.1 (depends on T23)
  - Files: `app/Core/Sources/CvelistV5/CvelistV5Connector.php` (GitHub deltas), `config/sources.php` (`cvelistv5`, first in `precedence` for CVSS)
  - Tests first: `tests/Feature/Sources/CvelistV5ConnectorTest.php`: connector set; `... stores cvss4 and cvss31 vectors and the description`
  - Fixtures: `tests/Fixtures/cvelistv5/valid.json`, `malformed.json`
- [ ] **T26 CISA Vulnrichment connector** - Phase A - ACs: TI-10.1 (depends on T25)
  - Files: `app/Core/Sources/Vulnrichment/VulnrichmentConnector.php`, `config/sources.php` (`cisa-vulnrichment`, CC0, after cvelistV5 in `precedence`)
  - Tests first: `tests/Feature/Sources/VulnrichmentConnectorTest.php`: connector set; `TI-03.1 cvelistV5 wins a same-time CVSS tie with Vulnrichment`
  - Fixtures: `tests/Fixtures/cisa-vulnrichment/valid.json`, `malformed.json`
- [ ] **T27 OSV.dev connector** - Phase A - ACs: TI-10.1, TI-03.2 (depends on T23) ∥ T24-T26
  - Files: `app/Core/Sources/Osv/OsvConnector.php` (`modified_id.csv` + API), `config/sources.php` (`osv`)
  - Tests first: `tests/Feature/Sources/OsvConnectorTest.php`: connector set; `TI-03.2 OSV aliases attach to the CVE vulnerability`
  - Fixtures: `tests/Fixtures/osv/valid.json`, `modified_id.csv` (trimmed), `malformed.json`
- [ ] **T28 GitHub Advisories connector** - Phase A - ACs: TI-10.1, TI-03.2 (depends on T27)
  - Files: `app/Core/Sources/GithubAdvisories/GithubAdvisoriesConnector.php` (`ecosystem=composer` and `npm`), `config/sources.php` (`github-advisories`)
  - Tests first: `tests/Feature/Sources/GithubAdvisoriesConnectorTest.php`: connector set; `TI-03.2 a GHSA with a CVE alias merges into the CVE`
  - Fixtures: `tests/Fixtures/github-advisories/valid.json`, `malformed.json`
- [ ] **T29 Packagist security advisories connector** - Phase A - ACs: TI-10.1 (depends on T27) ∥ T28
  - Files: `app/Core/Sources/PackagistAdvisories/PackagistAdvisoriesConnector.php` (`updatedSince` cursor), `config/sources.php` (`packagist-advisories`)
  - Tests first: `tests/Feature/Sources/PackagistAdvisoriesConnectorTest.php`: connector set
  - Fixtures: `tests/Fixtures/packagist-advisories/valid.json`, `malformed.json`
- [ ] **T30 NVD API 2.0 connector** - Phase A - ACs: TI-10.1, TI-01 (rate limit) (depends on T19, T23) · **check command first** (NVD rate limits with and without a key, BRIEF §7, R-12)
  - Files: `app/Core/Sources/Nvd/NvdConnector.php` (`lastModStartDate` cursor, key from `SourceCredentials`, `RateLimiter` per the checked limits), `config/sources.php` (`nvd`, after Vulnrichment in `precedence`)
  - Tests first: `tests/Feature/Sources/NvdConnectorTest.php`: connector set; `TI-01 stays within the NVD rate limit with and without a key`; `TI-43.2 the NVD key never appears in the fetch run or logs`
  - Fixtures: `tests/Fixtures/nvd/valid.json`, `malformed.json`
- [ ] **T31 Advisories table and safe XML parsing** - Phase A - ACs: TI-10.1 (V1.5.1) (depends on T16)
  - Files: migration `create_advisories_table`, `app/Models/Advisory.php`, factory, `app/Core/Records/AdvisoryRecord.php`, `app/Core/Xml/SafeXml.php` (`LIBXML_NONET`, no entity substitution, size cap before parsing)
  - Tests first: `tests/Unit/Xml/SafeXmlTest.php`: `V1.5.1 refuses an external entity`, `V1.5.1 refuses entity expansion (billion laughs)`, `001-T17 never opens a network or file URL while parsing`; `FillableTest.php` row `Advisory`
  - Fixtures: `tests/Fixtures/xml/xxe.xml`, `billion-laughs.xml` (attack inputs, not source payloads)
- [ ] **T32 CIRCL Vulnerability-Lookup connector** - Phase A - ACs: TI-10.1 (depends on T31)
  - Files: `app/Core/Sources/Circl/CirclConnector.php` (API + RSS through `SafeXml`), `config/sources.php` (`circl-vulnlookup`, TLP:CLEAR)
  - Tests first: `tests/Feature/Sources/CirclConnectorTest.php`: connector set; `... stores CSAF/RSS advisories with their vulnerability link`
  - Fixtures: `tests/Fixtures/circl-vulnlookup/valid.json`, `valid-rss.xml`, `malformed.json`
- [ ] **T33 ENISA EUVD connector** - Phase A - ACs: TI-10.1, TI-41.1, TI-03.2 (depends on T23) ∥ T24-T32
  - Files: `app/Core/Sources/Euvd/EuvdConnector.php` (own User-Agent), `config/sources.php` (`euvd`: licence notes "restricted until terms are found", `redistribution_allowed=false`, ENISA credit, BRIEF §7)
  - Tests first: `tests/Feature/Sources/EuvdConnectorTest.php`: connector set; `TI-03.2 EUVD ids merge as aliases`; `... sends its own User-Agent`; `LicenceTest.php`: `TI-41.1 EUVD licence record blocks redistribution` (export block itself is tested in T85)
  - Fixtures: `tests/Fixtures/euvd/valid.json`, `malformed.json`
- [ ] **T34 VulnCheck KEV connector** - Phase A - ACs: TI-10.1, TI-41.1, TI-41.2 (record part) (depends on T19, T22)
  - Files: `app/Core/Sources/VulncheckKev/VulncheckKevConnector.php` (token from `SourceCredentials`), `config/sources.php` (`vulncheck-kev`: attribution "VulnCheck KEV" required)
  - Tests first: `tests/Feature/Sources/VulncheckKevConnectorTest.php`: connector set; `... kept apart from CISA KEV rows` (unique source_id, cve_id); `TI-43.2 the token never appears in logs`
  - Fixtures: `tests/Fixtures/vulncheck-kev/valid.json`, `malformed.json`

### A4. Scoring
- [ ] **T35 Install rootshell/cvss-calculator** - Phase A - library task (depends on none)
  - Check: exists on Packagist, supports PHP 8.4, computes CVSS 4.0 base scores, `composer audit` clean, licence compatible; owner approves; install.
  - Tests first: none new.
- [ ] **T36 Base priority scorer** - Phase A - ACs: TI-11.1, TI-56 (depends on T23, T35)
  - Files: `config/scoring.php` (DESIGN §4.2 rules, `epss_threshold = 0.10`, `config_version`), `app/Core/Scoring/BasePriorityScorer.php` (implements `Scorer`; CVSS 4 via the calculator, else 3.1; per-user bump function), `app/Actions/ScoreVulnerability.php` (`base_priority`, `score_explain`)
  - Tests first: `tests/Unit/Scoring/BasePriorityTest.php`: dataset `TI-11.1 scores {case}` (decision table over §4.2 rules incl. boundaries EPSS 0.0999/0.10/0.4999/0.50 and CVSS 6.9/7.0/8.9/9.0, CVSS 3.1 fallback, no CVSS + no EPSS = Track, asset match bump Track->Attend->Act and Act stays Act); `tests/Feature/Config/SettingsAsDataTest.php`: `TI-56 scoring weights and source intervals come from config or data`
  - Fixtures: none.
- [ ] **T37 Enrich and score jobs, re-score triggers** - Phase A - ACs: TI-12, TI-40.4 (depends on T10, T36)
  - Files: `app/Jobs/{EnrichItemsJob,ScoreItemsJob}.php` (queues `enrich`, `score`), `app/Actions/NormaliseRawItems.php` (dispatch enrich with changed refs), `ItemRescored` dispatch on priority or trigger change
  - Tests first: `tests/Feature/Scoring/RescoreTest.php`: `TI-12 rescored and broadcast when added to KEV` (asserts the `ItemRescored` event; channel delivery is proved in T44), `TI-12 rescored when EPSS crosses 0.10 from below`, `TI-12 not rescored when EPSS was already above` (state transitions: below->above, above->above, above->below); `tests/Feature/Enrichment/EnrichmentTlpTest.php`: `TI-40.4 never sends AMBER, AMBER+STRICT or RED to external enrichment`
  - Fixtures: reuse `cisa-kev`, `first-epss`.

### A5. Item pages and dashboard
- [ ] **T38 Item detail page** - Phase A - ACs: TI-10.2, TI-11.2, TI-40.2 (404 part), TI-41.2, TI-23.2 (pages part) (depends on T10, T36)
  - Files: `resources/views/pages/items/show` (Livewire, `#[Locked]` ids, `Gate::authorize('view')`, escaped output only), `routes/web.php` (named route), attribution component
  - Tests first: `tests/Feature/Items/ProvenanceTest.php`: `TI-10.2 shows the source of each vulnerability field`; `tests/Feature/Items/ScoreExplainTest.php`: `TI-11.2 shows how the priority was calculated`; `TlpMatrixTest.php`: `TI-40.2 denied view is a 404 revealing no fields` (guest -> login redirect, viewer on AMBER, analyst on RED); `LicenceTest.php`: `TI-41.2 shows attribution with VulnCheck KEV items`; `tests/Feature/Items/EscapeFeedTextTest.php`: `TI-23.2 escapes script in pages`; `ArchTest.php`: `no {!! !!} on feed fields in item views` (001-T2)
  - Fixtures: `cisa-kev/xss.json`, `vulncheck-kev/valid.json`.
  - Note: DESIGN names one test `TI-23.2 escapes script in pages, broadcasts and notifications`; it is written as three tests (pages here, broadcasts T44, notifications T49) so each lands with its output path.
- [ ] **T39 Dashboard list ranked by priority** - Phase A - ACs: TI-40.3, US-1 ranking (depends on T38)
  - Files: `resources/views/pages/dashboard` (Livewire; `whereAccessible($user, 'view')` on list, search and counts; Act / Attend / Track order; empty, loading states per UI.md when it exists)
  - Tests first: `TlpMatrixTest.php`: `TI-40.3 lists and counts only viewable items` (viewer, analyst with and without AMBER grant, intel lead named / not named on RED; search term matching a hidden item returns nothing)
  - Fixtures: none.
- [ ] **T40 Privacy notice page** - Phase A - ACs: none (DPIA §5 and §8 condition 1; 001-P3, 001-P6) (depends on T39) ∥
  - Files: `resources/views/pages/privacy` (static: data, purposes, retention, contact from DPIA §2 and §7), footer link
  - Tests first: `tests/Feature/PrivacyNoticeTest.php`: `001-P6 privacy notice is reachable and lists retention`
  - Fixtures: none. Check by hand: wording matches DPIA §2/§7.

### A6. Live updates (Reverb)
- [ ] **T41 Install Reverb, laravel-echo and pusher-js** - Phase A - library task (depends on T39)
  - Check: `laravel/reverb` on Packagist supports PHP 8.4 and Laravel 13; `laravel-echo` and `pusher-js` on npm (pusher-js approved 2026-12-13, DESIGN §9 decision 1); `composer audit` and `npm audit` clean; owner approves; `php artisan install:broadcasting` (review every file it changes), `config/reverb.php` `allowed_origins` = app URL, `.env.example` names only.
  - Tests first: `tests/Feature/Live/ChannelAuthTest.php`: `TI-30.2 reverb allowed_origins is set`
- [ ] **T42 Install Horizon** - Phase A - library task (depends on T41) ∥
  - Check: `laravel/horizon` supports PHP 8.4 and Laravel 13, `composer audit` clean; owner approves. Horizon needs Redis and pcntl (Linux production only; locally the database queue stays, DESIGN §2.2). Add `config/horizon.php` supervisors from DESIGN §2.2; `/horizon` gated to admins; `Horizon::cspNonce()` from the T04 middleware (ADR-0012).
  - Tests first: `tests/Feature/Admin/HorizonAccessTest.php`: `horizon dashboard is denied to non-admins` (V8.2.1). Done check: `composer show laravel/horizon`; the app still boots on Windows without pcntl.
- [ ] **T43 Channel authorisation** - Phase A - ACs: TI-30.2 (channel part) (depends on T10, T41)
  - Files: `routes/channels.php` (`feed.clear-green`, `users.{userId}.items`, `users.{userId}.alerts`; ABAC `subscribe` on `channel:feed`, default deny), `config/abac.php` (subscribe policy for feed roles)
  - Tests first: `ChannelAuthTest.php`: `TI-30.2 refuses guest / admin-only / other user on each channel` (dataset 3 x 3), `TI-30.2 broadcasting auth route requires a session` (V4.4.4)
  - Fixtures: none.
- [ ] **T44 Broadcast events with ids-only payloads and per-user fan-out** - Phase A - ACs: TI-30.1, TI-30.2 (fan-out part), TI-23.2 (broadcasts part), TI-12 (broadcast part) (depends on T37, T43)
  - Files: `app/Core/Events/{ItemPublished,ItemRescored}.php` (`ShouldBroadcast`, queue `broadcast`, payload `{type, id, priority, changed_at}`), fan-out with `PDP::check(user, 'view', item)` for AMBER/RED
  - Tests first: `tests/Feature/Live/BroadcastTest.php`: `TI-30.1 broadcasts a committed item to permitted channels` (after commit only), `TI-30.2 does not fan out AMBER or RED to users who may not view it`; `EscapeFeedTextTest.php`: `TI-23.2 escapes script in broadcasts` (payload has no feed text at all)
  - Fixtures: `cisa-kev/xss.json`.
- [ ] **T45 Dashboard live refresh** - Phase A - ACs: TI-30.1 (dashboard part) (depends on T44)
  - Files: `resources/js/echo.js` (private channels), dashboard Livewire listener that reloads the item through an authorised call (`Gate::authorize('view')` again)
  - Tests first: `BroadcastTest.php`: `TI-30.1 dashboard reloads a broadcast item through an authorised call`, `TI-30.1 an id the user may not view is ignored`
  - Check by hand: `composer run dev` + `php artisan reverb:start`; ingest a KEV fixture; the row appears without reload (BRIEF §8 example 1). Event-to-browser latency is measured at stage 5.

### A7. Assets, watch rules, matching
- [ ] **T46 Assets** - Phase A - ACs: TI-31.1 (assets) (depends on T10)
  - Files: migration `create_assets_table`, `app/Models/Asset.php` (owner via kit `owner-full-access`), factory, Livewire form + page `resources/views/pages/assets` (`#[Locked]` ids, DESIGN §4.4 rules per type, 500 per user), `config/limits.php`, `AssetChanged` event
  - Tests first: `tests/Feature/Watch/AssetsTest.php`: `TI-31.1 user registers own asset and watch rule` (asset half; equivalence classes per type: valid / invalid CPE, composer, npm, domain, CIDR; boundaries 255/256, 500th/501st asset), `TI-31.1 another user gets 404 and nothing changes` (view, edit, delete), `001-T12 user_id and tenant_id cannot be set from the form`, guest redirected
  - Fixtures: none.
- [ ] **T47 Watch rules** - Phase A - ACs: TI-31.1 (watch rules) (depends on T46)
  - Files: migration `create_watch_rules_table`, `app/Models/WatchRule.php`, factory, Livewire page `resources/views/pages/watch-rules` (kind, term 1-255, 100 per user)
  - Tests first: `AssetsTest.php`: watch-rule half of `TI-31.1 user registers own asset and watch rule`, `TI-31.1 another user gets 404 and nothing changes` for watch rules (boundaries 100th/101st)
  - Fixtures: none.
- [ ] **T48 Match items to assets and raise alerts** - Phase A - ACs: TI-31.2, TI-11.1 (per-user part) (depends on T37, T47)
  - Files: migration `create_alerts_table` (unique user/item; `MassPrunable` 365 days after delivery), `app/Models/Alert.php`, `app/Jobs/MatchAssetsJob.php` (queue `match`), `app/Actions/{MatchItemAgainstAssets,RaiseAlert}.php`, `AlertRaised` (broadcast on `users.{id}.alerts`, ids only), `MergeVulnerabilities` (moves alerts)
  - Tests first: `tests/Feature/Watch/MatchTest.php`: `TI-31.2 creates an alert when an item matches an asset` (within the 15-minute target: the job chain runs in one pass), `... matches a watch rule`, `... no duplicate alert on re-ingest`, `... the user's alert priority is one level above base`; `AliasMergeTest.php`: `TI-03.2 merge moves alerts`; `RetentionTest.php`: `001-P7 prunes alerts 365 days after delivery`
  - Fixtures: reuse `cisa-kev`, `github-advisories`.

### A8. Email alerts, quiet hours, digest
- [ ] **T49 Email alert delivery** - Phase A - ACs: TI-32.1 (email), TI-32.3, TI-23.2 (notifications part) (depends on T48)
  - Files: `app/Jobs/DeliverAlertJob.php` (queue `notify`; reloads the user and checks `notify` as that user, 001-T18; RED never sent), `app/Actions/DeliverAlert.php`, `app/Notifications/AlertMail.php` (escaped template; feed text never in headers, V1.3.11)
  - Tests first: `tests/Feature/Alerts/DeliveryTest.php`: `TI-32.1 delivers by email, slack, telegram and webhook` (email case here; others in T82), `... the subject never contains raw feed text`; `tests/Feature/Alerts/RedNeverNotifiedTest.php`: `TI-32.3 never notifies a RED item on any channel` (email here; dataset grows in T82); `EscapeFeedTextTest.php`: `TI-23.2 escapes script in notifications`; `... a user who lost view access gets no mail` (001-T18)
  - Fixtures: `cisa-kev/xss.json`.
- [ ] **T50 Quiet hours** - Phase A - ACs: TI-32.2 (depends on T49)
  - Files: migration `create_user_notification_preferences_table`, `app/Models/UserNotificationPreference.php`, `app/Console/Commands/ReleaseHeldAlerts.php` (`alerts:release-held` every 5 min), settings page `resources/views/pages/alerts/settings` (quiet hours `HH:MM`, IANA timezone)
  - Tests first: `tests/Feature/Alerts/QuietHoursTest.php`: `TI-32.2 holds during quiet hours and delivers after` (boundaries: start, end, a window crossing midnight, DST change in the user's timezone), `TI-32.2 never drops a held alert`, owner-only settings (TI-31.1 style 404)
  - Fixtures: none.
- [ ] **T51 Daily digest** - Phase A - ACs: TI-32.5 (depends on T50)
  - Files: `app/Console/Commands/SendDigest.php` (`alerts:digest` daily), digest opt-in on the settings page, `app/Notifications/DigestMail.php`
  - Tests first: `tests/Feature/Alerts/DigestTest.php`: `TI-32.5 sends the digest to opted-in users only`, `... once a day`, `... never includes RED items`
  - Fixtures: none.

---

## Phase B: exploit/PoC, vendor and government RSS, MY/SG scrapers, Tier 2 news, curated items, triage

- [ ] **T52 Exploits table and PoC rules** - Phase B - ACs: TI-13 (depends on T16, T36)
  - Files: migration `create_exploits_table`, `app/Models/Exploit.php`, factory, `app/Core/Records/ExploitRecord.php`, scorer reads `exploit_available` / `poc_unverified`, item page shows "unverified PoC" label, `MergeVulnerabilities` (moves exploits), `ArchTest.php` rule: `exploits.url` never reaches `OutboundHttp`
  - Tests first: `tests/Feature/Items/PocTest.php`: `TI-13 labels PoC repositories unverified`, `TI-13 never requests a PoC url`; `AliasMergeTest.php`: `TI-03.2 merge moves exploits`
  - Fixtures: none.
- [ ] **T53 Exploit-DB CSV connector** - Phase B - ACs: TI-10.1, TI-13 (depends on T52)
  - Files: `app/Core/Sources/ExploitDb/ExploitDbConnector.php`, `config/sources.php` (`exploit-db`; data used, no code bundled)
  - Tests first: `tests/Feature/Sources/ExploitDbConnectorTest.php`: connector set; `TI-13 never requests a PoC url` case for this source
  - Fixtures: `tests/Fixtures/exploit-db/valid.csv`, `malformed.csv`
- [ ] **T54 Metasploit metadata connector** - Phase B - ACs: TI-10.1, TI-13 (depends on T52) ∥ T53
  - Files: `app/Core/Sources/Metasploit/MetasploitConnector.php` (module metadata JSON only), `config/sources.php`
  - Tests first: `tests/Feature/Sources/MetasploitConnectorTest.php`: connector set
  - Fixtures: `tests/Fixtures/metasploit/valid.json`, `malformed.json`
- [ ] **T55 Nuclei templates connector** - Phase B - ACs: TI-10.1, TI-13 (depends on T52) ∥ T53
  - Files: `app/Core/Sources/Nuclei/NucleiConnector.php` (template metadata only; templates never run), `config/sources.php`
  - Tests first: `tests/Feature/Sources/NucleiConnectorTest.php`: connector set
  - Fixtures: `tests/Fixtures/nuclei/valid.json`, `malformed.json`
- [ ] **T56 PoC-in-GitHub connector** - Phase B - ACs: TI-13, TI-10.1 (depends on T52) ∥ T53
  - Files: `app/Core/Sources/PocInGithub/PocInGithubConnector.php` (`is_poc = true`, `poc_unverified = true`), `config/sources.php`
  - Tests first: `tests/Feature/Sources/PocInGithubConnectorTest.php`: connector set; `TI-13 labels PoC repositories unverified` case for this source
  - Fixtures: `tests/Fixtures/poc-in-github/valid.json`, `malformed.json`
- [ ] **T57 Threat reports table and RSS link-out connector base** - Phase B - ACs: TI-20 (gov/research/news), TI-24 (depends on T31)
  - Files: migration `create_threat_reports_table` (no summary column filled automatically), `app/Models/ThreatReport.php`, factory, `app/Core/Records/ThreatReportRecord.php`, `app/Core/Sources/Rss/RssLinkOutConnector.php` (shared normaliser through `SafeXml`: title, link, date only; external_id = SHA-256 of the URL when no id)
  - Tests first: `tests/Feature/Sources/NewsStorageTest.php`: `TI-24 stores only title, link and date for news items` (a feed item with a full `content:encoded` body stores none of it); `tests/Feature/Sources/ThreatRecordsTest.php`: `TI-20 stores first seen, last seen, confidence and TLP for each threat type` (threat_report rows here; other types added in T70-T79); `FillableTest.php` row
  - Fixtures: none (per-feed fixtures arrive with each source).
- [ ] **T58 ZDI published and upcoming (RSS)** - Phase B - ACs: TI-20, TI-24, TI-10.1 (depends on T57)
  - Files: `config/sources.php` (`zdi-published`, `zdi-upcoming`; link-out)
  - Tests first: `tests/Feature/Sources/ZdiConnectorTest.php`: connector set per feed
  - Fixtures: `tests/Fixtures/zdi/published.xml`, `upcoming.xml`, `malformed.xml`
- [ ] **T59 MSRC CVRF/CSAF connector** - Phase B - ACs: TI-10.1 (depends on T31)
  - Files: `app/Core/Sources/Msrc/MsrcConnector.php` (CVRF/CSAF through `SafeXml`/JSON, advisories), `config/sources.php`
  - Tests first: `tests/Feature/Sources/MsrcConnectorTest.php`: connector set
  - Fixtures: `tests/Fixtures/msrc/valid.*`, `malformed.*`
- [ ] **T60 Vendor PSIRT RSS feeds** - Phase B - ACs: TI-10.1, TI-20 (depends on T57) · **check command first** (each feed URL, R-12)
  - Files: `config/sources.php` entries using `RssLinkOutConnector`: Cisco (public security advisory RSS; no openVuln API, no OAuth: decision Q-S3-3), Fortinet, Palo Alto, Chrome releases, Oracle CPU
  - Tests first: `tests/Feature/Sources/VendorPsirtFeedsTest.php`: connector set as a dataset over the five feeds
  - Fixtures: `tests/Fixtures/<feed>/valid.xml` and one shared `malformed.xml` per feed shape
  - Split if over ~300 lines: T60a (Cisco, Fortinet, Palo Alto), T60b (Chrome, Oracle CPU).
- [ ] **T61 Government RSS feeds** - Phase B - ACs: TI-20, TI-41.2 (credit) (depends on T57) · **check command first** (CISA RSS URLs, BRIEF §7, R-12)
  - Files: `config/sources.php` entries (`kind = gov_alert`, attribution text "credit them"): CISA, NCSC UK, CERT-EU, CERT-FR, Canadian Cyber Centre, JPCERT
  - Tests first: `tests/Feature/Sources/GovernmentFeedsTest.php`: connector set as a dataset; `TI-41.2 shows the CERT credit with its items`
  - Fixtures: `tests/Fixtures/<feed>/valid.xml`, `malformed.xml`
  - Split if over ~300 lines: T61a (CISA, NCSC UK, CERT-EU), T61b (CERT-FR, Canadian Cyber Centre, JPCERT).
- [ ] **T62 MyCERT scraper** - Phase B - ACs: TI-20, TI-01 (polite interval) (depends on T57) · **check command first** (MyCERT RSS; if none, robots.txt and terms must allow scraping, BRIEF §7)
  - Files: `app/Core/Sources/MyCert/MyCertConnector.php` (HTML through `ext-dom`, title/link/date only, a few times a day), `config/sources.php`
  - Tests first: `tests/Feature/Sources/MyCertConnectorTest.php`: connector set; `TI-01 min_interval keeps it to a few fetches a day`
  - Fixtures: `tests/Fixtures/mycert/valid.html`, `malformed.html`
  - If the check says scraping is not allowed: the task is dropped and recorded in BRIEF §7 / R-12.
- [ ] **T63 NACSA/NC4 and CSA Singapore scrapers** - Phase B - ACs: TI-20, TI-01 (depends on T62) · **check command first** (robots.txt and terms for each)
  - Files: `app/Core/Sources/{Nacsa,CsaSingapore}/*Connector.php`, `config/sources.php`
  - Tests first: `tests/Feature/Sources/{Nacsa,CsaSingapore}ConnectorTest.php`: connector sets
  - Fixtures: `tests/Fixtures/nacsa/*.html`, `tests/Fixtures/csa-singapore/*.html`
  - Split into T63a/T63b if over ~300 lines.
- [ ] **T64 Tier 2 research feeds** - Phase B - ACs: TI-24, TI-20 (depends on T57)
  - Files: `config/sources.php` entries (`kind = research`, Admiralty from config): Talos, Unit 42, Check Point Research, Microsoft Threat Intelligence, Google/Mandiant (T64a); CrowdStrike, Recorded Future, SOCRadar, Cyble, CloudSEK (T64b)
  - Tests first: `tests/Feature/Sources/ResearchFeedsTest.php`: connector set dataset; `TI-24 stores only title, link and date` row per feed
  - Fixtures: `tests/Fixtures/<feed>/valid.xml`, `malformed.xml`
- [ ] **T65 Tier 2 news feeds** - Phase B - ACs: TI-24, TI-20, TI-41.2 (SANS ISC credit) (depends on T57) · **check command first** for Cyber Security News (BRIEF §7)
  - Files: `config/sources.php` entries (`kind = news`, Admiralty C3 for aggregators, MASTER §3): BleepingComputer, The Hacker News, SecurityWeek, The Record, SANS ISC (T65a); Cyber Security News, GBHackers (T65b)
  - Tests first: `tests/Feature/Sources/NewsFeedsTest.php`: connector set dataset; `TI-41.2 shows attribution with SANS ISC items`
  - Fixtures: `tests/Fixtures/<feed>/valid.xml`, `malformed.xml`
- [ ] **T66 cvemon trending and Mastodon hashtags** - Phase B - ACs: TI-20, TI-24 (depends on T57)
  - Files: `app/Core/Sources/{Cvemon,Mastodon}/*Connector.php` (CVE-ID filter), `config/sources.php`. Storage (decision Q-S3-2): link + date + the CVE IDs found, with the CVE ID as the title; no excerpt of the post text (keeps Q-14)
  - Tests first: `tests/Feature/Sources/{Cvemon,Mastodon}ConnectorTest.php`: connector sets; `TI-24 stores only title, link and date` (title is the CVE ID; a post with several CVE IDs; a post with none is skipped), `TI-24 stores no text of the post`
  - Fixtures: `tests/Fixtures/cvemon/*`, `tests/Fixtures/mastodon/*`
- [ ] ~~**T67 Bluesky Jetstream**~~ - **Deferred, out of the core** (decision Q-S3-1). Jetstream is a WebSocket stream; WSS is not allowed through the gateway (TI-05.1 stays HTTPS only). Listed under "Deferred" in docs/ROADMAP.md. Not built, no tests; the number is kept so later task IDs do not move.
- [ ] **T68 Curated items** - Phase B - ACs: TI-45, TI-24 (own-words summary path) (depends on T10, T38)
  - Files: migration `create_curated_items_table`, `app/Models/CuratedItem.php`, factory, summary shown through `SafeMarkdown` from T04 (ADR-0012), `app/Actions/CreateCuratedItem.php` (`Gate::authorize('create', [CuratedItem::class, ['classification' => $tlp]])`), Livewire form `resources/views/pages/curated/create` (DESIGN §4.4: URL http/https max 2048, title 3-255, summary 20-2000, TLP, reliability A-F, credibility 1-6), `config/abac.php` create policy for analyst/intel-lead
  - Tests first: `tests/Feature/Curated/CuratedItemTest.php`: `TI-45 analyst adds a curated item`, `TI-45 viewer cannot`, `TI-45 rejects non-http(s) links` (equivalence classes: `javascript:`, `data:`, `ftp:`, relative; boundaries 2048/2049, 19/20 and 2000/2001), `V1.2.2 the link-out is rendered encoded with rel="noopener noreferrer"`, `R-5 a summary with raw HTML or a javascript: link renders inert`; `FillableTest.php` row
  - Fixtures: none.
- [ ] **T69 Triage status with reason and audit** - Phase B - ACs: TI-33.1, TI-33.2, TI-33.3 (depends on T38) · **SB for the pg partial index**
  - Files: migration `create_triage_tables` (`triage_states` with the per-driver partial unique index, `triage_events` append-only), `app/Models/{TriageState,TriageEvent}.php` (event refuses update/delete), `app/Actions/ChangeTriageStatus.php` (`Gate::authorize('triage')`, reason 3-1000, `TriageChanged`), Livewire action on the item page (POST, V3.5.3), `MergeVulnerabilities` (moves triage)
  - Tests first: `tests/Feature/Triage/TriageTest.php`: `TI-33.1 analyst sets status with a reason` (state transitions across the five statuses; reason boundaries 2/3, 1000/1001), `TI-33.2 viewer cannot change triage status` (status unchanged; direct Livewire call too, 001-T14), `TI-33.3 audits who, when, from, to, reason`, `TI-33.3 audit rows cannot be updated or deleted`; `AliasMergeTest.php`: `TI-03.2 merge moves triage`
  - Fixtures: none.

---

## Phase C: IOC feeds and warninglists, ransomware and breaches, ATT&CK, Slack/Telegram/webhook alerts, TLP change, STIX export

- [ ] **T70 Indicators, sightings and defanging** - Phase C - ACs: TI-20 (indicators), TI-22, TI-23.1 (depends on T16, T38) · **SB for the pg part**
  - Files: migration `create_indicator_tables` (`indicators` unique (type, value_hash), `ip_value` inet + pg-only cidr/GiST; `indicator_sightings` partitioned monthly on pg, `MassPrunable` 365 days on SQLite), `app/Models/{Indicator,IndicatorSighting}.php`, factories, `app/Core/Records/{IndicatorRecord,SightingRecord}.php`, `resources/views/components/defanged.blade.php`, `ArchTest.php` rule: indicator values never reach `OutboundHttp`, `dns_get_record`, `gethostbyname`
  - Tests first: `tests/Feature/Items/DefangTest.php`: `TI-23.1 shows http://bad.example/x as hxxp://bad[.]example/x without a link` (dataset: url, domain, ip, ipv6, email-like, already-defanged); `tests/Feature/Items/NeverVisitIocTest.php`: `TI-22 never requests, resolves or previews an indicator`; `ThreatRecordsTest.php` indicator row; `RetentionTest.php`: `001-P7 prunes sightings older than 365 days`; `tests/Pgsql/PartitionsTest.php`: `indicator_sightings is partitioned by month`
  - Fixtures: none.
  - Split if over ~300 lines: T70a tables + records, T70b defang component + arch rule.
- [ ] **T71 abuse.ch Feodo Tracker and SSLBL** - Phase C - ACs: TI-20 (depends on T19, T70)
  - Files: `app/Core/Sources/AbuseCh/{Feodo,Sslbl}Connector.php` (Auth-Key from `SourceCredentials`), `config/sources.php` (CC0)
  - Tests first: `tests/Feature/Sources/{Feodo,Sslbl}ConnectorTest.php`: connector sets; `TI-43.2 the Auth-Key never appears in logs`
  - Fixtures: `tests/Fixtures/abusech-feodo/*`, `tests/Fixtures/abusech-sslbl/*`
- [ ] **T72 abuse.ch ThreatFox and URLhaus (non-commercial)** - Phase C - ACs: TI-20, TI-42 (depends on T18, T71)
  - Files: `app/Core/Sources/AbuseCh/{ThreatFox,Urlhaus}Connector.php`, `config/sources.php` (`non_commercial = true`)
  - Tests first: `tests/Feature/Sources/{ThreatFox,Urlhaus}ConnectorTest.php`: connector sets; `CommercialSwitchTest.php`: dataset row for each
  - Fixtures: `tests/Fixtures/abusech-threatfox/*`, `tests/Fixtures/abusech-urlhaus/*`
- [ ] **T73 AlienVault OTX** - Phase C - ACs: TI-20 (depends on T19, T70) ∥ T71
  - Files: `app/Core/Sources/Otx/OtxConnector.php` (key from `SourceCredentials`), `config/sources.php`
  - Tests first: `tests/Feature/Sources/OtxConnectorTest.php`: connector set; `TI-43.2 the OTX key never appears in logs`
  - Fixtures: `tests/Fixtures/otx/*`
- [ ] **T74 MISP feeds (CIRCL, Botvrij)** - Phase C - ACs: TI-20 (depends on T70) ∥ T71
  - Files: `app/Core/Sources/MispFeed/MispFeedConnector.php` (thin client on the HTTP client, MASTER §4), `config/sources.php` (`misp-circl`, `misp-botvrij`)
  - Tests first: `tests/Feature/Sources/MispFeedConnectorTest.php`: connector set per feed
  - Fixtures: `tests/Fixtures/misp-circl/*`, `tests/Fixtures/misp-botvrij/*`
- [ ] **T75 Monthly partitions on Postgres** - Phase C - ACs: none (DESIGN §1.7, §1.8; 001-P7) (depends on T06, T70) · **SB first** (is `pg_partman` available?)
  - Files: `app/Console/Commands/EnsurePartitions.php` (`partitions:ensure` monthly; plain DDL when `pg_partman` is missing; drops partitions past retention), `routes/console.php`
  - Tests first: `tests/Pgsql/PartitionsTest.php`: `partitions:ensure creates next month's partitions`, `001-P7 drops raw_items partitions older than 90 days`; default-suite test: `partitions:ensure is a no-op on sqlite`
- [ ] **T76 MISP warninglists** - Phase C - ACs: TI-21 (depends on T70, T48)
  - Files: `app/Core/Sources/MispWarninglists/MispWarninglistsConnector.php` (GitHub, public domain), `app/Core/Enrichment/WarninglistEnricher.php` (implements `Enricher`; sets `warninglist_hit`, `warninglist_names`), flag shown on item page and dashboard
  - Tests first: `tests/Feature/Enrichment/WarninglistTest.php`: `TI-21 flags a warninglist hit and still matches it` (still listed, still alerts), `... shows the flag wherever the IOC is shown`
  - Fixtures: `tests/Fixtures/misp-warninglists/*`
- [ ] **T77 Ransomware victims: RansomLook** - Phase C - ACs: TI-20, TI-41.2 (depends on T16, T38)
  - Files: migration `create_ransomware_victims_table`, `app/Models/RansomwareVictim.php`, factory, record, `app/Core/Sources/RansomLook/RansomLookConnector.php` (CC BY 4.0, attribution), `config/sources.php`
  - Tests first: `tests/Feature/Sources/RansomLookConnectorTest.php`: connector set; `ThreatRecordsTest.php` row; `LicenceTest.php`: `TI-41.2 shows attribution with RansomLook items`; `001-P2 stores only the fields the source publishes`
  - Fixtures: `tests/Fixtures/ransomlook/*`
- [ ] **T78 ransomware.live** - Phase C - ACs: TI-20, TI-01, TI-42 (depends on T77)
  - Files: `app/Core/Sources/RansomwareLive/RansomwareLiveConnector.php`, `config/sources.php` (`min_interval = 30`, `non_commercial = true`)
  - Tests first: `tests/Feature/Sources/RansomwareLiveConnectorTest.php`: connector set; `TI-01 skips a source inside its min_interval` row (30 min); `CommercialSwitchTest.php` row
  - Fixtures: `tests/Fixtures/ransomware-live/*`
- [ ] **T79 HIBP breach catalogue** - Phase C - ACs: TI-20, TI-41.2 (depends on T16, T38) ∥ T77
  - Files: migration `create_breaches_table`, `app/Models/Breach.php`, factory, record, `app/Core/Sources/Hibp/HibpConnector.php` (`/api/v3/breaches`, `/latestbreach`, no key, CC BY 4.0), `config/sources.php`
  - Tests first: `tests/Feature/Sources/HibpConnectorTest.php`: connector set; `ThreatRecordsTest.php` row; `LicenceTest.php`: `TI-41.2 shows attribution with HIBP items`; `001-P2 stores only the fields the source publishes`
  - Fixtures: `tests/Fixtures/hibp/*`
- [ ] **T80 ATT&CK catalogue and mapping (ADR-0011)** - Phase C - ACs: TI-20 (context), TI-41.1, TI-41.2 (depends on T05, T70) · **check command first** (current MITRE ATT&CK terms of use and the `mitre-attack/attack-stix-data` file URL, R-12)
  - Files: migration `create_attack_tables` (`attack_techniques`, `item_attack_technique` morph pivot, ADR-0007), `app/Models/AttackTechnique.php`, `app/Core/Sources/MitreAttack/MitreAttackConnector.php` (official STIX data on GitHub through `OutboundHttp`; fills `attack_techniques` only), `config/sources.php` (`mitre-attack`: licence/terms, attribution text, redistribution as the terms say), mapping of technique ids carried in ingested records
  - Tests first: `tests/Feature/Sources/MitreAttackConnectorTest.php`: connector set (normalise, malformed, oversize, duplicate); `tests/Feature/Enrichment/AttackMappingTest.php`: `TI-20 links an indicator to the ATT&CK technique id it carries`, `... an unknown technique id is kept without a name`; `LicenceTest.php`: `TI-41.1` row for `mitre-attack`, `TI-41.2 shows the MITRE ATT&CK attribution with technique names`
  - Fixtures: `tests/Fixtures/mitre-attack/valid.json` (trimmed real bundle), `malformed.json`
  - If the check says the terms do not allow this use: build only the tables and the id mapping (no connector, no names), supersede ADR-0011, and drop the MITRE tests from this task.
  - Split if over ~300 lines: T80a tables + id mapping, T80b MITRE connector.
- [ ] **T81 Alert targets (Slack, Telegram, webhook) with save checks** - Phase C - ACs: TI-32.4, TI-31.1 (alert targets) (depends on T21, T50)
  - Files: migration `create_alert_targets_table` (`target`, `webhook_secret` encrypted casts), `app/Models/AlertTarget.php`, `app/Actions/SaveAlertTarget.php` (https, max 2048, host on `webhook_allowed_hosts`, SSRF guard; Telegram `-?\d+` or `@name`, max 64; 10 per user), section on `alerts/settings` (secret write-only)
  - Tests first: `tests/Feature/Alerts/WebhookTargetTest.php`: `TI-32.4 refuses non-https / SSRF / non-allowlisted webhook urls on save` (equivalence classes + metadata IP + a host resolving to 127.0.0.1), `... slack targets get the same checks`, `... the webhook secret is never shown again`; `AssetsTest.php`-style `TI-31.1 another user gets 404 and nothing changes` for alert targets (boundary 10th/11th target); `001-P5 targets are encrypted at rest`
  - Fixtures: none.
- [ ] **T82 Slack, Telegram and signed webhook delivery** - Phase C - ACs: TI-32.1, TI-32.3, TI-32.4 (re-check) (depends on T49, T81)
  - Files: `app/Core/Notify/{SlackNotifier,TelegramNotifier,WebhookNotifier}.php` (implement `Notifier`; through `OutboundHttp` purpose `webhook`; HMAC-SHA-256 over timestamp + body, timestamp header), `app/Actions/DeliverAlert.php`
  - Tests first: `DeliveryTest.php`: remaining cases of `TI-32.1 delivers by email, slack, telegram and webhook`, `TI-32.1 signs webhooks with HMAC-SHA-256 and a timestamp`; `WebhookTargetTest.php`: `TI-32.4 re-checks before each delivery` (host removed from the allowlist after save; DNS now resolves private); `RedNeverNotifiedTest.php`: dataset rows for slack, telegram, webhook
  - Fixtures: none. Telegram bot token: an `.env` name only (added to `.env.example` without a value).
- [ ] **T83 TLP label change** - Phase C - ACs: TI-40.5 (depends on T10, T38)
  - Files: `app/Actions/ChangeTlpLabel.php` (`Gate::authorize('retag')`, reason, audited), Livewire action on the item page
  - Tests first: `TlpLabelTest.php`: `TI-40.5 intel lead changes TLP` (raise and lower), `TI-40.5 others are denied and the label is unchanged` (viewer, analyst, admin-only; direct Livewire call, 001-T14), `001-T12 tlp cannot be mass-assigned through any form`
  - Fixtures: none.
- [ ] **T84 AMBER export approvals** - Phase C - ACs: TI-44.2 (approval part) (depends on T83)
  - Files: migration `create_export_approvals_table`, `app/Models/ExportApproval.php`, `app/Actions/ApproveAmberExport.php` (`approve-export`, reason, expiry, audited)
  - Tests first: `tests/Feature/Export/StixExportTest.php`: `TI-44.2 includes AMBER only with an approval and audits it` (approval half: who, when, items, reason), `... an analyst cannot approve`
  - Fixtures: none.
- [ ] **T85 STIX 2.1 export** - Phase C - ACs: TI-44.1, TI-44.2, TI-41.3 (depends on T33, T84)
  - Files: `app/Actions/ExportStixBundle.php` (implements `Exporter`; arrays by hand, no library; `Gate::authorize('export')` per item as the user, 001-T18; AMBER only with an unexpired, unused approval; licence block after ABAC), Livewire page `resources/views/pages/exports` (download with `application/stix+json`, V3.2.1)
  - Tests first: `StixExportTest.php`: `TI-44.1 intel lead exports a STIX 2.1 bundle within rights` (bundle validates against the STIX 2.1 required properties), `TI-44.1 viewer and analyst are denied`, `TI-44.2 never exports AMBER+STRICT or RED`, export half of `TI-44.2 includes AMBER only with an approval and audits it` (expired / used approval refused); `LicenceTest.php`: `TI-41.3 blocks export of EUVD items`
  - Fixtures: reuse `euvd/valid.json`.
- [ ] **T86 Close-out: CI runs the whole suite, CHANGELOG** - Phase C - ACs: TI-55 (depends on all; **G prompts done**, a GitHub remote exists)
  - Files: `CHANGELOG.md` (core entry), `ci.yml` checked (whole suite, `abac:validate`), VERIFY.md TI-55 line
  - Tests first: none (TI-55 is "checked at review", DESIGN §7). Check: `gh run list --limit 3` shows `ci` green on the branch.

---

## Stage 3 decisions (owner, 2026-12-13)
| Q | Decision | Applied in |
|---|---|---|
| Q-S3-1 | Bluesky Jetstream deferred, out of the core; no WSS through the gateway | T67 (deferred), docs/ROADMAP.md "Deferred" |
| Q-S3-2 | Social/trending items store link + date + the CVE IDs found, CVE ID as the title; no excerpt of the post (keeps Q-14) | T66, DESIGN §12 |
| Q-S3-3 | Cisco: public security advisory RSS; no openVuln API, no OAuth | T60, DESIGN §12 |
| Q-S3-4 | MITRE ATT&CK (official STIX data on GitHub) added as a catalogue source, Phase C, with a licence record; terms checked at the task; fallback ids only | T80, ADR-0011, DESIGN §1.4, §12 |
| Q-S3-5 | Triage in Phase B, TLP change in Phase C | T69, T83 |
| Q-S3-6 | Strict nonce-based CSP and Markdown with raw HTML off and links sanitised, early in Phase A | T04, ADR-0012, DESIGN §5.2, R-5 links |
| Design changes | One migration per task (additive); TI-23.2 test split into pages / broadcasts / notifications; test-only fake connector for T12-T16 | Conventions, T38, T44, T49, T12; DESIGN §12 |

---

Deferred, out of the core: T67 (Bluesky Jetstream, Q-S3-1). It covers no AC on its own: TI-20 "research or news items" is met by T57-T66.

Coverage: TI-01 T12 T18 T30 T62 T63 T78, TI-02.1 T06 T15, TI-02.2 T15 (+ each connector), TI-03.1 T16 T26 (+ each connector), TI-03.2 T16 T22 T24 T27 T28 T33 T48 T52 T69, TI-04.1 T13, TI-04.2 T14, TI-04.3 T14, TI-05.1 T08, TI-05.2 T08 T21, TI-05.3 T08 T13, TI-05.4 T08, TI-10.1 T22-T34 T53-T56 T58-T60, TI-10.2 T38, TI-11.1 T36 T48, TI-11.2 T38, TI-12 T37 T44, TI-13 T52-T56, TI-20 T57-T66 T70-T74 T77-T80, TI-21 T76, TI-22 T70, TI-23.1 T70, TI-23.2 T04 T38 T44 T49, TI-24 T57 T58 T64 T65 T66 T68, TI-30.1 T44 T45, TI-30.2 T41 T43 T44, TI-31.1 T46 T47 T50 T81, TI-31.2 T48, TI-32.1 T49 T82, TI-32.2 T50, TI-32.3 T49 T82, TI-32.4 T21 T81 T82, TI-32.5 T51, TI-33.1 T69, TI-33.2 T69, TI-33.3 T69, TI-40.1 T10 T23, TI-40.2 T10 T38, TI-40.3 T39, TI-40.4 T37, TI-40.5 T83, TI-40.6 T11, TI-41.1 T05 T23 T33 T34 T80, TI-41.2 T34 T38 T61 T65 T77 T79 T80, TI-41.3 T33 T85, TI-42 T18 T72 T78, TI-43.1 T18 T20, TI-43.2 T08 T19 T20 T30 T34 T71 T73, TI-43.3 T17, TI-44.1 T85, TI-44.2 T84 T85, TI-45 T68, TI-50 T01 T03a, TI-51 T01, TI-52 T02, TI-53 T02a T10, TI-54 T03, TI-55 T03a T86, TI-56 T05 T36
Threats: 001-T1 T13 T14 T16 T18 T38 T76, 001-T2 T04 T38 T44 T49 T68 T70, 001-T3 T08, 001-T4 T21 T81 T82, 001-T5 T52-T56, 001-T6 T70, 001-T7 T10 T37 T44 T49 T82 T84 T85, 001-T8 T08 T19 T30 T34 T71 T73, 001-T9 T41 T43, 001-T10 T05 T18 T33 T57 T65 T66 T68 T72 T80 T85, 001-T11 T38 T46 T47 T50 T81, 001-T12 T09 T46 T83 (+ every model task), 001-T13 T17 T20, 001-T14 T68 T69 T83 T85, 001-T15 T82, 001-T16 T13 T15, 001-T17 T31, 001-T18 T49 T85, 001-T19 T08 T12, 001-T20 T10 T11, 001-P1 T43 T46 T47, 001-P2 T77 T79, 001-P3 T40 T69 T84, 001-P4 T10, 001-P5 T08 T81, 001-P6 T40, 001-P7 T05 T06 T48 T70 T75
Risks: R-4 T13 T14 T16 T18 T76, R-5 T04 (CSP, safe Markdown: ADR-0012) T38 T44 T49 T68 T70, R-6 T08 T21, R-7 T52 T70, R-8 T10 T37 T44 T49 T85, R-9 T08 T19 (gitleaks already in security.yml), R-10 T41 T43, R-11 T05 T18 T33 T34 T57 T65 T66 T72 T78 T80 T85, R-12 T23 T30 T60 T61 T62 T63 T65 T80 (check commands), R-13 T13 T17, R-14 T57 T64 T65 T66 T68, R-15 T21 T81 T82, R-16 T10 T11

# DESIGN 001: Threat Intelligence Live Updates, core release

Spec: ./SPEC.md (Approved 2026-12-13)   Threats: ./THREATS.md   Status: Approved (2026-12-13)   <!-- Draft -> Approved -->

This is the stage 2 design that MASTER-PROMPT S2 calls `docs/DESIGN.md` (BRIEF §7: kit paths). It adds no
requirement: every table, value and rule traces to a SPEC AC, a SPEC decision (Q-n) or MASTER.
The decisions the spec left for design (Q-11, Q-13, Q-15, Q-24) were approved by the owner on
2026-12-13 as written and are recorded in ADR-0001, ADR-0002 and ADR-0010 (all ADRs 0001-0010 Accepted).
Amended 2026-12-13 at stage 3 with the owner's answers (TASKS.md "Stage 3 decisions"): §1.4
`attack_techniques` source, §5.2 CSP and Markdown, §8, §11 (ADR-0011, ADR-0012) and §12 (changes from §3).
Amended 2026-12-13 at E0 (module-ready, MASTER §8.6), approved by the owner: §13 Modules (ADR-0013),
§3 Pennant and arch-test rows, §7 TI-50 to TI-53 rows, §11.

Installed versions used (composer.json): Laravel 13, Livewire 4, Flux 2, Filament 5.12, Pennant 1.28,
Fortify 1.45, Pest 5. The kit's ABAC module (`app/Authorization`) and admin panel (`app/Admin`) are
installed. Not installed yet: Reverb, Horizon, Redis client, `rootshell/cvss-calculator`,
`cboxdk/laravel-ssrf`. Each is proposed and approved before its install task (BRIEF §6).

## 1. DB schema (review this first: everything downstream depends on it)

### 1.1 Shared columns of every item table
Item tables: `vulnerabilities`, `kev_entries`, `advisories`, `exploits`, `indicators`, `threat_reports`,
`ransomware_victims`, `breaches`, `curated_items` (MASTER §5: "all item tables carry ...").

| Column | Type | Null | Index / FK | Notes |
|---|---|---|---|---|
| id | bigIncrements | no | PK | |
| tenant_id | unsignedBigInteger | yes | index | Always present (TI-54: adding it later would be a second migration on large tables). Null while `ABAC_TENANCY=false`. Never fillable |
| source_id | foreignId | no (yes for `curated_items`) | FK sources, restrict on delete | Provenance (MASTER §1 "traceable") |
| tlp | string(12) | no | index | `clear`, `green`, `amber`, `amber_strict`, `red`. Set from `sources.default_tlp` at ingestion (TI-40.1). Never fillable from user input; changed only by `ChangeTlpLabel` (TI-40.5) |
| admiralty_credibility | unsignedTinyInteger | yes | | 1-6 per item (Q-19); reliability A-F is on `sources` |
| first_seen_at | timestampTz | no | | |
| last_seen_at | timestampTz | no | | |
| modified_at | timestampTz | yes | | Source-given modification time; drives newer-wins (TI-03.1, §4.1) |
| content_hash | char(64) | no | | SHA-256 of the canonical normalised record; idempotency and the "both missing" rule (§4.1) |
| field_provenance | json | no | | `{field: {source_id, modified_at}}` (TI-10.2) |
| base_priority | string(6) | yes | index | `act`, `attend`, `track` (TI-11.1). Vulnerabilities only fill it; other types stay null |
| score_explain | json | yes | | Inputs and the rule that fired (TI-11.2) |
| created_at / updated_at | timestampsTz | | | |

Dashboard index on every item table: (`tenant_id`, `tlp`, `base_priority`, `modified_at`), for the p95 target
(MASTER §2 Quality). On Postgres, `title` (where present) gets a `pg_trgm` GIN index plus a full-text
`tsvector` expression index (MASTER §4). Those indexes are not created on SQLite.

### 1.2 Sources, runs and raw data
| Table | Column | Type | Null | Index / FK | Notes |
|---|---|---|---|---|---|
| sources | id | bigIncrements | no | PK | |
| | key | string(64) | no | unique | e.g. `cisa-kev`; matches `config/sources.php` |
| | name | string(255) | no | | |
| | connector | string(255) | no | | Key into the connector registry (config), never a class name from input |
| | enabled | boolean | no | index | default false (TI-43.1) |
| | interval_minutes | unsignedInteger | no | | >= min_interval_minutes, <= 10080 (§4.4) |
| | min_interval_minutes | unsignedInteger | no | | From config, not editable in the UI (TI-01) |
| | next_run_at | timestampTz | yes | index | Set from the last run's start + interval |
| | default_tlp | string(12) | no | | TI-40.1 |
| | admiralty_reliability | char(1) | no | | A-F (MASTER §3 "Source grading") |
| | allowed_hosts | json | no | | Source-host allowlist for this source (TI-05.2) |
| | max_response_bytes | unsignedBigInteger | no | | default 26214400 (25 MB) (TI-05.3) |
| | non_commercial | boolean | no | | true blocks enabling when `APP_COMMERCIAL=true` (TI-42) |
| | cursor | json | yes | | ETag, Last-Modified, position (MASTER §4) |
| | last_success_at, last_error_at | timestampTz | yes | | Health (TI-43.3) |
| | error_rate_7d | decimal(5,4) | yes | | Health (TI-43.3) |
| | items_per_day | unsignedInteger | yes | | Health (TI-43.3) |
| source_licences | id, source_id | | no | FK sources, cascade; unique source_id | One licence record per source (TI-41.1) |
| | name | string(255) | no | | e.g. `CC0-1.0`, "VulnCheck KEV terms" |
| | url | string(2048) | yes | | |
| | attribution_required | boolean | no | | TI-41.2 |
| | attribution_text | string(500) | yes | | Shown with the source's items |
| | commercial_use | boolean | no | | TI-42 |
| | redistribution_allowed | boolean | no | | false sets the export block (TI-41.3) |
| | notes | text | yes | | e.g. "EUVD: restricted until terms are found" (BRIEF §7) |
| fetch_runs | id, source_id | | no | FK sources, cascade; index (source_id, started_at) | |
| | status | string(10) | no | index | `running`, `succeeded`, `failed`, `skipped` |
| | started_at, finished_at | timestampTz | no / yes | | |
| | http_status | unsignedSmallInteger | yes | | |
| | bytes | unsignedBigInteger | yes | | |
| | item_count | unsignedInteger | yes | | Volume check input (TI-04.2) |
| | volume_median_7d | unsignedInteger | yes | | Null while < 7 days of history (TI-04.3) |
| | failure_reason | string(64) | yes | | `http_error`, `timeout`, `schema`, `volume_high`, `volume_low`, `oversize`, `ssrf_blocked`, `host_not_allowed`, `not_https` |
| | failure_detail | string(1000) | yes | | No secrets or payload text |
| raw_items | id | bigIncrements | no | PK (id, fetched_at) on Postgres | **Partitioned monthly on Postgres** (ADR-0004) |
| | fetched_at | timestampTz | no | partition key | |
| | source_id, fetch_run_id | foreignId | no | index (source_id, fetched_at) | FKs on SQLite only; on Postgres the partitioned table carries no FKs into it |
| | external_id | string(255) | yes | | |
| | payload | jsonb | no | | TEXT on SQLite (TI-02.1). Parsed as JSON or XML only, never `unserialize` (V1.5.2) |
| | payload_hash | char(64) | no | index | |
| | processed_at | timestampTz | yes | | Set when normalised (TI-02.1 order: raw first) |

### 1.3 Vulnerabilities
| Table | Column | Type | Null | Index / FK | Notes |
|---|---|---|---|---|---|
| vulnerabilities | (shared columns) | | | | |
| | canonical_id | string(64) | no | unique | CVE ID when one exists, else the first alias seen (§4.1) |
| | title | string(500) | yes | | |
| | description | text | yes | | Feed text: escaped on output (TI-23.2) |
| | published_at | timestampTz | yes | | |
| | cvss4_vector, cvss31_vector | string(255) | yes | | |
| | cvss4_score, cvss31_score | decimal(3,1) | yes | | |
| | cvss_version_used | string(4) | yes | | `4.0` or `3.1` (TI-11.1 fallback) |
| | epss | decimal(6,5) | yes | index | |
| | epss_percentile | decimal(6,5) | yes | | |
| | in_kev | boolean | no | index | Any KEV list |
| | exploit_available | boolean | no | | From `exploits` |
| | poc_unverified | boolean | no | | TI-13 label |
| vulnerability_aliases | id, vulnerability_id | | no | FK vulnerabilities, cascade | TI-03.2 |
| | alias | string(64) | no | unique | |
| | alias_type | string(8) | no | | `cve`, `ghsa`, `euvd`, `osv`, `vendor` |
| | source_id | foreignId | no | FK sources, restrict | |
| vulnerability_metrics | id, vulnerability_id | | no | FK cascade; index (vulnerability_id, metric, observed_at) | Append-only CVSS/EPSS history (MASTER §5) |
| | metric | string(10) | no | | `cvss4`, `cvss31`, `epss` |
| | value | decimal(6,5) | no | | |
| | vector | string(255) | yes | | |
| | source_id | foreignId | no | FK sources, restrict | |
| | observed_at | timestampTz | no | | |
| kev_entries | (shared columns) | | | unique (source_id, cve_id) | CISA KEV and VulnCheck KEV kept apart (TI-12 "any KEV list") |
| | vulnerability_id | foreignId | no | FK vulnerabilities, cascade | |
| | cve_id | string(20) | no | | |
| | vendor_project, product | string(255) | yes | | |
| | date_added | date | no | | |
| | due_date | date | yes | | |
| | known_ransomware_use | string(16) | yes | | `Known`, `Unknown` |
| | required_action | text | yes | | |
| advisories | (shared) + external_id string(255), title string(500), url string(2048), published_at, vulnerability_id nullable FK | | | unique (source_id, external_id) | Vendor/government (MASTER §3 #9, #14, #15) |
| exploits | (shared) + external_id, vulnerability_id FK, url string(2048), is_poc boolean | | | unique (source_id, external_id) | URL is stored as text; never fetched, cloned or run (TI-13) |

### 1.4 Threats
| Table | Column | Type | Null | Index / FK | Notes |
|---|---|---|---|---|---|
| indicators | (shared columns) | | | unique (type, value_hash) | Not partitioned (ADR-0004) |
| | type | string(8) | no | | `ip`, `cidr`, `domain`, `url`, `hash` (TI-20) |
| | value | text | no | | Stored as received; defanged on output (TI-23.1) |
| | value_hash | char(64) | no | | SHA-256 of the normalised value |
| | ip_value | ipAddress | yes | GiST on Postgres | `inet` on Postgres (`cidr` added by a pg-only statement for type `cidr`), varchar on SQLite |
| | confidence | unsignedTinyInteger | yes | | 0-100 (TI-20) |
| | warninglist_hit | boolean | no | index | TI-21 |
| | warninglist_names | json | yes | | |
| indicator_sightings | id, indicator_id, source_id | | no | FK cascade / restrict (SQLite only) | **Partitioned monthly on Postgres** by `seen_at` |
| | external_id | string(255) | yes | | |
| | seen_at | timestampTz | no | partition key | |
| | context | json | yes | | Malware family, C2 port, etc. |
| threat_reports | (shared) + external_id, kind string(16) (`gov_alert`, `research`, `news`), title string(500), url string(2048), published_at | | | unique (source_id, external_id) | News: title, link, date only (TI-24); no summary column is filled automatically |
| ransomware_victims | (shared) + external_id, group_name string(255), victim_name string(255), country char(2), sector string(100), published_at | | | unique (source_id, external_id) | Personal data possible (DPIA) |
| breaches | (shared) + external_id (HIBP `Name`), title string(255), domain string(253), breach_date date, pwn_count unsignedBigInteger, data_classes json | | | unique (source_id, external_id) | |
| attack_techniques | id, technique_id string(16) unique, name, tactic | | | | Filled from the MITRE ATT&CK catalogue source (official STIX data on GitHub), with its licence record (ADR-0011); if its terms do not allow this use, only technique ids are kept (name, tactic null) |
| item_attack_technique | attack_technique_id FK cascade, item_type string(32), item_id unsignedBigInteger | | | unique (attack_technique_id, item_type, item_id) | Morph pivot (ADR-0007) |
| curated_items | (shared; source_id null) + url string(2048), title string(255), summary text, admiralty_reliability char(1), created_by FK users restrict | | | | TI-45; the only place an own-words summary is stored (TI-24, Q-14) |

### 1.5 Users' assets, rules, alerts and triage
| Table | Column | Type | Null | Index / FK | Notes |
|---|---|---|---|---|---|
| assets | id, user_id | | no | FK users, cascade; index user_id | Owner only (TI-31.1). `user_id` never fillable |
| | tenant_id | unsignedBigInteger | yes | index | |
| | type | string(16) | no | index (type, normalised_value) | `vendor`, `product`, `cpe`, `composer`, `npm`, `domain`, `ip_range` |
| | value | string(512) | no | | |
| | normalised_value | string(512) | no | | Lower-cased, trimmed; CIDR canonical form |
| watch_rules | id, user_id, tenant_id | | no | FK users, cascade | TI-31.1 |
| | kind | string(16) | no | | `keyword`, `cve`, `vendor`, `product` |
| | term | string(255) | no | | |
| alerts | id, user_id, tenant_id | | no | FK users, cascade; unique (user_id, item_type, item_id) | One alert per user per item (no duplicates on re-ingest) |
| | item_type, item_id | string(32), unsignedBigInteger | no | index | Morph alias (ADR-0007) |
| | asset_id / watch_rule_id | foreignId | yes | FK nullOnDelete | What matched |
| | priority | string(6) | no | | Per-user priority (base + asset bump, §4.2) |
| | status | string(10) | no | | `pending`, `held`, `sent`, `suppressed` (RED: TI-32.3) |
| | held_until | timestampTz | yes | | Quiet hours (TI-32.2) |
| | delivered_at | timestampTz | yes | | |
| alert_targets | id, user_id | | no | FK users, cascade | Q-17, TI-32.1 |
| | channel | string(10) | no | | `email`, `slack`, `telegram`, `webhook` |
| | target | text | no | | Encrypted cast (Slack/webhook URL, Telegram chat id) |
| | webhook_secret | text | yes | | Encrypted cast, write-only in the UI |
| | enabled | boolean | no | | |
| user_notification_preferences | user_id | | no | PK + FK users, cascade | TI-32.2, TI-32.5 |
| | quiet_start, quiet_end | time | yes | | |
| | timezone | string(64) | no | | IANA name |
| | digest_opt_in | boolean | no | | default false |
| triage_states | id, tenant_id, item_type, item_id | | no | unique (tenant_id, item_type, item_id) | One status per item per tenant (TI-33.1, Q-19). On SQLite/single-tenant tenant_id is null, so uniqueness is (item_type, item_id) via a partial index `WHERE tenant_id IS NULL` |
| | status | string(16) | no | | `new`, `acknowledged`, `in_progress`, `mitigated`, `not_applicable` |
| | updated_by | foreignId | no | FK users, restrict | |
| triage_events | id, tenant_id, item_type, item_id, user_id, from_status, to_status, reason text, created_at | | no | index (item_type, item_id) | Append-only audit (TI-33.3); model refuses update/delete like the kit's audit models |

### 1.6 Admin and sharing
| Table | Column | Type | Null | Index / FK | Notes |
|---|---|---|---|---|---|
| webhook_allowed_hosts | id, host string(253) unique, note string(255), created_by FK users | | | | Admin-managed, separate from source allowlists (TI-32.4, Q-18) |
| export_approvals | id, approved_by FK users restrict, item_refs json, item_refs_hash char(64) index, reason text, expires_at timestampTz, used_at timestampTz null | | | | One record per approved AMBER export (TI-44.2); audited |
| notifications | Laravel `notifications` table (uuid, morphs notifiable, data, read_at) | | | | Filament database notifications for the admin-panel notice of TI-04.1 |

Item ACLs (AMBER access lists, RED naming) are rows in the kit's existing `access_control_entries`
(resource_type = morph alias, permission `view`). No new table.

### 1.7 SQLite (local, tests) vs Postgres (Supabase) (ADR-0003)
| Feature | Postgres | SQLite | How |
|---|---|---|---|
| `payload` | jsonb | TEXT | `$table->jsonb()` (Laravel maps it) |
| `ip_value` | inet (cidr for type cidr) | varchar | `$table->ipAddress()`; cidr via pg-only `DB::statement` |
| Monthly partitions on `raw_items`, `indicator_sightings` | `PARTITION BY RANGE`, managed by `pg_partman` [?] | plain table | Migration branches on `DB::getDriverName()`; raw DDL on pgsql |
| `pg_trgm` GIN, full-text index | yes | none | pg-only `DB::statement` |
| Partial unique index on triage_states | yes | yes (SQLite supports partial indexes) | `DB::statement` per driver |
| FKs into partitioned tables | none | yes | |

Postgres-only behaviour is tested in `tests/Pgsql` (the kit pattern, run on demand, not in the default
suite). `pg_partman` and `pg_trgm` availability on the Supabase project is [?]: checked when the SB
prompts run. If `pg_partman` is missing, a scheduled `partitions:ensure` command creates next month's
partitions with plain DDL instead (no package). Every migration has a working `down()`; later changes
are additive only (TI-54).

### 1.8 Retention (approved 2026-12-13, ADR-0010)
| Table | Keep | How |
|---|---|---|
| raw_items | 90 days | Drop old partitions (pg); `MassPrunable` (SQLite) |
| indicator_sightings | 365 days | as above |
| fetch_runs | 180 days | `MassPrunable` |
| vulnerability_metrics | indefinite | history for TI-11.2 |
| triage_events, export_approvals, kit audit tables | indefinite | audit |
| alerts | 365 days after delivery | `MassPrunable` |
| Item tables | indefinite | the intelligence itself |

## 2. Approach
Follow MASTER §4: Scheduler -> FetchSource -> raw_items -> normalise -> upsert newer-wins -> enrich ->
score -> match -> alerts -> notifications, and ItemPublished -> Reverb -> Echo -> Livewire. The core is
written as the first "module set" under the contracts of TI-51 so later modules (TVM, AI, OSINT) plug in
without editing core internals (TI-50).

Existing code to imitate:
- Access control: `app/Authorization` (`ProtectedResource`, `HasAccessControl`, `whereAccessible()`,
  `AccessControl::grant()`), policies in `config/abac.php`, tests in the kit style (docs/kit/ACCESS-CONTROL.md §8).
- Admin screens: `app/Admin/Filament/Resources/Users` (tenant scoping, `AuthorizesWithAdminGate`),
  `app/Admin/Settings/SettingsRepository.php` (write-only encrypted secrets), `app/Admin/Features/FeatureFlags.php`.
- Auth and settings pages: Fortify and the Livewire starter-kit pages in `resources/views/pages/settings`.

Rejected alternatives:
- One generic `items` table with a type column: loses typed columns and per-type unique keys (TI-02.2).
- Partitioning `indicators` as MASTER §4 words it: breaks the global unique key the upsert needs (ADR-0004).
- Broadcasting item data to a shared channel: one channel bug would leak AMBER/RED text (ADR-0006).
- A notification-channel package for Slack/Telegram: not in MASTER §4; the HTTP client through the
  outbound gateway is enough (Decisions, §9).
- A separate Livewire Sources page for Intel leads: two UIs for one action (ADR-0008).

### 2.1 SourceConnector contract and the worked connector (TI-51, MASTER §4)
```php
namespace App\Core\Contracts;

interface SourceConnector
{
    public const VERSION = '1.0';           // TI-51: breaking change = ADR + one-release deprecation

    public function key(): string;          // matches sources.key and config/sources.php

    public function fetch(Cursor $cursor): RawBatch;

    /** @return iterable<Record> */
    public function normalise(RawItem $item): iterable;

    public function licence(): Licence;
}
```
- `Cursor` (readonly): `?string $etag`, `?string $lastModified`, `?string $position`.
- `RawBatch` (readonly): `list<RawPayload> $items`, `Cursor $next`, `int $httpStatus`, `int $bytes`,
  `bool $notModified`.
- `Licence` (readonly): name, url, attributionRequired, attributionText, commercialUse,
  redistributionAllowed. Seeded into `source_licences` (TI-41.1).
- `Record`: one readonly DTO per item table (`VulnerabilityRecord`, `KevRecord`, `AliasRecord`,
  `IndicatorRecord`, ...), each with `identity(): array` and `modifiedAt(): ?CarbonImmutable` (§4.1).
- Connectors never call `Http::` directly. They receive the `OutboundHttp` gateway (ADR-0009), which
  enforces, in order: HTTPS only (TI-05.1), the host allowlist for the purpose (source hosts or
  webhook hosts, TI-05.2), the SSRF guard on the resolved IP (`cboxdk/laravel-ssrf`, TI-05.4), redirects
  off (a 3xx is a failure, so redirects are never followed unchecked: V15.3.2), a streamed size cap
  (TI-05.3), timeouts, and conditional headers. The SSRF guard pins the connection to the IP it
  checked, to defeat DNS rebinding.
- XML (RSS, CSAF, CVRF) is parsed with `ext-dom`/`SimpleXML` with `LIBXML_NONET` and no entity
  substitution (V1.5.1). No package.

**Worked connector: `App\Core\Sources\CisaKev\CisaKevConnector`** (MASTER §3 #1, CC0)
| Item | Value |
|---|---|
| URL | `https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json` [K]: test-fetched with a check command before the task (R-12); the GitHub mirror is a fallback, not built now |
| Allowed hosts | `www.cisa.gov` |
| Interval / min interval | 120 min / 30 min (TI-01) |
| Default TLP / Admiralty | CLEAR / A |
| max_response_bytes | 5 MB (catalogue is about 1.5 MB [K]) |
| fetch() | Conditional GET with the cursor's ETag/Last-Modified; 304 gives `notModified` and a `skipped` run |
| Schema check | Top level has `catalogVersion`, `dateReleased`, `count`, `vulnerabilities` (array); `count == count(vulnerabilities)`; each row has `cveID` (matches `CVE-\d{4}-\d{4,}`), `vendorProject`, `product`, `dateAdded` (date), and optional `dueDate`, `knownRansomwareCampaignUse`, `requiredAction`, `shortDescription`, `notes`, `cwes`. Any failure: run `failed`, reason `schema`, nothing written (TI-04.1) |
| normalise() | One raw item per catalogue row. Yields `AliasRecord(cve)`, a `VulnerabilityRecord` stub (canonical_id = CVE, `in_kev = true`) and a `KevRecord`. `modified_at` = catalogue `dateReleased` (rows carry no per-row time; §4.1 rule applies) |
| licence() | CC0-1.0, no attribution required, commercial use and redistribution allowed |
| Events | A new KEV row, or `in_kev` turning true, dispatches re-score -> `ItemRescored` (TI-12) |
| Fixtures | `tests/Fixtures/cisa-kev/valid.json` (trimmed real shape), `malformed.json` (missing `cveID`, count mismatch), `oversize.json` (generated over the cap in the test, not committed at full size), `xss.json` (`<script>` in `shortDescription`, for TI-23.2) |

### 2.2 Jobs, queues and Horizon
| Step | Class | Queue | Notes |
|---|---|---|---|
| Schedule | `sources:dispatch-due` command, every minute | - | Picks enabled sources with `next_run_at <= now`; never sooner than `min_interval` (TI-01) |
| Fetch | `FetchSourceJob(sourceId)` | `ingest` | `WithoutOverlapping(sourceId)`; HTTPS/allowlist/SSRF/size via `OutboundHttp`; schema and volume checks (TI-04) **before** anything is committed; stores raw items, then dispatches normalise |
| Normalise | `NormaliseRawItemsJob(fetchRunId)` | `normalise` | One DB transaction per batch (V2.3.3); upsert newer-wins (§4.1); collects changed item refs |
| Enrich | `EnrichItemsJob(refs)` | `enrich` | KEV/EPSS/exploit flags, warninglists (TI-21); external enrichment only for items whose TLP allows `enrich` (TI-40.4) |
| Score | `ScoreItemsJob(refs)` | `score` | Base priority (§4.2); dispatches `ItemRescored` when the priority or a trigger changed (TI-12) |
| Match | `MatchAssetsJob(refs)` | `match` | Creates `alerts` within the 15-minute target (TI-31.2); `AlertRaised` |
| Deliver | `DeliverAlertJob(alertId)` | `notify` | Checks `notify` with ABAC as the alert's user (confused-deputy guard, V8.3.3); RED never sent (TI-32.3); quiet hours hold (TI-32.2) |
| Broadcast | `ItemPublished`, `ItemRescored`, `AlertRaised` (`ShouldBroadcast`) | `broadcast` | ids-only payloads (ADR-0006) |
| Quiet hours | `alerts:release-held` command, every 5 min | `notify` | Sends held alerts whose `held_until` passed; never drops (TI-32.2) |
| Digest | `alerts:digest` command, daily | `notify` | Opted-in users only (TI-32.5) |
| Retention | `model:prune` daily; `partitions:ensure` monthly on pg | - | §1.8 |
| Failure | `SourceRunFailed` event -> `NotifyAdminsOfFailedRun` | `notify` | Filament database notification + mail to admins (TI-04.1) |

Horizon (production, Linux; it needs Redis and pcntl, so it does not run on native Windows):
| Supervisor | Queues | Processes | Timeout | Tries |
|---|---|---|---|---|
| supervisor-ingest | ingest | 2 | 300 s | 3 (backoff 60, 300) |
| supervisor-pipeline | normalise, enrich, score, match | 3 (auto-balance) | 120 s | 3 |
| supervisor-notify | notify | 2 | 60 s | 5 (backoff) |
| supervisor-broadcast | broadcast | 1 | 30 s | 3 |

Local: `QUEUE_CONNECTION=database` with `php artisan queue:work --queue=broadcast,ingest,normalise,enrich,score,match,notify`.
Tests: `sync` (phpunit.xml). The backlog target (clear within 1 h after an outage) is met by the
per-source cursor: one catch-up fetch per source, not one per missed interval.

## 3. Changes by layer
| Layer | File(s) | Change |
|---|---|---|
| Migrations | `database/migrations/<ts>_create_sources_tables.php`, `..._create_raw_items_table.php`, `..._create_vulnerability_tables.php`, `..._create_threat_tables.php`, `..._create_user_watch_tables.php`, `..._create_triage_tables.php`, `..._create_sharing_tables.php`, `..._create_notifications_table.php` | §1; driver branches per §1.7; `down()` each |
| Contracts | `app/Core/Contracts/{SourceConnector,Enricher,Scorer,Matcher,Notifier,Exporter,Importer,DashboardWidget}.php` | TI-51, each with `VERSION` |
| Events | `app/Core/Events/{ItemPublished,ItemRescored,AlertRaised,TriageChanged,AssetChanged,FindingOpened,FindingClosed}.php` | TI-51 (`Finding*` have no core producer) |
| Value objects | `app/Core/Sources/{Cursor,RawBatch,RawPayload,Licence}.php`, `app/Core/Records/*Record.php` | §2.1 |
| HTTP gateway | `app/Core/Http/OutboundHttp.php` | ADR-0009 |
| Connectors | `app/Core/Sources/<Source>/<Source>Connector.php`, `config/sources.php` | one per task (MASTER §8 order) |
| Models | `app/Models/{Source,SourceLicence,FetchRun,RawItem,Vulnerability,VulnerabilityAlias,VulnerabilityMetric,KevEntry,Advisory,Exploit,Indicator,IndicatorSighting,ThreatReport,RansomwareVictim,Breach,AttackTechnique,CuratedItem,Asset,WatchRule,Alert,AlertTarget,UserNotificationPreference,TriageState,TriageEvent,WebhookAllowedHost,ExportApproval}.php` | `#[Fillable]` allowlists without `tenant_id`, `tlp`, `user_id`, `source_id`; item models implement `ProtectedResource` with `HasAccessControl` and map `tlp` -> `classification` (ADR-0005); morph map (ADR-0007) |
| Factories | one per model, with states per TLP | tests |
| Actions | `app/Actions/{RunSourceFetch,NormaliseRawItems,UpsertRecord,ScoreVulnerability,MatchItemAgainstAssets,RaiseAlert,DeliverAlert,ChangeTriageStatus,ChangeTlpLabel,CreateCuratedItem,ApproveAmberExport,ExportStixBundle,SaveAlertTarget,ToggleSource}.php` | business logic, single method |
| Policies (ABAC) | `config/abac.php` policies (§5); no new attribute: `tlp` maps to the existing `resource.classification` | ADR-0005 |
| Form/Livewire validation | Livewire form objects for assets, watch rules, alert targets, preferences, triage, curated item, TLP change, export | §4.4 limits |
| Livewire pages | `resources/views/pages/dashboard`, `items/show`, `assets`, `watch-rules`, `alerts/settings`, `curated/create`, `exports` | UI.md (UI track U3) |
| Broadcast | `routes/channels.php` | §5 |
| Jobs / commands | `app/Jobs/*`, `app/Console/Commands/{DispatchDueSources,ReleaseHeldAlerts,SendDigest,EnsurePartitions}.php`, `routes/console.php` schedule | §2.2 |
| Admin (Filament) | `app/Admin/Filament/Resources/Sources/*`, `.../WebhookAllowedHosts/*`, `app/Admin/Filament/Widgets/SourceHealth.php`, `config/admin-panel.php` (permissions, roles, Integrations secret fields) | §6, ADR-0008 |
| Config | `config/sources.php`, `config/scoring.php`, `config/limits.php`, `config/horizon.php`, `config/reverb.php` | TI-56 |
| Pennant | `app/Features/*` per module; module flags declared in `config('admin-panel.features')` | TI-52, §13.2 |
| Modules | `app/Core/Modules/{ModuleServiceProvider,ModuleRegistry}.php`, `module:<name>` middleware, `app/Console/Commands/MakeTiModule.php`, `stubs/ti-module/*` | TI-50, TI-52, TI-53, §13 |
| Arch tests | `tests/Unit/ArchTest.php` | TI-50/51: modules use only the §13.4 allowlist; connectors do not use `Http::`; no `{!! !!}` on feed fields |

## 4. Scoring and the values left for design

### 4.1 Record identity and newer-wins (Q-11) — approved 2026-12-13 (ADR-0001)
Identity per record type:
| Type | Identity |
|---|---|
| vulnerability | any alias in `vulnerability_aliases`; canonical_id = CVE if known, else the first alias |
| kev_entry | (source_id, cve_id) |
| advisory, exploit, threat_report, ransomware_victim, breach | (source_id, external_id); external_id = the source's own id, or SHA-256 of the item URL when it has none (RSS) |
| indicator | (type, value_hash) |
| indicator_sighting | (indicator_id, source_id, external_id, seen_at) |
| attack_technique | technique_id |
| curated_item | none (created by hand, never upserted) |

Alias merge (TI-03.2): when one incoming record's aliases resolve to two existing vulnerabilities,
merge into the one whose canonical_id is a CVE (else the older one): move aliases, metrics, KEV rows,
exploits, alerts and triage to it, keep the other as a redirecting alias, in one transaction, and audit it.

Newer-wins (TI-03.1), applied **per field** using `field_provenance[field].modified_at`:
| Stored modified_at | Incoming modified_at | Result |
|---|---|---|
| set | newer | update the field |
| set | equal | no change (TI-02.2 idempotent) |
| set | older | no change |
| set | missing | no change |
| missing | set | update |
| missing | missing | update only if `content_hash` differs |

Two sources giving the same field at the same time: the source earlier in `config/sources.php`
`precedence` wins (cvelistV5 > Vulnrichment > NVD > others for CVSS; FIRST for EPSS). A no-change upsert
fires no event.

### 4.2 Base priority (Q-13) — approved 2026-12-13 (ADR-0002), `config/scoring.php`
Evaluated top to bottom; the first rule that matches wins.
| Priority | Rule (defaults) |
|---|---|
| Act | in any KEV list; **or** EPSS >= 0.50; **or** CVSS >= 9.0 **and** (exploit/PoC available **or** EPSS >= 0.10) |
| Attend | CVSS >= 7.0; **or** EPSS >= 0.10; **or** exploit/PoC available |
| Track | everything else, including no CVSS and no EPSS |

- CVSS: the CVSS 4 base score when a v4 vector exists (computed with `rootshell/cvss-calculator`),
  else CVSS 3.1 (TI-11.1). Which source's vector: §4.1 precedence.
- "Exploit/PoC available": a row in `exploits` (an unverified PoC counts, and the explanation says so).
- Asset match (per user, TI-11.1): a match raises the priority one level for that user only
  (Track -> Attend -> Act), in alerts and that user's dashboard; the stored `base_priority` is unchanged.
- `score_explain`: `{"inputs": {"kev": true, "epss": 0.12, "cvss": 9.8, "cvss_version": "4.0", "exploit": false}, "rule": "act.kev", "config_version": 1}` shown on the item (TI-11.2).

### 4.3 EPSS threshold (Q-15) — approved 2026-12-13 (ADR-0002)
`scoring.epss_threshold = 0.10`. TI-12 fires when the previous EPSS was below 0.10 and the new one is
>= 0.10 (crossing from below), and on any new KEV listing.

### 4.4 Field lengths and per-user limits (Q-24) — approved 2026-12-13 (ADR-0010), `config/limits.php`
| Field | Rule |
|---|---|
| Triage reason | required, 3-1000 characters |
| Curated item URL | required, http or https scheme only, max 2048 |
| Curated item title | required, 3-255 |
| Curated item summary | required, 20-2000 |
| Asset vendor / product | 1-255 |
| Asset CPE | CPE 2.3 formatted string pattern, max 512 |
| Asset Composer package | `vendor/package` pattern, max 255 |
| Asset npm package | npm name rules, max 214 |
| Asset domain | valid hostname, max 253 |
| Asset IP range | valid IPv4/IPv6 CIDR |
| Watch rule term | 1-255 |
| Webhook URL | https, max 2048, host on `webhook_allowed_hosts`, passes the SSRF guard (TI-32.4) |
| Slack target | https URL on the webhook host allowlist (same checks) |
| Telegram chat id | max 64, `-?\d+` or `@name` |
| Quiet hours | `HH:MM` start and end, IANA timezone |
| Webhook allowed host | valid hostname, max 253, no wildcard |
| Source interval | min_interval_minutes to 10080 (7 days) |
| Response size | default 25 MB, per-source override |
| Per user | 500 assets, 100 watch rules, 10 alert targets |

## 5. Authorization (TLP in ABAC, ADR-0005)
- Item models map `tlp` to the ABAC resource attribute `classification`;
  `abac.audit.sensitive_classifications` becomes `['amber', 'amber_strict', 'red']`, so denials on them
  are always logged (V16.3.2).
- Feed roles are ABAC roles (kind `role`): `viewer`, `analyst`, `intel-lead`. Admin roles get no item
  policy (Q-6).
- Actions: `view`, `notify`, `export`, `enrich`, `triage`, `retag` (TLP change), `approve-export`.
  Only `view` is an ACL bit; the others are policy-only (config/abac.php `acl.permissions` unchanged).
- Item morph aliases: `vulnerability`, `kev_entry`, `advisory`, `exploit`, `indicator`, `threat_report`,
  `ransomware_victim`, `breach`, `curated_item` (ADR-0007).

Config policies (deny parts are separate deny policies, per ACCESS-CONTROL.md §4):
| Key | Effect | Actions | Condition |
|---|---|---|---|
| feed-view-clear-green | allow | view, notify, enrich | roles contain viewer/analyst/intel-lead and classification in [clear, green] |
| feed-amber-needs-analyst | deny | * | classification in [amber, amber_strict] and roles contain neither analyst nor intel-lead |
| feed-red-needs-intel-lead | deny | * | classification = red and roles do not contain intel-lead |
| feed-red-never-notify-export-enrich | deny | notify, export, enrich | classification = red |
| feed-amber-no-enrich | deny | enrich | classification in [amber, amber_strict] |
| feed-amber-strict-no-export | deny | export | classification = amber_strict |
| feed-export-intel-lead | allow | export | roles contain intel-lead and classification in [clear, green] |
| feed-triage-analyst | allow | triage | roles contain analyst or intel-lead and classification in [clear, green] (AMBER/RED triage needs the ACL view grant plus this role) |
| feed-retag-intel-lead | allow | retag, approve-export | roles contain intel-lead |

AMBER/AMBER+STRICT view: ACL `view` grants (user or group principal), after the deny policies (kit
decision order step 4 before 5). RED view: ACL `view` grant to a named user, who must hold intel-lead,
or `feed-red-needs-intel-lead` denies it; naming a non-intel-lead on a RED item is refused at grant
time (TI-40.6). AMBER notify uses `view` (members only). AMBER export: `ExportStixBundle` includes an
AMBER item only when an unexpired `export_approvals` row lists it (TI-44.2); licence blocks (TI-41.3)
filter after ABAC.

| AC | Enforced by |
|---|---|
| TI-30.2 | `routes/channels.php` callbacks (§5.1) + per-user fan-out with `PDP::check(user, 'view', item)` |
| TI-31.1 | `owner-full-access` (kit) on `asset`, `watch_rule`, `alert_target`; `whereAccessible()` lists; 404 |
| TI-33.1/33.2 | `Gate::authorize('triage', $item)` in `ChangeTriageStatus`, called from the Livewire action |
| TI-40.2/40.3 | `Gate::authorize('view', $item)` on detail; `whereAccessible($user, 'view')` on every list, search and count |
| TI-40.4 | `EnrichItemsJob` asks `enrich` per item as the system channel; denied items are skipped |
| TI-40.5 | `Gate::authorize('retag', $item)` in `ChangeTlpLabel` |
| TI-40.6 | deny policy + `AccessControl::grant` wrapper that refuses non-intel-lead principals on RED |
| TI-43.1 | AdminGate `sources.manage` in `SourceResource` (ADR-0008) |
| TI-43.2 | AdminGate `settings.integrations.manage` in `SettingsRepository::save` |
| TI-44.1/44.2 | `Gate::authorize('export', ...)` per item in `ExportStixBundle`; `approve-export` for approvals |
| TI-45 | `Gate::authorize('create', [CuratedItem::class, ['classification' => $tlp]])` |
| TI-53 | default deny (kit step 7); `abac:validate` in CI |

### 5.1 Reverb channels (ADR-0006)
Payloads carry only `{type, id, priority, changed_at}`. The browser then reloads the item through a
Livewire call that runs `Gate::authorize('view')` again. No feed text is ever broadcast.

| Channel (private) | Carries | Authorisation (callback in `routes/channels.php`) |
|---|---|---|
| `feed.clear-green` | ids of CLEAR/GREEN items | authenticated **and** roles contain viewer, analyst or intel-lead (ABAC action `subscribe` on pseudo-resource `channel:feed`, default deny). Admin-only users are refused (Q-6) |
| `users.{userId}.items` | ids of AMBER, AMBER+STRICT and RED items | `{userId} === auth id` **and** a feed role. The event lists only users for whom `PDP::check(user, 'view', item)` allows at broadcast time (ACL member; intel-lead named for RED) |
| `users.{userId}.alerts` | ids of the user's own alerts | `{userId} === auth id` |

With `ABAC_TENANCY=true` the names become `tenants.{tenantId}.feed.clear-green` etc., and the callback
also checks the tenant guard. Reverb: `allowed_origins` = the app URL (V4.4.2); WSS in production (V4.4.1);
`/broadcasting/auth` behind `auth` (V4.4.4).

### 5.2 Content-Security-Policy and Markdown (ADR-0012, stage 3 decision Q-S3-6)
Defence in depth behind escaped output (TI-23.2, R-5). No package.

| Item | Rule |
|---|---|
| Middleware | `App\Http\Middleware\ContentSecurityPolicy` on the web group and the Filament panel; per-request nonce with `Vite::useCspNonce()`, shared with Livewire and Filament |
| `script-src` | `'self' 'nonce-…'`; never `'unsafe-inline'` or `'unsafe-eval'` |
| Livewire | `config/livewire.php` `csp_safe => true` (Livewire 4 CSP-safe mode); Alpine expressions stay CSP-safe |
| Other directives | `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`, `form-action 'self'`, `connect-src 'self'` + the Reverb WSS origin (config) |
| Styles | `<style>` elements by nonce; whether Flux or Filament need `style-src-attr 'unsafe-inline'` is checked in the browser in TASKS T04 and recorded in §12 |
| Horizon | `Horizon::cspNonce()` with the same nonce (TASKS T42) |
| Markdown | Only curated summaries (TI-45) are rendered as Markdown, through `App\Support\SafeMarkdown`: `Str::markdown(..., ['html_input' => 'escape', 'allow_unsafe_links' => false])`, links limited to http/https with `rel="noopener noreferrer nofollow"`. Feed text is never rendered as Markdown |

## 6. Filament resources (admin panel)
| Resource / page | Shows / does | Permission |
|---|---|---|
| `SourceResource` (list) | key, name, enabled, interval, last success, lag, error rate 7 d, items/day, licence (TI-43.3) | `sources.view` |
| `SourceResource` (edit) | enable/disable (refused for `non_commercial` when `APP_COMMERCIAL=true`, TI-42), interval (>= min), default TLP, Admiralty reliability; reason field, audited | `sources.manage` |
| Relation manager: Licence | licence record (TI-41.1) | `sources.view` / `sources.manage` |
| Relation manager: Fetch runs | read-only run history with failure reason | `sources.view` |
| `WebhookAllowedHostResource` | CRUD of webhook hosts (TI-32.4) | `webhook-hosts.manage` |
| Widget `SourceHealth` | failing sources, oldest lag | `sources.view` |
| Settings > Integrations (existing page) | secret fields `nvd_api_key`, `abusech_auth_key`, `otx_api_key`, `vulncheck_api_token`: "set / not set" only (TI-43.2) | `settings.integrations.manage` |
| Feature flags (existing) | one flag per module (TI-52) | `features.manage` |
| Database notifications | failed-run notices (TI-04.1) | admins with `sources.view` |

`config/admin-panel.php` adds the permissions `sources.view`, `sources.manage`, `webhook-hosts.manage`.
super-admin keeps `*`; security-admin gets all three; config-admin gets `sources.view`,
`sources.manage`. The feed role `intel-lead` gets **only** `admin.access`, `sources.view`,
`sources.manage` (ADR-0008); it is not an admin role, so every other screen stays denied (tested, §7).

## 7. Test plan (every AC appears)
Connector tests use recorded fixtures only (`tests/Fixtures/<source>/`), each with a malformed and an
oversize payload; `Http::preventStrayRequests()` in every connector test.

| AC | Test file | Test name(s) |
|---|---|---|
| TI-01 | tests/Feature/Ingestion/ScheduleTest.php | `TI-01 dispatches a due enabled source`, `TI-01 skips a source inside its min_interval`, `TI-01 never dispatches a disabled source` |
| TI-02.1 | tests/Feature/Ingestion/RawThenTypedTest.php | `TI-02.1 stores the raw payload before typed rows` |
| TI-02.2 | same | `TI-02.2 processing the same raw input twice gives the same rows` |
| TI-03.1 | tests/Feature/Ingestion/NewerWinsTest.php | `TI-03.1 updates when incoming modified_at is newer`, `TI-03.1 leaves the record when equal`, `... when older`, `... when incoming is missing`, `... updates on hash change when both missing` |
| TI-03.2 | tests/Feature/Ingestion/AliasMergeTest.php | `TI-03.2 merges CVE, GHSA and EUVD ids into one vulnerability`, `TI-03.2 merges two existing vulnerabilities into the CVE one` |
| TI-04.1 | tests/Feature/Ingestion/FailedRunTest.php | `TI-04.1 marks the run failed on http error / timeout / schema failure and keeps earlier data`, `TI-04.1 notifies admins in the panel and by email` |
| TI-04.2 | same | `TI-04.2 keeps earlier data when volume is 6x the median`, `TI-04.2 ... when volume is 0.1x the median` |
| TI-04.3 | same | `TI-04.3 skips only the volume check with less than 7 days of history` |
| TI-05.1 | tests/Feature/Ingestion/OutboundHttpTest.php | `TI-05.1 refuses a non-https url` |
| TI-05.2 | same | `TI-05.2 refuses a host not on the source allowlist before connecting`, `TI-05.2 refuses a webhook host not on the webhook allowlist` |
| TI-05.3 | same | `TI-05.3 stops reading an oversize response and fails the run` |
| TI-05.4 | same | `TI-05.4 refuses private, loopback, link-local and metadata addresses`, `TI-05.4 refuses a redirect` |
| TI-10.1 | tests/Feature/Sources/<Source>ConnectorTest.php (one per source) | `TI-10.1 normalises the cisa-kev fixture`, `... rejects the malformed fixture`, `... rejects the oversize fixture` (and the same for each connector) |
| TI-10.2 | tests/Feature/Items/ProvenanceTest.php | `TI-10.2 shows the source of each vulnerability field` |
| TI-11.1 | tests/Unit/Scoring/BasePriorityTest.php | dataset `TI-11.1 scores {case}` covering each rule in §4.2, CVSS 3.1 fallback, asset match bump |
| TI-11.2 | tests/Feature/Items/ScoreExplainTest.php | `TI-11.2 shows how the priority was calculated` |
| TI-12 | tests/Feature/Scoring/RescoreTest.php | `TI-12 rescored and broadcast when added to KEV`, `TI-12 rescored when EPSS crosses 0.10 from below`, `TI-12 not rescored when EPSS was already above` |
| TI-13 | tests/Feature/Items/PocTest.php | `TI-13 labels PoC repositories unverified`, `TI-13 never requests a PoC url` |
| TI-20 | tests/Feature/Sources/ThreatRecordsTest.php | `TI-20 stores first seen, last seen, confidence and TLP for each threat type` |
| TI-21 | tests/Feature/Enrichment/WarninglistTest.php | `TI-21 flags a warninglist hit and still matches it` |
| TI-22 | tests/Feature/Items/NeverVisitIocTest.php | `TI-22 never requests, resolves or previews an indicator` |
| TI-23.1 | tests/Feature/Items/DefangTest.php | `TI-23.1 shows http://bad.example/x as hxxp://bad[.]example/x without a link` |
| TI-23.2 | tests/Feature/Items/EscapeFeedTextTest.php | `TI-23.2 escapes script in pages, broadcasts and notifications` |
| TI-24 | tests/Feature/Sources/NewsStorageTest.php | `TI-24 stores only title, link and date for news items` |
| TI-30.1 | tests/Feature/Live/BroadcastTest.php | `TI-30.1 broadcasts a committed item to permitted channels` |
| TI-30.2 | tests/Feature/Live/ChannelAuthTest.php | `TI-30.2 refuses guest / admin-only / other user on each channel`, `TI-30.2 does not fan out AMBER or RED to users who may not view it`, `TI-30.2 reverb allowed_origins is set` |
| TI-31.1 | tests/Feature/Watch/AssetsTest.php | `TI-31.1 user registers own asset and watch rule`, `TI-31.1 another user gets 404 and nothing changes` |
| TI-31.2 | tests/Feature/Watch/MatchTest.php | `TI-31.2 creates an alert when an item matches an asset` |
| TI-32.1 | tests/Feature/Alerts/DeliveryTest.php | `TI-32.1 delivers by email, slack, telegram and webhook`, `TI-32.1 signs webhooks with HMAC-SHA-256 and a timestamp` |
| TI-32.2 | tests/Feature/Alerts/QuietHoursTest.php | `TI-32.2 holds during quiet hours and delivers after` |
| TI-32.3 | tests/Feature/Alerts/RedNeverNotifiedTest.php | `TI-32.3 never notifies a RED item on any channel` |
| TI-32.4 | tests/Feature/Alerts/WebhookTargetTest.php | `TI-32.4 refuses non-https / SSRF / non-allowlisted webhook urls on save`, `TI-32.4 re-checks before each delivery` |
| TI-32.5 | tests/Feature/Alerts/DigestTest.php | `TI-32.5 sends the digest to opted-in users only` |
| TI-33.1 | tests/Feature/Triage/TriageTest.php | `TI-33.1 analyst sets status with a reason` |
| TI-33.2 | same | `TI-33.2 viewer cannot change triage status` |
| TI-33.3 | same | `TI-33.3 audits who, when, from, to, reason` |
| TI-40.1 | tests/Feature/Sharing/TlpLabelTest.php | `TI-40.1 labels ingested items with the source default TLP` |
| TI-40.2 | tests/Feature/Sharing/TlpMatrixTest.php | dataset `TI-40.2 {role} {tlp} view/notify/export/enrich`, `TI-40.2 denied view is a 404 revealing no fields` |
| TI-40.3 | same | `TI-40.3 lists and counts only viewable items` |
| TI-40.4 | tests/Feature/Enrichment/EnrichmentTlpTest.php | `TI-40.4 never sends AMBER, AMBER+STRICT or RED to external enrichment` |
| TI-40.5 | tests/Feature/Sharing/TlpLabelTest.php | `TI-40.5 intel lead changes TLP`, `TI-40.5 others are denied and the label is unchanged` |
| TI-40.6 | tests/Feature/Sharing/RedAccessTest.php | `TI-40.6 refuses naming a non intel lead on RED`, `TI-40.6 viewer and analyst never see RED` |
| TI-41.1 | tests/Feature/Sharing/LicenceTest.php | `TI-41.1 every configured source has a licence record` |
| TI-41.2 | same | `TI-41.2 shows attribution with VulnCheck KEV items` |
| TI-41.3 | same | `TI-41.3 blocks export of EUVD items` |
| TI-42 | tests/Feature/Admin/CommercialSwitchTest.php | `TI-42 refuses to enable a non-commercial source when APP_COMMERCIAL is true` |
| TI-43.1 | tests/Feature/Admin/SourceResourceTest.php | `TI-43.1 intel lead and admin enable a source and set its interval` |
| TI-43.1, TI-43.2, V8.2.1 (ADR-0008 negative) | tests/Feature/Admin/IntelLeadPanelAccessTest.php | dataset `ADR-0008 intel lead without an admin role gets 403 on {page}` over Users (list, edit), Roles & groups, Impersonation, Settings (incl. the Integrations tab), Webhook hosts, Feature flags; `ADR-0008 intel lead gets 200 on Sources index and edit`; `ADR-0008 intel lead sees no API key field or value on any page they can reach`; `ADR-0008 intel lead cannot save integrations settings and the stored key is unchanged` |
| TI-43.2 | tests/Feature/Admin/SourceKeysTest.php | `TI-43.2 only admins set keys`, `TI-43.2 a stored key is never shown again in panel, logs or exports` |
| TI-43.3 | tests/Feature/Admin/SourceHealthTest.php | `TI-43.3 shows last success, lag, error rate and items per day` |
| TI-44.1 | tests/Feature/Export/StixExportTest.php | `TI-44.1 intel lead exports a STIX 2.1 bundle within rights`, `TI-44.1 viewer and analyst are denied` |
| TI-44.2 | same | `TI-44.2 includes AMBER only with an approval and audits it`, `TI-44.2 never exports AMBER+STRICT or RED` |
| TI-45 | tests/Feature/Curated/CuratedItemTest.php | `TI-45 analyst adds a curated item`, `TI-45 viewer cannot`, `TI-45 rejects non-http(s) links` |
| TI-50 | tests/Unit/ArchTest.php | `TI-50 modules depend only on core contracts and events` (over `App\Modules` and `Tests\Support\Modules`, §13.4) |
| TI-50 | tests/Feature/Modules/MakeTiModuleTest.php | `TI-50 make:ti-module creates the full skeleton`, `TI-50 the generated module passes the module arch rule and boots behind its flag, off by default`, `TI-50 the generated MODULE.md has every template section`, `TI-50 make:ti-module refuses an existing or invalid name` |
| TI-51 | tests/Unit/ArchTest.php | `TI-51 contracts and events exist and declare VERSION`, `TI-51 events declare VERSION and contracts follow MAJOR.MINOR` |
| TI-52 | tests/Feature/Modules/FeatureFlagTest.php | `TI-52 a disabled module registers no routes, menus, jobs or channels`, `TI-52 an enabled module registers them`, `TI-52 a module switched off for a tenant answers 404 and its queued job is dropped` |
| TI-53 | tests/Feature/Modules/AbacRegistrationTest.php | `TI-53 an unregistered action is denied`, `TI-53 a module's policies are merged and its resource type appears in the policy simulator`, `TI-53 the simulator explains a default deny for a module action` |
| TI-54 | tests/Unit/MigrationsTest.php | `TI-54 no migration after the baseline drops or renames a column` |
| TI-55 | CI (`ci.yml` runs the whole suite) | checked at review |
| TI-56 | tests/Feature/Config/SettingsAsDataTest.php | `TI-56 scoring weights and source intervals come from config or data` |

## 8. Threats (THREATS.md): where each mitigation lives
| Threat | Mitigation in code | Test |
|---|---|---|
| 001-T1 feed poisoning | schema + volume checks in `FetchSourceJob`; per-source disable; provenance | TI-04.1, TI-04.2, TI-21 |
| 001-T2 stored XSS | Blade `{{ }}`/`x-text` only; ids-only broadcasts; mail templates escape; strict nonce CSP and safe Markdown (§5.2, ADR-0012) | TI-23.2, CSP and SafeMarkdown tests (TASKS T04) |
| 001-T3 SSRF via source URL / redirect / rebinding | `OutboundHttp` (allowlist, SSRF guard with IP pinning, no redirects) | TI-05.1-05.4 |
| 001-T4 SSRF via webhook URL | same gateway, webhook allowlist, check on save and before send | TI-32.4 |
| 001-T5 malicious PoC | no fetch of `exploits.url`; label | TI-13 |
| 001-T6 IOC visited | no code path passes an indicator to `OutboundHttp`; arch test | TI-22 |
| 001-T7 TLP leak (notify/export/enrich/broadcast) | ABAC deny policies; per-user fan-out; export approval | TI-30.2, TI-32.3, TI-40.2-40.4, TI-44.2 |
| 001-T8 API key theft | `SettingsRepository` secrets; HTTP log redaction | TI-43.2 |
| 001-T9 channel auth bypass | channel callbacks with ABAC | TI-30.2 |
| 001-T10 licence breach | licence records; export block; news title+link only | TI-24, TI-41.1-41.3, TI-42 |
| 001-T11 IDOR on user records | owner policy, `#[Locked]` ids in Livewire, `whereAccessible` | TI-31.1 |
| 001-T12 mass assignment | `#[Fillable]` without tenant_id/tlp/user_id/source_id | TI-31.1, TI-40.5 |
| 001-T13 intel-lead panel overreach | AdminGate permission map | ADR-0008 tests |

The full list (T1-T20 and LINDDUN) is in THREATS.md section 3.

## 9. Libraries
Only those MASTER §4 names, each proposed and approved before its install task:
| Library | For | Status |
|---|---|---|
| laravel/reverb | live updates (TI-30) | to install (phase A, Reverb task) |
| laravel/horizon | queue supervision in production | to install (needs Redis; Linux only) |
| Redis (phpredis extension) | queues, Horizon, Reverb scaling | production Linux host only; no Composer package |
| rootshell/cvss-calculator | CVSS 4 scores (TI-11.1) | to install (scoring task); check it exists on Packagist and supports PHP 8.4 first |
| cboxdk/laravel-ssrf | SSRF guard (TI-05.4) | to install (gateway task); same check |
| Laravel HTTP client | thin clients for NVD, OSV, MISP | built in |
| laravel-echo + pusher-js (npm) | browser side of Reverb (MASTER §4 "Echo"; pusher-js is Echo's Reverb transport, approved 2026-12-13) | to install in the Reverb task |
| filament/filament, laravel/pennant | admin, flags | installed |
| (none) for CSP and Markdown | §5.2: a small middleware; `Str::markdown` (league/commonmark ships with Laravel) | no new package (ADR-0012) |

### Decisions (owner, 2026-12-13; these were the open library questions)
1. `pusher-js` (npm): approved, installed with laravel-echo in the Reverb task.
2. Redis client: the `phpredis` extension on the Linux production host, no Composer package. Locally on
   Windows the database queue is used, so no Redis is needed there.
3. Slack and Telegram: plain Laravel HTTP client through `OutboundHttp`; no notification-channel packages.
4. STIX 2.1: bundles built by hand from arrays; no library.
5. RSS/CSAF: `ext-dom`/`SimpleXML` with network and entity loading off and the size cap applied before
   parsing; no feed package.
6. `pg_partman` and `pg_trgm`: checked on the Supabase project at the SB step; the fallback in §1.7 stays.

## 10. Risks and open questions
- Tenancy on (`ABAC_TENANCY=true`) is **not supported for ingested items** in the core: they are stored
  with `tenant_id` null and the kit's tenant guard makes null match nothing. The columns exist for a
  later shared-records rule (a design change with its own ADR). Recorded here, not solved.
- Per-user broadcast fan-out costs one PDP check per eligible user per AMBER/RED item; fine for a
  single-tenant personal app, revisit before multi-tenant use.
- Values in §1.8 and §4 were approved by the owner on 2026-12-13 (ADR-0001, 0002, 0010).
- Risk register: R-14, R-15, R-16 added at this stage; THREATS rows map to R-4 to R-16.

## 11. ADRs
- docs/adr/0001-record-identity-and-newer-wins.md
- docs/adr/0002-priority-rule-and-epss-threshold.md
- docs/adr/0003-sqlite-and-postgres-split.md
- docs/adr/0004-partition-raw-items-and-sightings.md
- docs/adr/0005-tlp-as-abac-classification.md
- docs/adr/0006-reverb-channels-ids-only.md
- docs/adr/0007-morph-aliases-for-item-references.md
- docs/adr/0008-source-management-in-filament.md
- docs/adr/0009-one-outbound-http-gateway.md
- docs/adr/0010-field-limits-and-retention.md
- docs/adr/0011-mitre-attack-catalogue-source.md (stage 3)
- docs/adr/0012-strict-csp-and-safe-markdown.md (stage 3)
- docs/adr/0013-module-structure-and-flag-gating.md (E0)

## 12. Changes accepted at stage 3 (owner, 2026-12-13)
Where TASKS.md differs from §3 or adds to this design. Accepted with the stage 3 task list.

| Change | Instead of | Why |
|---|---|---|
| One migration per task (e.g. `create_kev_entries_table`, `create_advisories_table`, `create_exploits_table`, `create_alerts_table`) | §3's one migration per area (`create_vulnerability_tables` holds only `vulnerabilities`, `vulnerability_aliases`, `vulnerability_metrics`) | Keeps each task under ~300 lines; still additive (TI-54) |
| The TI-23.2 test is three tests: `TI-23.2 escapes script in pages`, `... in broadcasts`, `... in notifications` | §7's single test name | Each lands with the task that builds its output path |
| Pipeline tasks T12-T16 use a test-only `tests/Support/FakeSourceConnector` | real source fixtures from the first task | The pipeline is built before the first connector; real fixtures start with CISA KEV (T23) |
| Social and trending items (cvemon, Mastodon) store link + date + the CVE IDs found, with the CVE ID as the title; no post text | — (not specified) | Q-S3-2; keeps the Q-14 licence decision (TI-24) |
| Cisco uses its public security advisory RSS | MASTER §3 #14 "openVuln" API | Q-S3-3; no OAuth credentials to manage |
| Bluesky Jetstream is deferred, out of the core; no WSS through `OutboundHttp` | MASTER §3 Tier 2 | Q-S3-1; TI-05.1 HTTPS only; listed under "Deferred" in docs/ROADMAP.md |
| MITRE ATT&CK catalogue source | — (§1.4 had no source) | Q-S3-4, ADR-0011 |
| Strict CSP and safe Markdown | — | Q-S3-6, ADR-0012, §5.2 |

`style-src-attr` result from TASKS T04: _to be recorded when T04 runs._

## 13. Modules (E0, approved by the owner 2026-12-13, ADR-0013)
Makes the core module-ready (MASTER §8.6 E0) for TI-50 to TI-56. It adds no requirement beyond MASTER
§11; it fixes how those rules are met. Built in TASKS T01, T02, T02a and T03a.

### 13.1 Layout of a module (TI-50)
| Path | Holds | Loaded |
|---|---|---|
| `app/Modules/<Name>/<Name>ServiceProvider.php` | extends `App\Core\Modules\ModuleServiceProvider`; declares `name()` (kebab-case key), `flag()` (Pennant flag name, `module-<name>`), `idPrefix()` (TI-55, e.g. `TV`) | always registered; boots its parts only as §13.2 says |
| `app/Modules/<Name>/MODULE.md` | from `docs/modules/_template/MODULE.md` | - |
| `app/Modules/<Name>/config/<name>.php` | module settings (TI-56), merged as config key `<name>` | always |
| `app/Modules/<Name>/database/migrations/` | additive migrations only (TI-54) | **always**, whatever the flag (§13.2) |
| `app/Modules/<Name>/routes/web.php` | named routes `<name>.*`, wrapped in `module:<name>` middleware | only when the flag is on globally |
| `app/Modules/<Name>/Livewire/` | Livewire components, namespace `<name>::` | only when on globally |
| `app/Modules/<Name>/Filament/` | Filament resources, pages, widgets | only when on globally |
| `app/Modules/<Name>/Policies/abac.php` | ABAC policies and resource types (§13.3) | always (policies for a disabled module only deny or are never reached) |
| `app/Modules/<Name>/{Models,Actions,Jobs,Listeners}/` | optional, module-local | - |
| `tests/Modules/<Name>/` | the module's Pest tests (namespace `Tests\Modules\<Name>`) | default suite (TI-55: CI runs everything) |

Tests live under `tests/`, not inside `app/Modules/<Name>/` as TI-50 lists them: the Pest/phpunit
suites, `autoload-dev` and the test-writer hook all work on `tests/` (owner decision Q1, ADR-0013).
`ModuleRegistry` lists the module providers from `config/modules.php` (`providers` list), so a module is
added by one config line, never by editing core code.

### 13.2 Flag gating (TI-52; owner decision Q2, ADR-0013)
Each module has one Pennant flag declared in `config('admin-panel.features')` (default `false`) and
toggled on the existing Feature flags page (`features.manage`), resolved user > tenant > global > default
by `App\Admin\Features\FeatureFlags`.

| Flag state | Routes | Menus / Filament | Livewire | Jobs and schedule | Channels |
|---|---|---|---|---|---|
| Off globally (environment) | not registered | not registered | not registered | schedule entries not registered; a queued module job is dropped in `handle()` | not registered |
| On globally, off for the tenant or user | registered; `module:<name>` middleware answers **404** | hidden for that user | component mount answers 404 | job checks the flag for its scope and is dropped | callback denies |
| On | registered | shown (subject to ABAC and AdminGate) | yes | runs | callback runs its ABAC check |

Routes are registered at boot, before the user or tenant is known, so a tenant-level "off" cannot remove
routes; it hides them behind a 404 instead. A global "off" removes everything. Migrations always run,
whatever the flag (owner decision Q3), so switching a module on needs no deploy (TI-56); they are
additive only (TI-54, T03 guard covers `app/Modules/*/database/migrations` too).

### 13.3 ABAC registration (TI-53)
- The provider merges `Policies/abac.php` (same shape as `config/abac.php` `policies`) into the policy
  repository, and registers its `ProtectedResource` models' morph aliases. The kit simulator lists
  resource types from the morph map (`App\Admin\AccessControl\Simulator::resourceTypes()`), so a
  registered module appears there with no simulator change.
- An action with no allow policy is denied (kit decision order, step 7). Module policies cannot weaken
  the core's deny policies (deny wins).
- `php artisan abac:validate` (CI, T10) validates merged module policies too.

### 13.4 Module boundary (TI-50 arch rule)
`App\Modules` (and the test-only `Tests\Support\Modules`, so the rule is proven before a real module
exists) may use, from the app:
- `App\Core\Contracts\*`, `App\Core\Events\*`, `App\Core\Modules\ModuleServiceProvider`;
- the value objects in contract signatures: `App\Core\Sources\{Cursor,RawBatch,RawPayload,Licence}`,
  `App\Core\Records\*`;
- the kit's public ABAC API: `App\Authorization\Contracts\*`, `App\Authorization\Concerns\*`;
- `App\Models\User`.

Nothing else from `App\Core`, `App\Actions`, `App\Jobs`, `App\Livewire`, `App\Admin` or `App\Models`.
Laravel, Livewire, Filament and Pennant are allowed. Core items are referenced by morph alias and id
(ADR-0007) and reached through events.

### 13.5 Contracts, events and versioning (TI-51)
| Contract | Main method (final signatures fixed in T01 and recorded here) | First core user |
|---|---|---|
| `SourceConnector` | §2.1 | T12, T23 |
| `Enricher` | `enrich(ItemRef $item): void` | T76 |
| `Scorer` | `score(ItemRef $item): ScoreResult` | T36 |
| `Matcher` | `match(ItemRef $item): iterable<MatchResult>` | T48 |
| `Notifier` | `send(Alert $alert, AlertTarget $target): void` | T49, T82 |
| `Exporter` | `export(iterable<ItemRef> $items, AccessSubject $as): ExportResult` | T85 |
| `Importer` | `import(ImportSource $source): ImportResult` (no core implementation; TVM) | - |
| `DashboardWidget` | `key(): string`, `render(AccessSubject $as): View` | T39 |

Events (`ItemPublished`, `ItemRescored`, `AlertRaised`, `TriageChanged`, `AssetChanged`, `FindingOpened`,
`FindingClosed`) carry ids and scalars only (ADR-0006).

Versioning:
- Every contract and event declares `public const VERSION = 'MAJOR.MINOR'` (start `1.0`).
- An additive change (a new optional method in a new interface, a new optional event field) is a MINOR
  bump.
- A breaking change (changed or removed method, signature, or event field) is a MAJOR bump. It needs an
  ADR, and the old version is kept, marked `@deprecated` with the ADR number, for one release; it is
  removed in the release after (CHANGELOG notes both).
- Each MODULE.md records the contract and event versions it was built against.

### 13.6 Generator (TI-50)
`php artisan make:ti-module <Name> --no-interaction` creates the §13.1 skeleton from `stubs/ti-module/*`,
a `tests/Modules/<Name>/` starter test, the flag entry instructions and the provider line for
`config/modules.php` (printed, not written into core config). Its MODULE.md is
`docs/modules/_template/MODULE.md` with `{{Name}}`, `{{name}}` and `{{PREFIX}}` filled in: the only
template, no copy in `stubs/`. It refuses a name that is not StudlyCase or that already exists. The
generated module is off by default and passes §13.4.

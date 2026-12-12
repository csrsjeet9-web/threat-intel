# Threat Intelligence Live Updates: PHP stack, libraries and reference repos

*Researched 2026-12-11 for the BLUEPRINT.md stack (Laravel 13, Livewire 4 starter kit, Filament 5, Supabase Postgres, ABAC module, Pest/PHPStan, GitHub Actions security CI).*

**How the facts were gathered:**
- Package versions, dates, licences and download counts come from the Packagist API (read 2026-12-11).
- Repo stars come from github.com pages via WebFetch; those pages were cached between 2026-10 and 2026-12. The GitHub API was blocked in this session, so last-commit dates could not be read. Activity is judged from release posts and registry dates.
- **[U]** means unverified: it comes from memory or a secondary source and needs checking before you rely on it.
- nvd.nist.gov docs pages could not be read (JS-only and proxy-blocked). The NVD API details below are therefore **[U]**.

---

## 0. Version baseline (verified)

| Component | Current | Notes |
|---|---|---|
| Laravel | 13.x (released 2026-03-17; PHP 8.3–8.5; security fixes until 2028-03-17) | Adds queue routing (`Queue::route`), job attributes (`#[Tries]`, `#[Backoff]`, `#[Timeout]`), `PreventRequestForgery`, pgvector query support and the AI SDK |
| Livewire | v4.4.12 (2026-12-07) | |
| Filament | v5.12.5 (2026-12-06) | |
| laravel/reverb | v1.15.0 (2026-12-08) | Supports Laravel 12 and 13 |
| laravel/horizon | v5.52.0 (2026-11-16) | Needs Redis |

---

## 1. Real-time delivery

### Options compared

| Option | How it works | Fit for this app | Cost / ops |
|---|---|---|---|
| **Laravel Reverb + Echo** (recommended) | A first-party WebSocket server that speaks the Pusher protocol. `php artisan install:broadcasting` sets it up. Events implement `ShouldBroadcast`. Echo subscribes in JS. Livewire 4 listens with `#[On('echo:channel,Event')]`, or with `getListeners()` and `echo-private:` / `echo-presence:` keys. | Best fit: push new IOCs, CVEs and alerts instantly; private channels are authorised by ABAC in `routes/channels.php` | Free and self-hosted. One long-running process (Supervisor). Pulse cards show connections and messages. |
| **Livewire `wire:poll`** | The component re-renders every N seconds (default 2.5s; `.15s`, `.visible`, `.keep-alive`). Background tabs are throttled about 95%. | Fine for an MVP or low-traffic widgets such as feed health or counters. No extra infra. | Each poll is a full HTTP request and DB query, which scales badly with many users. |
| **SSE** (`response()->eventStream()`, Laravel 12+; `laravel/framework#54776` made the event name and end message configurable) | One-way stream over HTTP | Works for a single "live ticker", but **each open stream holds a PHP-FPM worker**. Only viable with Octane/FrankenPHP or a small user base. Nginx needs `X-Accel-Buffering: no`. | No extra server, but worker exhaustion is a risk |
| **Pusher Channels** (`pusher/pusher-php-server` 7.3.0, 2026-08) | Hosted, same protocol as Reverb | Drop-in alternative if you don't want to run Reverb | Paid per connection/message |
| **Ably** (`ably/laravel-broadcaster` v1.1.1, 2026-12-07) | Hosted, with its own Laravel broadcaster | As above. Offers message history and rewind **[U]**. | Paid |
| **Supabase Realtime** | No maintained PHP realtime client exists: `supabase/supabase-php` is v0.0.3 from 2023, so it is stale. The server can publish through REST `POST /realtime/v1/api/broadcast` (or `realtime.send()` and `realtime.broadcast_changes()` in a Postgres trigger). Browsers subscribe with supabase-js. | **Not recommended here.** It needs supabase-js and Supabase Auth JWTs in the browser plus RLS on `realtime.messages`, so authorisation would live outside Laravel's ABAC. That conflicts with the blueprint (Laravel owns auth; Data API off; private schema). | Messages are kept 3 days. A client must connect once a day before DB broadcasts work (the day's partition is created on connect). |

### Reverb in production (from the Laravel 13 Reverb docs)

| Topic | Note |
|---|---|
| Scaling | `REVERB_SCALING_ENABLED=true` plus a central Redis: servers fan messages out over pub/sub. Put the nodes behind a load balancer. Run `pulse:check` on one node only. |
| New in Laravel 13 era | `REVERB_SCALING_DRIVER=database` scales through a Postgres or MySQL table instead of Redis (polling, roughly tens of ms extra latency). Suits moderate volume. Source: Deploynix/dev.to article **[U: confirm in Reverb changelog]**. |
| More than 1,000 connections | Install `ext-uv` (`pecl install uv`). `stream_select` caps out at about 1,024 open files. |
| OS limits | Raise `ulimit -n` (limits.conf), Supervisor `minfds`, and nginx `worker_rlimit_nofile` / `worker_connections`. Also check `ip_local_port_range`. |
| Proxy | Nginx must pass both `/app` (WebSocket) and `/apps` (HTTP API). Separate `REVERB_SERVER_HOST/PORT` (bind) from `REVERB_HOST/PORT` (public, 443). |
| Restart | Run `reverb:restart` on every deploy, because it is a long-running process. |
| Security | Set `allowed_origins` (not `*`). Keep `REVERB_APP_SECRET` server-side. Use private channels for everything except public-TLP feeds. |

### Hosting

| Host | Reverb story |
|---|---|
| **Laravel Cloud** | Managed Reverb clusters, sized by max concurrent connections. Env vars are injected automatically. Detaching a cluster does not stop billing. |
| **Forge** (VPS) | One-click Reverb daemon. Nginx is configured for `/app` and `/apps` by default. Add Redis on the same box or a managed one. |
| **Plain VPS / Docker** | Run Supervisor with `reverb:start`, `horizon` and `schedule:work`. Behind TLS-terminating nginx. |

**Design advice for this app:**
- **Broadcast minimal payloads**, such as `{id, type, tlp, severity}`. Have the Livewire component re-query through the ABAC-filtered scope. This keeps TLP:AMBER/RED content from leaking through a channel that was authorised too broadly.
- Use `ShouldDispatchAfterCommit`, so clients never fetch a row that hasn't been committed yet.
- **Coalesce bursts.** A single NVD sync can produce thousands of rows, so batch them into a "N new items" event every few seconds rather than one event per row.
- Channels: `tenant.{id}.feed` (ABAC: tenant member) and `user.{id}.alerts` (owner only). There is no public channel unless TLP:CLEAR content is deliberately exposed.

---

## 2. Ingestion pipeline

### Building blocks

| Concern | Laravel tool | Notes |
|---|---|---|
| Schedule | `Schedule::job(new SyncNvd)->everyFifteenMinutes()->withoutOverlapping()->onOneServer()` | `onOneServer` needs a shared cache lock (Redis or DB) |
| Queues | Horizon with Redis; separate queues for `ingest`, `enrich`, `notify` and `broadcast` | **Supabase gives no Redis.** Add Redis or Valkey (Forge, Cloud KV or Upstash). The `database` queue on Postgres works without Horizon. |
| Rate limits | `RateLimiter::for('nvd', …)` with the `RateLimited` job middleware; `Redis::throttle()`; `ThrottlesExceptions`; `spatie/laravel-rate-limited-job-middleware` 2.9.0 | One limiter per upstream API key |
| HTTP | `Http::timeout(20)->connectTimeout(5)->retry(3, fn($n)=>…, throw: false)`; honour `Retry-After`; `->withOptions(['stream'=>true])` for big files | Wrap in the SSRF guard (section 5) |
| Job safety | `ShouldBeUnique` (key = source + cursor), `#[Tries]`, `#[Backoff]`, `#[Timeout]` (Laravel 13 attributes), `WithoutOverlapping` | Store a per-source **cursor** (`last_modified`) in a `feed_runs` table |
| Idempotent upsert | `Model::upsert($rows, uniqueBy: ['type','value_hash'], update: [...])`, or raw `INSERT … ON CONFLICT (…) DO UPDATE SET … WHERE excluded.source_modified > t.source_modified` | The `WHERE` stops older data from overwriting newer data |
| Postgres extras | `tpetry/laravel-postgresql-enhanced` 3.11.0 (1.0k★, MIT): generated columns, GIN/GiST and partial indexes, `inet` types | Pairs well with Laravel 13 migrations |
| Health | `spatie/laravel-health` 1.42.0: check queue backlog, Horizon, schedule heartbeat and feed staleness | Show the results in the Filament monitoring page |

### Normalisation and deduplication of IOCs and CVEs

| Type | Normalise to | Dedup key |
|---|---|---|
| IPv4/IPv6 | `inet_pton` then canonical text; store in a Postgres `inet` column | `(type, value)` |
| CIDR | `cidr` column with a GiST index (fast "contains IP" lookups) | `(type, value)` |
| Domain | Lower-case, strip trailing dot, IDN to punycode (`idn_to_ascii`), refang first (`[.]` becomes `.`) | `(type, value)` |
| URL | Refang (`hxxp`, `[:]`), lower-case scheme and host, strip default port, keep path and query as given; never resolve it | `(type, sha256(value))` |
| Hashes | Lower-case hex; type by length (32/40/64 = MD5/SHA1/SHA256) | `(type, value)` |
| Email | Lower-case the domain part only | `(type, value)` |
| CVE | Upper-case `CVE-YYYY-NNNN+`, validated by regex | `cve_id` primary key |

**Schema notes:**
- `indicators` holds one row per unique value.
- `sightings` holds one row per (indicator, source, seen_at); this is the high-volume table.
- `cves` stores the raw record as `jsonb` plus extracted columns: CVSS vectors and base scores, EPSS score and percentile, `kev` bool and date, CWE, vendor and product.
- Full text: a generated `tsvector` column (`to_tsvector('simple', title||' '||description)`) with a GIN index. Use `simple`, not `english`, so tokens like CVE IDs and product names aren't stemmed. Add `pg_trgm` for substring search on domains and URLs.
- JSONB: GIN `jsonb_path_ops` on `raw`, for ad-hoc queries on vendor fields.
- **False-positive filter:** load the MISP warninglists (CC0) into a table and tag matches as `known_benign` before alerting.

### Partitioning and retention

| Item | Recommendation |
|---|---|
| `sightings`, `events_log` | Native range partitioning by month. **`pg_partman` is a supported Supabase extension** (docs page confirmed). Use `pg_cron` or the Laravel scheduler to call `partman.run_maintenance()`. |
| Retention | Drop sighting partitions older than N months (cheap). Expire `indicators` by `last_seen` plus a per-type TTL (IPs short, hashes long). |
| Supabase limits | The free tier pauses after 7 idle days and has no backups (already in the blueprint). Use the session pooler on port 5432: transaction pooling (6543) breaks prepared statements and LISTEN **[U]**. |

### Notifications and per-user alert rules

| Channel | Package | Version / date | Notes |
|---|---|---|---|
| Mail | core | | Use the blueprint's safe templates. Defang every IOC. |
| Slack | `laravel/slack-notification-channel` (891★) | | Block Kit messages; webhook URL stored encrypted |
| Telegram | `laravel-notification-channels/telegram` (1.1k★) | 8.0.0, 2026-08-24, L12/13 | Bot token encrypted |
| Webhooks | `spatie/laravel-webhook-server` (1.1k★) | 4.0.0, 2026-10-20, **requires L13 and PHP 8.4** | Signs payloads (HMAC), retries with backoff. Run the target URL through the SSRF guard. |
| In-app | `database` notification plus a broadcast on `user.{id}.alerts` | | Filament also has database notifications |

**Alert rules:**
- Store each rule as JSON conditions, for example `{"all":[{"attr":"cve.cvss","op":">=","value":9},{"attr":"cve.kev","op":"=","value":true},{"attr":"cve.vendor","op":"in","value":["fortinet"]}]}`. **Reuse the ABAC module's safe JSON condition evaluator**, so nothing is executed as code.
- Evaluate rules in an `EvaluateAlertRules` job after each upsert batch.
- Dedupe with an `alert_deliveries (rule_id, subject_type, subject_id)` unique key.
- Before sending, run the ABAC/TLP check against **the recipient and the channel** (see section 5).

---

## 3. PHP libraries (Packagist, read 2026-12-11)

| Need | Package | Version / date | Licence | Stars / installs | Verdict |
|---|---|---|---|---|---|
| CVSS 2 / 3.x / **4.0** | `rootshell/cvss-calculator` | 1.5.1, 2025-07-03, PHP ≥8.2 | MIT | 2★, 161k installs | **Use it.** Parses vectors and calculates scores. Pin it and add Pest tests against FIRST examples. Watch for staleness (17 months without a release). |
| CVSS 3.1 only | `security-database/cvss` | v2.2, 2020 | Apache-2.0 | 10★ | Stale; skip |
| Multi-source vuln lookup | `gumslone/laravel-vulns` | v1.23.4, 2026-12-08 | MIT | 0★, ~865 installs | Claims OSV, NVD, GHSA, MITRE, EUVD, CVE-Search, VulnCheck and more. **Very new, single maintainer.** Read it for ideas rather than depending on it. |
| Composer advisories | `mteu/advisory-matcher` | 0.3.1, 2026-12-09 | MIT | small | Matches installed packages against Packagist/OSV advisories. Only relevant if you scan SBOMs. |
| CPE parsing | `pacificsec/cpe` | 1.0.1, 2018 | MIT | | Stale; write a small CPE 2.3 parser instead |
| STIX 2.1 / TAXII 2.1 | **No PHP library found** on Packagist (searched stix, stix2, taxii) | | | | **Build a thin layer.** STIX 2.1 is plain JSON, so use DTOs for `indicator`, `vulnerability`, `attack-pattern`, `relationship` and `bundle`, validated against the OASIS JSON schemas. TAXII 2.1 is REST: discovery, then api-root, then `collections/{id}/objects?added_after=…` with `Accept: application/taxii+json;version=2.1` and the `next` cursor. Python reference implementations: `taxii2-client` and `stix2`. |
| MISP | **No maintained PHP client found.** PyMISP is the reference client. | | | | Call the MISP REST API directly with `Http::withHeaders(['Authorization'=>$key,'Accept'=>'application/json'])`. Use `/events/restSearch` and `/attributes/restSearch` with `timestamp` and `returnFormat=json`. MISP feeds (manifest.json plus event JSON) can be pulled without an account. |
| NVD / OSV / KEV / EPSS | No dedicated maintained PHP clients | | | | Use Laravel `Http` directly; each is a few endpoints (table below) |
| ATT&CK | No PHP lib | | | | Import `mitre-attack/attack-stix-data` `enterprise-attack.json` (STIX 2.1) on a schedule. **The current version is v20.1 (2026-10-13).** ATT&CK Terms of Use apply. |
| VirusTotal | `monaz/vt-php-api3` (v0.1-beta, 2022); `jayzeng/virustotalapi` (v2 API, 2017) | | MIT | | Both are stale, so call the VT v3 REST API directly |
| AbuseIPDB | `abuseipdb/laravel` | 2.0.1, 2026-03-19, L13 | MIT | 11★ | Official. OK for IP enrichment. |
| Shodan | `jtet/shodan-api`, `aglavas/shodan-php-rest-api` | | | tiny | Call the API directly |
| SSRF guard | `cboxdk/laravel-ssrf` | v1.5.0, 2026-09-29, L12/13, PHP 8.4 | MIT | 7★, ~9k/month | **Preferred** (details in section 5) |
| SSRF guard | `securized/laravel-ssrf` | 1.2.0, 2026-11-25, PHP 8.4 | MIT | 16★ | Alternative: `Http::ssrf()` macro, optional DNS pinning, re-checks on redirect |
| SSRF validator | `craftcms/url-validator` | 1.2.0, 2026-10-09 | MIT | 280k/month | Framework-agnostic validation only; doesn't pin the connection |
| Filament security widgets | `johnrivera7/filament-cybersecurity`, `alizharb/filament-activity-log` (F4/F5) | | | small | Use as UI inspiration only. The blueprint already has an audit log. |

### Upstream data sources (for the HTTP jobs)

| Source | Access | Notes |
|---|---|---|
| NVD CVE API 2.0 | `services.nvd.nist.gov/rest/json/cves/2.0`, `apiKey` header | **[U]** About 5 requests per 30s without a key, about 50 with one. `lastModStartDate`/`lastModEndDate` window of 120 days at most; `resultsPerPage` up to 2000. **Verified:** since 2026-04-15 NIST enriches only KEV CVEs, federal-use software and EO 14028 "critical software". Other CVEs are marked "Lowest Priority", and NIST no longer adds its own score where the CNA gave one. **So don't rely on NVD alone for CVSS or CPE.** |
| CVE List V5 | `CVEProject/cvelistV5` (3.4k★): git pull, or hourly delta zips and a daily baseline zip | The authoritative CNA and ADP data. Records update about every 7 minutes. CISA Vulnrichment ADP (SSVC, KEV, CWE, CVSS) is embedded in each record. |
| CISA Vulnrichment | `cisagov/vulnrichment` (879★, CC0) | SSVC decision points per CVE |
| CISA KEV | `cisagov/kev-data` (CC0): `known_exploited_vulnerabilities.json` | Updated on weekdays when the catalogue changes |
| EPSS | `api.first.org/data/v1/epss?cve=…` and a daily CSV | **[U]** Rate limits not checked |
| OSV | `api.osv.dev/v1/query` and `/v1/querybatch`; GCS bulk zips | Package-ecosystem vulnerabilities |
| abuse.ch (ThreatFox, URLhaus, MalwareBazaar) | **`Auth-Key` header mandatory since 2025-06-30** (free account) | Terms of use apply to the data |
| CISA AIS | TAXII 2.1; requires enrolment | Gives you a real TAXII target to test against |

---

## 4. Open-source platforms and dashboards worth studying

Stars are from github.com page snapshots (Oct–Dec 2026).

| Repo | Stack | Stars | Licence | Activity | What to reuse (ideas, not code, where the licence is AGPL or BSL) |
|---|---|---|---|---|---|
| [MISP/MISP](https://github.com/MISP/MISP) | **PHP (CakePHP 2)**, MySQL, Redis | 6.6k | AGPL-3.0 | Very active: 2.5.50 (2026-10-09); **v3.0 early access 2026-10-16**; MISP-STIX 2026.11.12 | The event/attribute/object model, **sharing groups and distribution levels**, taxonomies (TLP, PAP), the correlation engine, `restSearch` filter semantics, feed format. The code is AGPL, so don't copy it into a non-AGPL app. |
| [MISP/misp-warninglists](https://github.com/MISP/misp-warninglists) | JSON data | 659 | CC0 | Active | **Import directly** for false-positive filtering (top domains, cloud ranges, RFC 1918, scanners) |
| MISP taxonomies and galaxies | JSON data | n/a | CC0 / BSD-2 **[U]** | Active | TLP 2.0 / PAP machine tags; threat-actor and malware clusters |
| [OpenCTI-Platform/opencti](https://github.com/OpenCTI-Platform/opencti) | Node/TS, GraphQL, ElasticSearch/OpenSearch, Redis, RabbitMQ | 10.5k | Apache-2.0 (CE); separate EE licence | Active | A STIX 2.1-native knowledge-graph data model, the connector architecture (one worker per feed), marking definitions for TLP on every object |
| [intelowlproject/IntelOwl](https://github.com/intelowlproject/IntelOwl) | Python/Django, Celery | 4.8k | AGPL-3.0 | Active **[U: release date not read]** | The analyzer/connector plugin pattern for enrichment, per-analyzer rate limits and TLP gating of analyzers (it won't send TLP:RED observables to external services). **Copy that rule.** |
| [yeti-platform/yeti](https://github.com/yeti-platform/yeti) | Python | 2.0k | Apache-2.0 | Active **[U]** | Linking observables, entities and indicators; DFIR-oriented |
| [opencve/opencve](https://github.com/opencve/opencve) | Python/Django | ~3.0k | Page shows **Business Source License** for current versions **[U: confirm; v1 was MIT]** | Active | Closest functional twin. Vendor/product subscriptions, change history per CVE, email/webhook/Slack notifications, reports. Copy the UX. |
| [cve-search/cve-search](https://github.com/cve-search/cve-search) | Python, MongoDB | 2.7k | AGPL-3.0 | Maintained **[U]** | Local CVE mirror and CPE search approach |
| [vulnerability-lookup/vulnerability-lookup](https://github.com/vulnerability-lookup/vulnerability-lookup) (CIRCL) | Python/Flask, Kvrocks, Valkey | 597 | AGPL-3.0 | Active | Cross-source correlation (NVD, CSAF, OSV, GHSA), **sightings** (seen/exploited/patched), RSS feeds |
| [cisagov/vulnrichment](https://github.com/cisagov/vulnrichment) | Data | 879 | CC0 | Active | SSVC fields to show next to CVSS, EPSS and KEV |
| [mitre-attack/attack-stix-data](https://github.com/mitre-attack/attack-stix-data) | STIX 2.1 data | 746 | ATT&CK ToU | v20.1 | Technique/actor mapping |
| [TheHive-Project/TheHive](https://github.com/TheHive-Project/TheHive) | Scala | 4.0k | AGPL-3.0 | **Archived 2026-10-26** (now commercial via StrangeBee) | Historical reference only |
| [hslatman/awesome-threat-intelligence](https://github.com/hslatman/awesome-threat-intelligence) | List | n/a | | | Feed discovery |

**"Threat intel dashboard Laravel" repos:**
- Searches found **no maintained Laravel or Livewire TI dashboard of note.**
- Hits were tiny Node/Python projects, for example `subrat243/Intelify` (FastAPI/React, 0★, but a useful feed list and IOC-merge idea) and `ashiroodi/threatfeed` (Python plus GitHub Actions, 0★, ThreatFox fetch, defang, publish).
- `ASHDEX/FreeIntelhub` is Node/Express (MIT).
- **So this app fills a gap.** Design from MISP and OpenCTI concepts, with OpenCVE UX.

---

## 5. Security for a TI app

| Risk | Control |
|---|---|
| **SSRF** via admin-added feed URLs, webhook targets and TAXII roots | Use `cboxdk/laravel-ssrf` `Http::ssrf()`. It resolves once and pins with `CURLOPT_RESOLVE` (TLS stays valid), checks the connected IP, follows no redirects, and blocks private/reserved/CGNAT/metadata IPs (169.254.169.254, fd00:ec2::254, 100.100.100.200…), IPv6 transition forms, decimal/hex IPv4, credentials in URLs and non-http schemes. **Caveat: an `HTTP_PROXY` defeats pinning.** Also add **network egress rules** and an allowlist of feed hosts. Validate on save (`PublicUrl` rule) **and** at send time. |
| **Never visiting IOCs** | The app never fetches, resolves or screenshots indicator values. Enrichment goes only through third-party APIs (VT, AbuseIPDB, Shodan), never direct connections. No link unfurling in Slack or Telegram messages (`unfurl_links=false`, Telegram `disable_web_page_preview`). There is no "check URL" button that runs server-side. If you ever need detonation, use a separate sandbox with its own egress. |
| **Safe rendering (defang)** | Display defanged values everywhere (UI, email, Slack, exports by default): `http` becomes `hxxp`, `.` becomes `[.]` in hosts, `@` becomes `[@]`. Store the canonical (refanged) value; defang in a Blade component and a `Defang` helper with Pest tests. Never render an IOC inside `href` or `src`. Always use `{{ }}` (escaped), never `{!! !!}`. A strict CSP; `rel="noopener noreferrer"` on any external reference links (for example to NVD). Treat feed text (descriptions, titles) as hostile, because XSS can sit in CVE descriptions. Use Markdown rendering only with HTML disabled. |
| **Hostile feed content** | Size caps and streaming for zips (CVE baseline, NVD), with a zip-bomb ratio check. Set `json_decode` depth and flags (`JSON_THROW_ON_ERROR`). For XML (some CSAF and RSS feeds), libxml2 ≥2.9 disables external entities by default; never pass `LIBXML_NOENT`. Validate STIX against its schema before upserting. |
| **API key storage** | Use Laravel `encrypted` casts on `feed_sources.credentials` (APP_KEY; rotate with `APP_PREVIOUS_KEYS`). Keys are write-only in Filament (the blueprint's typed settings), never logged (`Http` logging redaction) and never broadcast. One key per upstream, with its own rate limiter. Optionally use Supabase Vault for DB-side secrets **[U]**. Gitleaks and secret scanning are already in CI. |
| **TLP 2.0 mapped to ABAC** | Make `tlp` (CLEAR/GREEN/AMBER/AMBER+STRICT/RED) and optionally `pap` attributes on every indicator, CVE note, report and sighting. The ABAC rules are in the next table. |
| **Leakage via side channels** | Broadcast only IDs (section 1). Alert rules and exports run the same ABAC check. Search counts and autocomplete use the SQL-filtered scope (the blueprint already filters lists in SQL). The audit log records every TLP:AMBER+ view and export. |
| **Upstream compromise or poisoning** | Record provenance per sighting (source and confidence). A per-source kill switch (a Pennant flag). Warninglist filtering before alerting. Rate-limit alert fan-out. |
| **CI** | The blueprint's Semgrep `p/php`, Gitleaks, OSV-Scanner, ZAP baseline and SHA-pinned actions. Add Pest tests for the SSRF guard (metadata IP, rebinding mock, redirect), defang and TLP rules. |

**TLP rules for the ABAC policy** (FIRST TLP 2.0 definitions; "community" = tenant plus partner groups):

| TLP | Who may view | Notification channels allowed | Export / share |
|---|---|---|---|
| CLEAR | Any authenticated user (optionally public) | All | Yes |
| GREEN | Same tenant, or groups flagged `community` | All internal channels; not public webhooks | Within the community |
| AMBER | Same tenant **and** an access-list entry or role need-to-know | Email and in-app only, to permitted users; no Slack/Telegram unless the workspace is marked org-internal | Within the org; clients only if the access list allows |
| AMBER+STRICT | Same tenant only (no partner groups) | Email and in-app only | Within the org only |
| RED | Named individuals on the record's access list only (deny everyone else, including admins, unless listed) | In-app only | Never |

**How it maps to the ABAC module:**
- These are deny-by-default rules on `resource.tlp`, `user.tenant_id`, `user.groups` and `action` (`view`, `export`, `notify`, `share`), plus `environment.channel` for notify.
- Per-record access lists cover AMBER and RED.
- "A sharer can't grant more than they hold" already matches TLP's rule against redistribution.
- Enrichment analyzers must also check TLP before sending any value to a third-party API: no TLP:AMBER+ or RED values go to VirusTotal (the IntelOwl pattern).

---

## Open items to verify before the spec
1. NVD API 2.0 rate limits and date-window limits (docs couldn't be read here).
2. The Reverb `database` scaling driver: confirm the version and config keys in the laravel/reverb changelog.
3. OpenCVE's current licence (BSL vs MIT) if any of its code is considered.
4. EPSS API rate limits; Supabase Vault's suitability alongside Laravel encryption.
5. Last-commit dates for the repos in section 4 (the GitHub API was blocked).

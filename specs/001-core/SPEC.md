# SPEC 001: Threat Intelligence Live Updates, core release

Status: Approved (2026-12-13)            <!-- Draft -> Approved (by the user) -> Done -->
Owner: repo owner   Created: 2026-12-13   Related: docs/MASTER.md (v2, 2026-12-12) §1, §2, §6, §7, §11; docs/BRIEF.md (approved 2026-12-13); docs/ROADMAP.md item 1

This file is the stage 1 spec that MASTER-PROMPT S1 calls `docs/SPEC.md` (BRIEF §7 decision).
Every requirement here comes from MASTER.md. The owner's answers to the stage 1 questions
(Q-1 to Q-25, 2026-12-13) are applied below and recorded under **Decisions**. One spec covers
TI-01 to TI-56; delivery is phased in TASKS.md (phases A, B, C: Q-25).

## Brief
From docs/BRIEF.md §1 (quoting MASTER §1):

> A web app that shows, **as they happen**, the latest information-security **threats and
> vulnerabilities** from trustworthy sources. It ranks them by real risk and tells each user when
> something affects **their** systems. Everything shown must be traceable to its source, used within
> that source's licence, and shared only within its TLP label.

Context (BRIEF §2): personal / learning use, not sold, so `APP_COMMERCIAL=false`. Single-tenant
(`ABAC_TENANCY=false`).

## Problem
New CVEs, KEV additions, EPSS rises, IOCs, advisories and research appear across dozens of sources,
each with its own format, rate limits, licence and sharing rules. Today the owner has no single place
that collects them, ranks them by real risk, says when one affects their own systems, and keeps
every item inside its licence and TLP label.

## Users and roles
Source: MASTER §1, BRIEF §3. Built on the kit's ABAC module (docs/kit/ACCESS-CONTROL.md) and admin
panel (docs/kit/ADMIN-PANEL.md). Each feed role includes everything the role above it can do.

| Role | Description (MASTER §1, with decisions applied) |
|---|---|
| Guest | Not signed in. Sees nothing (ABAC default deny). |
| Viewer | Sees TLP:CLEAR and GREEN items within their tenant; manages their own watchlist and alerts |
| Analyst | Viewer, plus: sees AMBER items on access lists, adds curated items (LinkedIn or news link-outs), changes triage status with a reason ("notes", Q-4) |
| Intel lead | Analyst, plus: approves AMBER exports (Q-5), raises or lowers a TLP label, enables/disables sources and sets intervals (Q-8), sees RED items when named on them, exports STIX (only role that may: Q-2) |
| Admin (the kit's 4 admin roles: super-admin, security-admin, support, config-admin) | Admin panel only: sources and API keys, feature flags, users, ABAC policies, audit (split per docs/kit/ADMIN-PANEL.md §4). Sees feed items only when also holding a Viewer, Analyst or Intel lead role (Q-6). |

Tenancy: single-tenant by default (`ABAC_TENANCY=false`); switching it on gives MSSP or
multi-organisation use (MASTER §1).

## User stories
Each story restates MASTER §1 and the TI IDs it groups; it adds no capability.

- **US-1** As a Viewer, I want new and changed vulnerabilities and threats to appear on my dashboard
  as they happen, ranked Act / Attend / Track, so that I see what matters first. (TI-01 to TI-05,
  TI-10 to TI-13, TI-20 to TI-24, TI-30)
- **US-2** As a Viewer, I want to register my assets and watch rules and be alerted when an item
  matches them, so that I learn when something affects my systems. (TI-31, TI-32)
- **US-3** As an Analyst, I want to triage items and add curated items, so that the team's
  assessment is recorded and LinkedIn or news finds can be shared. (TI-33, TI-45)
- **US-4** As an Intel lead, I want to manage TLP labels, AMBER export approvals, sources and STIX
  export, so that intelligence is shared only within its TLP and licence. (TI-40, TI-41, TI-43, TI-44)
- **US-5** As an Admin, I want to manage source keys, feature flags, users, ABAC policies and see
  source health and audit, so that the system runs safely. (TI-04, TI-42, TI-43, TI-52, TI-53)
- **US-6** As the owner, I want new capabilities added as modules without rewriting the core, so
  that the app can grow. (TI-50 to TI-56)
- **US-7** As anyone, I want every item to be traceable to its source, used within that source's
  licence and shown only within its TLP label. (MASTER §1 intent; TI-10, TI-40, TI-41)

## Acceptance criteria (EARS)
The AC IDs are the TI IDs from MASTER §2 and §11 (stable, per MASTER). Where one TI holds several
separately testable conditions it is split into `TI-xx.n`, and test names use the sub-ID (Q-1).
Each criterion names its **Source** (MASTER section, plus the decision that clarifies it) and the
ASVS IDs it carries. Example test name: `TI-04.2 keeps earlier data when volume is 6x the median`.

### Ingestion (MASTER §2 "Ingestion")
- **TI-01** WHILE a source is enabled THE SYSTEM SHALL fetch it on its own configured schedule, and
  IF a fetch would start sooner than that source's `min_interval` after the previous one THEN THE
  SYSTEM SHALL not run it (e.g. ransomware.live at most every 30 minutes; EUVD and NVD within their
  rate limits). Source: MASTER §2 TI-01, §3. ASVS: V15.2.2.
- **TI-02.1** WHEN a source returns data THE SYSTEM SHALL store the raw payload before turning it into
  typed records. Source: MASTER §2 TI-02, §4.
- **TI-02.2** WHEN the same raw input is processed twice THE SYSTEM SHALL produce the same rows
  (idempotent: no duplicates, no changed values). Source: MASTER §2 TI-02. ASVS: V2.3.3.
- **TI-03.1** WHEN a record arrives whose identity already exists THE SYSTEM SHALL update the stored
  record only if the incoming `modified_at` is newer than the stored one, and otherwise leave it
  unchanged ("newer wins"). Identity per record type and the missing/equal `modified_at` case are
  decided at design (Q-11). Source: MASTER §2 TI-03.
- **TI-03.2** WHEN records for the same vulnerability arrive under different identifiers (CVE, EUVD,
  GHSA, vendor IDs) THE SYSTEM SHALL merge them as aliases of one vulnerability. Source: MASTER §2 TI-03.
- **TI-04.1** IF a fetch fails, times out, or fails schema validation THEN THE SYSTEM SHALL mark the
  fetch run failed, keep the earlier data unchanged, and alert admins by an admin-panel notice and
  by email. Source: MASTER §2 TI-04, §7 (feed poisoning), Q-12. ASVS: V16.5.2, V16.5.3, V16.3.4, V2.2.1.
- **TI-04.2** IF a fetch returns more than 5x or less than 0.2x the source's 7-day median item volume
  THEN THE SYSTEM SHALL mark the run failed, keep the earlier data unchanged, and alert admins by an
  admin-panel notice and by email. Source: MASTER §2 TI-04, §7, Q-12. ASVS: V16.5.3.
- **TI-04.3** WHILE a source has less than 7 days of fetch history THE SYSTEM SHALL skip only the
  volume check of TI-04.2, and SHALL still apply every TI-04.1 check. Source: MASTER §2 TI-04, Q-12.
- **TI-05.1** THE SYSTEM SHALL send every outbound request over HTTPS only, and IF a request targets
  a non-HTTPS URL THEN THE SYSTEM SHALL refuse it. Source: MASTER §2 TI-05. ASVS: V12.2.1, V12.3.1.
- **TI-05.2** IF an outbound request targets a host not on the allowlist that applies to it (the
  source-host allowlist for fetches; the webhook host allowlist of TI-32.4 for webhook delivery) THEN
  THE SYSTEM SHALL refuse it before connecting. Source: MASTER §2 TI-05, §7 (SSRF), Q-18.
  ASVS: V1.3.6, V13.2.4.
- **TI-05.3** IF a response exceeds the configured size limit THEN THE SYSTEM SHALL stop reading it
  and mark the run failed. Source: MASTER §2 TI-05, §9 (oversize fixture). ASVS: V15.2.2.
- **TI-05.4** IF an outbound request resolves to, or is redirected to, an address the SSRF guard
  blocks (private, loopback, link-local, metadata) THEN THE SYSTEM SHALL refuse it. Source: MASTER §2
  TI-05, §4 (`cboxdk/laravel-ssrf`). ASVS: V1.3.6, V15.3.2.

### Vulnerabilities (MASTER §2 "Vulnerabilities")
- **TI-10.1** THE SYSTEM SHALL build each vulnerability from cvelistV5, NVD (where enriched), CISA
  KEV, CISA Vulnrichment, VulnCheck KEV, EPSS, EUVD, OSV/GHSA/Packagist, CIRCL Vulnerability-Lookup and
  vendor CSAF. Source: MASTER §2 TI-10, §3 Tier 1. ASVS: V1.5.1 (XML/CSAF parsing), V1.5.2.
- **TI-10.2** WHEN a vulnerability is shown THE SYSTEM SHALL show the source of each field.
  Source: MASTER §2 TI-10, §1 (traceable).
- **TI-11.1** THE SYSTEM SHALL compute a base priority of Act, Attend or Track per item from KEV
  status, EPSS, CVSS 4 (falling back to CVSS 3.1 when no CVSS 4 is present) and exploit or PoC
  availability, and SHALL apply asset match per user on top of it, using a rule set in config.
  Default cut-offs are proposed in config at design for owner review. Source: MASTER §2 TI-11,
  §11 TI-56, Q-13.
- **TI-11.2** WHEN an item with a priority is shown THE SYSTEM SHALL show how the priority was
  calculated. Source: MASTER §2 TI-11.
- **TI-12** WHEN a vulnerability is added to any KEV list, or its EPSS crosses the configured
  threshold from below, THE SYSTEM SHALL re-score it and push the update live (as in TI-30). The
  threshold is a config value proposed at design. Source: MASTER §2 TI-12, Q-15.
- **TI-13** THE SYSTEM SHALL label proof-of-concept repositories "unverified PoC", and SHALL never
  download or run them. Source: MASTER §2 TI-13, §7 (malicious PoC). ASVS: V13.2.4.

### Threats (MASTER §2 "Threats")
- **TI-20** THE SYSTEM SHALL ingest IOCs (IP, CIDR, domain, URL, hash), malware and C2 sightings,
  ransomware victims, breaches, government alerts and research or news items, each stored with first
  seen date, last seen date, confidence and TLP. Source: MASTER §2 TI-20, §5.
- **TI-21** WHEN an IOC matches a MISP warninglist THE SYSTEM SHALL flag it as a likely false positive,
  SHALL keep showing it and matching it against assets and watch rules, and SHALL show the flag
  wherever the IOC is shown. Source: MASTER §2 TI-21, §7 (feed poisoning), Q-16.
- **TI-22** THE SYSTEM SHALL never visit, resolve, preview or screenshot an IOC. Source: MASTER §2
  TI-22. ASVS: V13.2.4.
- **TI-23.1** WHEN an indicator is shown THE SYSTEM SHALL show it defanged (`hxxp`, `[.]`) as text,
  never as a live link (e.g. `http://bad.example/x` shows as `hxxp://bad[.]example/x`). Source:
  MASTER §2 TI-23, BRIEF §8. ASVS: V3.2.2.
- **TI-23.2** THE SYSTEM SHALL HTML-escape all feed text wherever it is output (pages, broadcasts,
  notifications). Source: MASTER §2 TI-23, §7 (stored XSS). ASVS: V1.1.2, V1.2.1, V3.2.2.
- **TI-24** WHEN an item is ingested automatically from a news or blog source THE SYSTEM SHALL store
  only its title, link and date, with no summary and never the full article or an excerpt of it. An
  own-words summary may be added only by a curator through TI-45. Source: MASTER §2 TI-24, §3 Tier 2,
  Q-14.

### Live updates and alerts (MASTER §2 "Live updates and alerts")
- **TI-30.1** WHEN a new or changed item is committed THE SYSTEM SHALL broadcast it over Laravel Reverb
  to the private channels of the users ABAC allows to view it, and the dashboard SHALL show it without
  a page reload. Source: MASTER §2 TI-30, §4. ASVS: V4.4.1, V4.4.4.
- **TI-30.2** IF a user may not view an item THEN THE SYSTEM SHALL neither authorise them on a channel
  that carries it nor send it to them. Source: MASTER §2 TI-30, §7 (channel authorisation bypass).
  ASVS: V8.2.1, V8.2.2, V4.4.2, V16.3.2.
- **TI-31.1** Users SHALL be able to register their own assets (vendor, product, CPE, Composer or npm
  package, domain, IP range) and watch rules, and IF a user tries to see or change another user's
  assets or watch rules THEN THE SYSTEM SHALL respond 404 and change nothing. Source: MASTER §2 TI-31,
  §1 ("their own watchlist"). ASVS: V2.2.1, V8.2.2.
- **TI-31.2** WHEN an ingested item matches a user's asset or watch rule THE SYSTEM SHALL create an
  alert within 15 minutes of ingestion. Source: MASTER §2 TI-31.
- **TI-32.1** THE SYSTEM SHALL deliver alerts by email, Slack, Telegram bot or signed webhook, to
  targets that belong to each user, and SHALL sign each webhook with HMAC-SHA-256 and a timestamp
  header. Source: MASTER §2 TI-32, Q-17, Q-18. ASVS: V1.3.11, V11.4.1, V13.2.1.
- **TI-32.2** WHILE a user's quiet hours are in effect THE SYSTEM SHALL hold that user's alerts and
  deliver them when quiet hours end, and SHALL never drop them. Source: MASTER §2 TI-32, Q-17.
- **TI-32.3** IF an item is TLP:RED THEN THE SYSTEM SHALL never send a notification about it, on any
  channel. Source: MASTER §2 TI-32, §6. ASVS: V14.2.3, V16.5.3.
- **TI-32.4** IF a user enters a webhook URL that is not HTTPS, fails the SSRF guard, or whose host is
  not on the admin-managed webhook host allowlist (separate from the source-host allowlist) THEN THE
  SYSTEM SHALL refuse to save it, and SHALL repeat the same checks before each delivery. Source:
  MASTER §2 TI-32, TI-05, Q-18. ASVS: V1.3.6, V13.2.4, V15.3.2.
- **TI-32.5** WHERE a user has opted in to the daily digest THE SYSTEM SHALL send it to them once a
  day, and SHALL NOT send it to users who have not opted in. Source: MASTER §2 TI-32, Q-17.
- **TI-33.1** Users with triage permission (Analyst and above) SHALL be able to set an item's triage
  status to New, Acknowledged, In progress, Mitigated or Not applicable, with a reason. The status is
  one per item for the whole tenant, shared by all its users. The reason is the "notes" of MASTER §1.
  Source: MASTER §2 TI-33, §1, Q-3, Q-4, Q-19. ASVS: V2.2.1, V3.5.3.
- **TI-33.2** IF a Viewer (or any user without triage permission) tries to change a triage status
  THEN THE SYSTEM SHALL deny it and leave the status unchanged. Source: MASTER §1, Q-3. ASVS: V8.2.1.
- **TI-33.3** WHEN a triage status changes THE SYSTEM SHALL audit the change (who, when, from, to,
  reason). Source: MASTER §2 TI-33. ASVS: V16.2.1.

### Sharing, licences and admin (MASTER §2 "Sharing, licences and admin")
- **TI-40.1** THE SYSTEM SHALL give every item a TLP 2.0 label (CLEAR, GREEN, AMBER, AMBER+STRICT,
  RED); WHEN an item is ingested THE SYSTEM SHALL label it with its source's default TLP. Source:
  MASTER §2 TI-40, §5, Q-19.
- **TI-40.2** THE SYSTEM SHALL enforce the TLP matrix (section "Access rules" below) through ABAC for
  viewing, notifying, exporting and sending to external enrichment, and IF a user may not view an
  item THEN THE SYSTEM SHALL respond 404 and reveal none of its fields. Source: MASTER §2 TI-40, §6,
  docs/kit/ACCESS-CONTROL.md §8. ASVS: V8.1.1, V8.2.1, V8.2.2, V8.2.3, V8.3.1, V8.4.1, V16.3.2.
- **TI-40.3** WHEN a user lists or searches items THE SYSTEM SHALL return only items they may view,
  and counts SHALL count only those. Source: MASTER §6, docs/kit/ACCESS-CONTROL.md §8. ASVS: V8.2.2.
- **TI-40.4** IF an item's TLP forbids external enrichment (AMBER, AMBER+STRICT, RED) THEN THE SYSTEM
  SHALL not send it, or any of its fields, to an external enrichment service. Source: MASTER §6.
  ASVS: V14.2.3.
- **TI-40.5** Intel leads SHALL be able to raise or lower an item's TLP label, and IF any other user
  tries to change a TLP label THEN THE SYSTEM SHALL deny it and leave the label unchanged.
  Source: MASTER §1, Q-19. ASVS: V8.2.1.
- **TI-40.6** IF a user who is not an Intel lead is named on a TLP:RED item, or a Viewer or Analyst
  requests a RED item, THEN THE SYSTEM SHALL refuse the naming and SHALL never show RED items to
  Viewers or Analysts. Source: MASTER §1, §6, Q-7. ASVS: V8.2.2.
- **TI-41.1** THE SYSTEM SHALL keep a licence record for every source. Source: MASTER §2 TI-41, §3.
- **TI-41.2** WHERE a source's licence requires attribution (e.g. VulnCheck KEV, HIBP, RansomLook,
  SANS ISC) THE SYSTEM SHALL show it with that source's items. Source: MASTER §2 TI-41.
- **TI-41.3** IF a source's licence forbids export or redistribution THEN THE SYSTEM SHALL block export
  of its items (EUVD is restricted this way until its terms are found: BRIEF §7). Source: MASTER §2
  TI-41, BRIEF §7.
- **TI-42** IF `APP_COMMERCIAL=true` THEN THE SYSTEM SHALL refuse to enable a non-commercial source.
  Source: MASTER §2 TI-42, §3.
- **TI-43.1** Intel leads and admins SHALL be able to enable or disable sources and set their
  intervals. Source: MASTER §2 TI-43, §1, Q-8. ASVS: V8.2.1.
- **TI-43.2** Only admins SHALL be able to set source keys; THE SYSTEM SHALL store them encrypted and
  SHALL never show a stored key again (write-only), in the admin panel, logs or exports. Source:
  MASTER §2 TI-43, §7 (API key theft), Q-8. ASVS: V8.2.1, V8.2.3, V11.3.2, V11.3.3, V13.3.2,
  V14.2.4, V16.2.5.
- **TI-43.3** Admins SHALL be able to see per-source health: last success, lag, error rate and items
  per day. Source: MASTER §2 TI-43.
- **TI-44.1** Intel leads SHALL be able to export STIX 2.1 bundles containing only items their TLP
  rights and the sources' licences allow, and IF a Viewer or Analyst requests an export THEN THE
  SYSTEM SHALL deny it. (STIX 2.1 only; CSV export and a TAXII 2.1 server are out of scope.)
  Source: MASTER §1, §2 TI-44, §6, Q-2, Q-10. ASVS: V8.2.1, V8.2.2, V3.2.1, V15.3.1.
- **TI-44.2** WHEN an export would include a TLP:AMBER item THE SYSTEM SHALL include it only if an
  Intel lead has approved that specific export, and SHALL audit the approval; AMBER+STRICT and RED
  items SHALL never be exported. This approval is the "approve sharing" of MASTER §1; there is no
  other sharing feature. Source: MASTER §1, §6, Q-5. ASVS: V8.2.2, V16.2.1.
- **TI-45** Analysts SHALL be able to add a curated item with a link, title, summary in their own
  words, TLP and Admiralty grade (source reliability A-F and information credibility 1-6), and THE
  SYSTEM SHALL accept LinkedIn posts only this way, as link-outs. Source: MASTER §2 TI-45, §3
  "LinkedIn", §3 "Source grading", Q-19. ASVS: V2.2.1, V1.2.2, V8.2.1.

### Built to grow (MASTER §11)
- **TI-50** THE SYSTEM SHALL keep each module under `app/Modules/<Name>/` with its own service
  provider, migrations, routes, Livewire components, Filament resources, policies, ABAC rules, config,
  tests and `MODULE.md`, and a module SHALL talk to the core only through contracts and events.
  Source: MASTER §11 TI-50. (Checked by arch tests.)
- **TI-51** THE SYSTEM SHALL publish versioned contracts `SourceConnector`, `Enricher`, `Scorer`,
  `Matcher`, `Notifier`, `Exporter`, `Importer`, `DashboardWidget` and domain events `ItemPublished`,
  `ItemRescored`, `AlertRaised`, `TriageChanged`, `AssetChanged`, `FindingOpened`, `FindingClosed`;
  a breaking contract change needs an ADR and a one-release deprecation. Source: MASTER §11 TI-51, §4.
- **TI-52** Each module SHALL be switched on per environment or tenant with a Pennant feature flag
  managed in the admin panel, and WHILE a module is disabled THE SYSTEM SHALL register none of its
  routes, menus, jobs or channels. Source: MASTER §11 TI-52. ASVS: V15.2.3.
- **TI-53** Each module SHALL register its ABAC resources and actions with the policy engine and the
  admin simulator, and IF no rule allows an action THEN THE SYSTEM SHALL deny it. Source: MASTER §11
  TI-53. ASVS: V8.2.1, V16.5.3.
- **TI-54** THE SYSTEM SHALL use additive migrations only; a destructive change needs a two-step
  expand-and-contract release. Source: MASTER §11 TI-54.
- **TI-55** Each module SHALL carry its own ID prefix, tests, VERIFY lines and a CHANGELOG entry, and
  CI SHALL run the whole suite. Source: MASTER §11 TI-55.
- **TI-56** THE SYSTEM SHALL keep settings, sources and scoring weights as data or config, not code.
  Source: MASTER §11 TI-56.

## Access rules

### Permissions (who may do what)
Source: MASTER §1 roles, §2, §6, decisions Q-2 to Q-9. "yes*" = subject to the TLP matrix below.
Admin roles act only in the admin panel; an admin who also holds a feed role gets that role's column (Q-6).

| Action | Guest | Viewer | Analyst | Intel lead | Admin (panel only) | Rule |
|---|---|---|---|---|---|---|
| View TLP:CLEAR / GREEN items | redirect to login | yes* | yes* | yes* | no (Q-6) | TLP matrix |
| View TLP:AMBER items | no | no | yes*, when on the access list | yes*, when on the access list | no | TLP matrix + ACL |
| View TLP:AMBER+STRICT items | no | no | yes*, when on the tenant's access list | yes*, when on the tenant's access list | no | TLP matrix + ACL |
| View TLP:RED items | no | never | never | when named on the item | no | TLP matrix + ACL (TI-40.6) |
| Manage own assets, watch rules, alert targets, quiet hours, digest | no | yes (own only) | yes (own only) | yes (own only) | no | owner (TI-31.1) |
| See or change another user's assets/watch rules | no | 404 | 404 | 404 | no | owner (TI-31.1) |
| Change triage status, with reason (TI-33) | no | denied | yes | yes | no | policy (TI-33.2) |
| Add curated item (TI-45) | no | no | yes | yes | no | policy |
| Raise or lower a TLP label | no | denied | denied | yes | no | policy (TI-40.5) |
| Approve one specific AMBER export | no | no | no | yes (audited) | no | policy (TI-44.2) |
| Export STIX 2.1 (TI-44) | no | denied | denied | yes* | no | TLP matrix + licence (TI-44.1) |
| Enable/disable sources, set intervals | no | no | no | yes | yes | policy (TI-43.1) |
| Set source API keys (write-only) | no | no | no | no | yes (`settings.integrations.manage`) | admin panel (TI-43.2) |
| Manage webhook host allowlist | no | no | no | no | yes | admin panel (TI-32.4) |
| See source health | no | no | no | no | yes | admin panel (TI-43.3) |
| Feature flags, users, ABAC policies, audit | no | no | no | no | per docs/kit/ADMIN-PANEL.md §4 | admin role matrix |

Any user in another tenant (when `ABAC_TENANCY=true`): no access to any of the above (tenant guard,
ASVS V8.4.1).

### TLP 2.0 -> ABAC matrix (MASTER §6, verbatim)
| TLP | View | Notify | Export (STIX/CSV) | Send to external enrichment |
|---|---|---|---|---|
| CLEAR | anyone signed in | yes | yes | yes |
| GREEN | tenant/community | yes | within community | yes |
| AMBER | named orgs or access list | members only | no (lead may approve) | no |
| AMBER+STRICT | own org's access list | members only | no | no |
| RED | named users only | **never** | **never** | **never** |

How the matrix reads in this app (decisions):
- Single-tenant: "community" = all signed-in users of this app; "org" = the single tenant, so AMBER
  is granted by access list (Q-9).
- RED: only Intel leads can be named on a RED item; Viewers and Analysts never see RED (Q-7).
- Export: only Intel leads export, STIX 2.1 only (the matrix's "CSV" is out of scope); "lead may
  approve" is the audited per-export approval of TI-44.2 (Q-2, Q-5, Q-10).
- Viewing, notifying, exporting and enrichment are also limited by the feed role (Viewers see CLEAR
  and GREEN only: MASTER §1).

Access-control criteria follow the kit pattern (docs/kit/ACCESS-CONTROL.md §8): a denied view is a
404 that reveals no fields (TI-40.2), lists and counts include only viewable items (TI-40.3), and a
denied request writes a decision-log entry (ASVS V16.3.2, kit `access_decision_logs`). The last one is
kit behaviour, not a new requirement.

## Data
Entities (MASTER §5): `sources`, `source_licences`, `fetch_runs`, `raw_items`, `vulnerabilities`,
`vulnerability_aliases`, `vulnerability_metrics`, `kev_entries`, `advisories`, `exploits`,
`indicators`, `indicator_sightings`, `threat_reports`, `ransomware_victims`, `breaches`,
`attack_techniques`, `item_attack_technique`, `assets`, `watch_rules`, `alerts`, `triage_events`,
`curated_items`. All item tables carry `tlp`, `source_id`, `first_seen_at`, `modified_at`,
`admiralty`, and `tenant_id` when tenancy is on. Columns, indexes, record identity (Q-11) and
retention are decided at design.

Decisions that shape the data (Q-17, Q-18, Q-19):
- Admiralty: source reliability (A-F) is kept per source (MASTER §3); information credibility (1-6)
  is kept per item; curated items carry both.
- TLP: each source has a default TLP given to its items at ingestion (TI-40.1).
- Triage status: one per item per tenant, with an audited history (TI-33).
- Alert targets (Slack, Telegram, webhook), quiet hours and digest opt-in belong to each user.
- Webhook host allowlist: admin-managed, separate from the source-host allowlist (TI-32.4).
- AMBER export approvals: one record per approved export, audited (TI-44.2).

Classification:
- Feed items: public to confidential by TLP label (CLEAR public; GREEN internal; AMBER/AMBER+STRICT
  confidential; RED restricted to named Intel leads).
- Secrets: source API keys and webhook signing secrets (encrypted, write-only: TI-43.2).
- Personal data: user account emails and password hashes; user IDs and IPs in audit and decision logs
  (APPLICABILITY §5); ransomware victim and breach records may name people; user assets, watch rules
  and alert targets.

Personal data? **Yes** (PDPA treated as applying, APPLICABILITY §2, §5). docs/privacy/DPIA.md is
updated at stage 2 (MASTER §8 item 2). Personal-data export and delete/anonymise are left to the
DPIA at stage 2; no IDs are added now (Q-20).

## Security and privacy requirements (OWASP ASVS 5.0.0)
Target level: **L2** (MASTER §2 "Quality", APPLICABILITY §2). Checklist: docs/security/ASVS-L2.md.
Only the IDs this spec touches are listed; the security reviewer verifies exactly these. ASVS V6
(authentication) and V7 (sessions) are tracked app-wide in the Status column of ASVS-L2.md, not in
this spec (Q-21).

| ASVS ID | Requirement (our words) | How this spec meets it | Proved by |
|---|---|---|---|
| V1.1.2 | Encode at the point of output | Blade `{{ }}` / `x-text` for all feed text | TI-23.2 |
| V1.2.1 | Output encoding fits the context | Escaped feed text in HTML, broadcasts, mail | TI-23.2 |
| V1.2.2 | Untrusted data in URLs is encoded | Curated link-outs and source links built safely | TI-45 |
| V1.3.6 | SSRF allowlist on server-side requests | Source-host allowlist, webhook host allowlist, SSRF guard | TI-05.2, TI-05.4, TI-32.4 |
| V1.3.11 | Mail headers cannot be injected | Feed text never in mail headers unescaped | TI-32.1 |
| V1.5.1 | XML parsers have external entities off | RSS, CSAF, CVRF parsing | TI-10.1 fixtures |
| V1.5.2 | No unsafe deserialisation | Raw payloads stored and parsed as JSON/XML only | TI-02.1 |
| V2.2.1 | Input validated against an allowlist | Feed schema validation; Form Requests / Livewire validation for user input | TI-04.1, TI-31.1, TI-33.1, TI-45 |
| V2.3.3 | Business operations are all-or-nothing | Normalise + upsert in a transaction | TI-02.2 |
| V3.2.1 | Responses render in the right context | STIX export served as a download with its content type | TI-44.1 |
| V3.2.2 | Text rendered as text | Defanged indicators as text, no links | TI-23.1, TI-23.2 |
| V3.5.3 | Sensitive actions are not GET | Triage, curated items, TLP changes, export approval use POST/Livewire actions | TI-33.1 |
| V4.4.1 | WebSockets use WSS | Reverb over TLS (production config) | manual check |
| V4.4.2 | WebSocket handshake checks Origin | Reverb `allowed_origins` | TI-30.2 (config check) |
| V4.4.4 | WebSocket tokens from the authenticated session | `/broadcasting/auth` behind `auth` + ABAC | TI-30.1, TI-30.2 |
| V8.1.1 | Access rules documented | Access rules section above | review |
| V8.2.1 | Functions restricted to permitted users | ABAC policies per action | TI-30.2, TI-33.2, TI-40.2, TI-40.5, TI-43.1, TI-43.2, TI-44.1, TI-45, TI-53 |
| V8.2.2 | Records restricted to permitted users (IDOR) | TLP matrix, owner checks on assets | TI-31.1, TI-40.2, TI-40.3, TI-40.6, TI-44.1, TI-44.2 |
| V8.2.3 | Field-level access restricted | Write-only keys; no hidden fields in 404s | TI-40.2, TI-43.2 |
| V8.3.1 | Authorization on the server | ABAC in every Livewire action and channel | TI-40.2 |
| V8.4.1 | Tenants cannot affect each other | Tenant guard when `ABAC_TENANCY=true` | TI-40.2 |
| V11.3.2 | Approved ciphers | Laravel Encrypter for keys | TI-43.2 |
| V11.3.3 | Encrypted data tamper-protected | Encrypter MAC/GCM | TI-43.2 |
| V11.4.1 | Approved hash functions | HMAC-SHA-256 webhook signatures with timestamp | TI-32.1 |
| V12.2.1 | TLS for external HTTP services | HTTPS-only outbound | TI-05.1 |
| V12.3.1 | All connections encrypted | HTTPS-only outbound and webhooks | TI-05.1, TI-32.4 |
| V13.2.1 | Backend-to-backend calls authenticated | Per-source keys; signed webhooks | TI-32.1, TI-43.2 |
| V13.2.4 | Outbound destinations allowlisted | Source and webhook host allowlists; never contact IOCs or PoCs | TI-05.2, TI-13, TI-22, TI-32.4 |
| V13.3.2 | Least-privilege access to secrets | Keys write-only, admin-only | TI-43.2 |
| V14.2.3 | Sensitive data not sent to untrusted parties | No AMBER+ enrichment; no RED notifications | TI-32.3, TI-40.4 |
| V14.2.4 | Protection per level applied | Encrypted keys; TLP enforcement | TI-40.2, TI-43.2 |
| V15.2.2 | Defences against resource exhaustion | Per-source interval, response size limits | TI-01, TI-05.3 |
| V15.2.3 | Only needed functionality in production | Disabled modules register nothing | TI-52 |
| V15.3.1 | Only needed fields returned | Export within rights; no fields of hidden items | TI-44.1 |
| V15.3.2 | No unintended redirects on backend calls | Redirects re-checked by the SSRF guard | TI-05.4, TI-32.4 |
| V16.2.1 | Log entries carry when/where/who/what | Triage audit; AMBER export approval audit | TI-33.3, TI-44.2 |
| V16.2.5 | Sensitive data logged only as allowed | Keys never logged | TI-43.2 |
| V16.3.2 | Failed authorization attempts logged | Kit decision log | TI-30.2, TI-40.2 |
| V16.3.4 | Unexpected errors and control failures logged | Failed fetch runs recorded | TI-04.1 |
| V16.5.2 | Secure when external resources fail | Earlier data kept, run failed, admins alerted | TI-04.1, TI-04.2 |
| V16.5.3 | Failures never fail open | Default deny; failed run keeps old data | TI-04.1, TI-32.3, TI-53 |

Threat model: **required** (full flow: new tables, roles, personal data, webhooks, external calls).
`specs/001-core/THREATS.md` at stage 2, covering at least MASTER §7: feed poisoning or hijacked source,
stored XSS from feed text, SSRF through source URLs, malicious PoC downloads, TLP leaks through
notifications/exports/enrichment, API key theft, WebSocket channel authorisation bypass, licence breach.
Risk register entries: R-4, R-5, R-6, R-7, R-8, R-9, R-10, R-11, R-12, R-13 (docs/risk/RISK-REGISTER.md).
Three more are added at stage 2 (owner decision): licence breach through stored news summaries (from
Q-14, links R-11), SSRF through user-entered webhook URLs (from Q-18, links R-6), and TLP leak through
an unclear community/RED rule (from Q-7/Q-9, links R-8).

## Quality requirements (ISO/IEC 25010:2023)
Targets are MASTER §2 "Quality" unless marked "kit" (CLAUDE.md / MASTER §9 Definition of done).

| Characteristic | Relevant | Target | Checked by |
|---|---|---|---|
| Functional suitability | yes | Every TI criterion above has a passing test | Pest, VERIFY.md |
| Performance efficiency | yes | Dashboard p95 < 500 ms with 1 million items; an event reaches the browser < 5 s after commit | Manual load check at stage 5 on Postgres (Supabase); no new package (Q-22) |
| Compatibility | yes | Connectors read each source's documented format; STIX 2.1 output | Fixture tests (TI-10.1, TI-44.1) |
| Interaction capability | yes | WCAG 2.2 AA | Manual accessibility check until `pest-plugin-browser` is proposed at the UI track (Q-23) |
| Reliability | yes | 99.5% app availability; ingestion backlog clears within 1 h after an outage; failed fetches keep old data | TI-04 tests; availability not measurable until hosted (APPLICABILITY §6) |
| Security | yes | ASVS 5.0 L2 items above | security-reviewer, `/security-check` |
| Maintainability | yes | PHPStan level 8, no new baseline entries, arch tests for TI-50/51 (kit) | Stop gate, CI |
| Flexibility | yes | Modules behind flags; settings, sources and weights as data/config | TI-52, TI-56 |
| Safety | yes | Never visit/resolve an IOC; never download or run a PoC | TI-13, TI-22 |

## Validation and limits
MASTER names the fields but not their limits; the limit values are decided at design (Q-24;
V2.1.1, V2.1.3).

| Field | Rules |
|---|---|
| Triage status | one of New, Acknowledged, In progress, Mitigated, Not applicable; reason required (TI-33.1) |
| Asset type | one of vendor, product, CPE, Composer package, npm package, domain, IP range (TI-31.1) |
| Curated item | link, title, own-words summary, TLP (one of the five labels), source reliability A-F, information credibility 1-6 (TI-45) |
| TLP label | one of CLEAR, GREEN, AMBER, AMBER+STRICT, RED (TI-40.1) |
| Source interval | not below the source's `min_interval` (TI-01) |
| Response size | at most the configured limit (TI-05.3) |
| Webhook URL | HTTPS, passes the SSRF guard, host on the webhook host allowlist (TI-32.4) |
| Lengths and per-user limits | decided at design (Q-24) |

## UI states (if there is UI)
Dashboard, item detail, assets/watch rules, alert settings (targets, quiet hours, digest), curated item
form, export with AMBER approval, source management and health (admin): empty, loading, live update
arrived, success, validation error, forbidden (shown as not found for items), not found. Page details
come in `specs/001-core/UI.md` (UI track U3).

## Out of scope
From MASTER §1, BRIEF §5 and the stage 1 decisions:
- Blocking or response actions.
- SIEM or EDR integration (webhook only).
- Dark-web crawling (never).
- Telegram, X or Reddit ingestion (Telegram is used only as an alert delivery bot, TI-32).
- AI features (module AI-), OSINT watchlists (module OS-), Threat and Vulnerability Management
  (module TV-). TI-51's `FindingOpened`/`FindingClosed` events and `Importer` contract are defined in
  the core but have no core producer.
- TAXII 2.1 server (v2, TI-44).
- CSV export (STIX 2.1 only: Q-10).
- A separate notes feature (notes are the triage reason: Q-4).
- Any sharing feature other than the audited AMBER export approval (Q-5).
- Automatic summaries of news items, and storing feed excerpts as summaries (Q-14).
- Personal-data export and delete/anonymise features in this spec (left to the stage 2 DPIA: Q-20).
- LinkedIn ingestion other than curated link-outs (TI-45).
- Tier 3 sources (MASTER §3).
- Wordfence and OpenCVE (BRIEF §7: not in MASTER §3).

## Manual checks (only what cannot be automated)
- 99.5% availability once hosted (APPLICABILITY §6 accepted gap).
- Dashboard p95 and event-to-browser latency on Postgres (Supabase) with 1 million items, at stage 5 (Q-22).
- WCAG 2.2 AA visual and keyboard walk-through, light and dark, 375 px, until browser tests exist (Q-23).
- Reverb over WSS in production.

## Decisions (owner answers to the stage 1 questions, 2026-12-13)
| Q | Question (short) | Decision | Applied in |
|---|---|---|---|
| Q-1 | Sub-IDs `TI-xx.n`? | Yes; test names use them | AC section |
| Q-2 | Who may export? | Intel lead only (MASTER §1); TI-44's "within their TLP rights" narrows it further; Viewers and Analysts cannot export | TI-44.1, Permissions |
| Q-3 | Who may triage? | Analyst and above; Viewers cannot; "users" in TI-33 means users with that permission | TI-33.1, TI-33.2 |
| Q-4 | "Add notes"? | It is the TI-33 triage reason, not a separate feature | TI-33.1, Out of scope |
| Q-5 | "Approve sharing"? | The §6 AMBER export approval: an Intel lead approves one specific export, audited; no other sharing feature | TI-44.2, Out of scope |
| Q-6 | Admins see feed items? | Admin panel only; feed items only if they also hold a Viewer, Analyst or Intel lead role | Roles, Permissions |
| Q-7 | Who can see RED? | Only Intel leads can be named on a RED item; Viewers and Analysts never see RED | TI-40.6, matrix notes |
| Q-8 | Source management split? | Intel leads enable/disable and set intervals; API keys admin-only, encrypted, write-only | TI-43.1, TI-43.2 |
| Q-9 | "Community" / "org"? | Single-tenant: community = all signed-in users of this app; org = the single tenant; AMBER by access list | matrix notes |
| Q-10 | CSV export? | Out of scope for the core; STIX 2.1 only | TI-44.1, Out of scope |
| Q-11 | Record identity, missing/equal `modified_at` | Decide at design (S2) | TI-03.1 |
| Q-12 | Volume check without history; admin alerts | Skip only the volume check until 7 days of history; other checks still run; alert by admin-panel notice and email | TI-04.1 to TI-04.3 |
| Q-13 | Priority per user or per item; cut-offs | Decide at design: base priority per item, asset match per user; default cut-offs proposed in config for review | TI-11.1 |
| Q-14 | News summaries without AI | (a): title + link + date only; a curator may add an own-words summary through TI-45; never (c) | TI-24, Out of scope |
| Q-15 | EPSS "rises above" | Crossing the threshold from below; threshold is a config value proposed at design | TI-12 |
| Q-16 | Warninglist hits | Flag only: still shown and matched, flag visible | TI-21 |
| Q-17 | Quiet hours, digest, targets | Held and delivered when quiet hours end, never dropped; digest opt-in; targets belong to each user | TI-32.1, TI-32.2, TI-32.5 |
| Q-18 | Webhook signing and URLs | HMAC-SHA-256 with a timestamp header; user-entered URLs must be HTTPS, pass the SSRF guard and match an admin-managed webhook host allowlist (separate from the source allowlist) | TI-05.2, TI-32.1, TI-32.4 |
| Q-19 | Triage scope, TLP origin, Admiralty | Triage per item for the whole tenant (shared, audited); TLP from a per-source default, Intel lead may raise or lower; Admiralty reliability per source, credibility per item, curated items carry both | TI-33.1, TI-40.1, TI-40.5, TI-45, Data |
| Q-20 | Personal-data export/delete | Left to the DPIA at stage 2; no new IDs now | Data, Out of scope |
| Q-21 | ASVS V6/V7 | Tracked app-wide in ASVS-L2.md's Status column, not in this spec | Security section |
| Q-22 | p95 check | Manual load check at stage 5 on Postgres (Supabase); no new package now | Quality, Manual checks |
| Q-23 | Browser a11y tests | Propose `pest-plugin-browser` at the UI track; manual accessibility check until then | Quality, Manual checks |
| Q-24 | Field limits | Decide at design | Validation and limits |
| Q-25 | One spec or per phase | One spec, with a phased TASKS.md (phases A, B, C) | Header |

Left for design (stage 2): record identity and the missing/equal `modified_at` rule (Q-11), default
priority cut-offs (Q-13), the EPSS threshold (Q-15), field lengths and per-user limits (Q-24). The
three candidate risks above go into the register at stage 2.

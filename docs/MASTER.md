# MASTER: Threat Intelligence Live Updates app (PHP / Laravel)

Version 2 (2026-12-12): the complete master. It adds modular growth (§11), the TVM, AI threat intelligence and OSINT modules plus a backlog (§12), and GitHub skills (§13). This is the single source of intent for Claude Code. Copy it into the app as `docs/MASTER.md`. Claude Code reads it before every stage, and nothing is built that is not traceable to an item here.

It sits on top of:
- `php-claude-code/BLUEPRINT.md` (v2): the stack, workflow stages 0–9, gates, hooks and standards.
- `php-claude-code/kit/`: the claude-config, the ABAC + access-list module, the Filament admin panel, the security CI, and `docs/PROMPTS.md` (the G, SB, UI and SEC prompts).
- `threat-intel/THREAT-INTEL-APP.md` and `threat-intel/research/*.md`, which hold the evidence and source details behind this file.

Tags: [V] verified on the research date, [K] prior knowledge, [?] unverified. Anything other than [V] must be test-fetched before it is relied on.

---

## 1. Intent (what the user wants)
A web app that shows, **as they happen**, the latest information-security **threats and vulnerabilities** from trustworthy sources. It ranks them by real risk and tells each user when something affects **their** systems. Everything shown must be traceable to its source, used within that source's licence, and shared only within its TLP label.

**Users and roles** (built on the kit's ABAC module and admin panel):

| Role | Can |
|---|---|
| Viewer | See TLP:CLEAR and GREEN items within their tenant, and manage their own watchlist and alerts |
| Analyst | Everything a viewer can, plus see AMBER items on access lists, add curated items (LinkedIn or news link-outs), change triage status and add notes |
| Intel lead | Everything an analyst can, plus approve sharing, raise or lower a TLP label, manage sources, see RED items when named on them, and export STIX |
| Admin (the kit's 4 admin roles) | Sources and API keys, feature flags, users, ABAC policies, audit |

Single-tenant by default (`ABAC_TENANCY=false`). Switch it on for an MSSP or multi-organisation setup.

**Out of scope for the core release** (later modules in §12 cover several of these):
- blocking or response actions;
- SIEM or EDR integration (webhook only);
- dark-web crawling (never; OS-06 uses only licensed providers);
- Telegram, X or Reddit ingestion;
- AI features (module AI-, §12).
- OSINT watchlists (module OS-, §12).
- Threat and Vulnerability Management (module TV-, §12).

## 2. Acceptance criteria (EARS; each needs a test)
IDs are stable. A requirement is done only when its test passes and VERIFY.md shows evidence for it.

**Ingestion**
- **TI-01** The system shall fetch each enabled source on its own schedule, never more often than that source's `min_interval` (for example ransomware.live no more than every 30 minutes, EUVD and NVD within their rate limits).
- **TI-02** When a source returns data, the system shall store the raw payload, then turn it into typed records, idempotently: the same input twice gives the same rows.
- **TI-03** When a record with the same identity already exists, the system shall update it only if the incoming `modified_at` is newer ("newer wins"), and shall merge aliases (CVE, EUVD, GHSA and vendor IDs).
- **TI-04** If a fetch fails, times out, fails schema validation or returns an unusual volume (more than 5× or less than 0.2× the 7-day median), then the system shall mark the run failed, keep the earlier data, and alert admins.
- **TI-05** The system shall use only HTTPS, an allowlist of source hosts, response-size limits, and an SSRF guard on every outbound request.

**Vulnerabilities**
- **TI-10** The system shall build each vulnerability from cvelistV5, NVD (where enriched), CISA KEV, CISA Vulnrichment, VulnCheck KEV, EPSS, EUVD, OSV/GHSA/Packagist, CIRCL Vulnerability-Lookup and vendor CSAF. The source of each field shall be shown.
- **TI-11** The system shall compute a priority (Act, Attend or Track) from KEV status, EPSS, CVSS 4 (falling back to 3.1), exploit or PoC availability and asset match. The rule is set in config and the calculation is shown on the item.
- **TI-12** When a vulnerability is added to any KEV list, or its EPSS rises above the configured threshold, the system shall re-score it and push the update live.
- **TI-13** The system shall label proof-of-concept repositories "unverified PoC" and never download or run them.

**Threats**
- **TI-20** The system shall ingest IOCs (IP, CIDR, domain, URL, hash), malware and C2 sightings, ransomware victims, breaches, government alerts and research or news items, each with first and last seen dates, confidence and TLP.
- **TI-21** The system shall filter IOCs against MISP warninglists and flag likely false positives.
- **TI-22** The system shall never visit, resolve, preview or screenshot an IOC.
- **TI-23** The system shall show indicators defanged (`hxxp`, `[.]`) and never as live links, and shall HTML-escape all feed text.
- **TI-24** For news and blog sources, the system shall store only the title, link, date and a short summary in the app's own words, never the full article.

**Live updates and alerts**
- **TI-30** When a new or changed item is committed, the system shall broadcast it over Laravel Reverb to the private channels the viewer may see (ABAC-authorised), and the dashboard shall show it without a page reload.
- **TI-31** Users shall register assets (vendor, product, CPE, Composer or npm package, domain, IP range) and watch rules. When an item matches, the system shall create an alert within 15 minutes of ingestion.
- **TI-32** The system shall deliver alerts by email, Slack, Telegram bot or signed webhook (HMAC), with per-user quiet hours and a daily digest. TLP:RED items are never notified.
- **TI-33** Users shall be able to triage an item (New, Acknowledged, In progress, Mitigated or Not applicable), with a reason. Every change is audited.

**Sharing, licences and admin**
- **TI-40** Every item carries a TLP 2.0 label. ABAC shall enforce the matrix in section 6 for viewing, notifying, exporting and external enrichment.
- **TI-41** Every source has a licence record. The system shall show attribution where it is required (for example VulnCheck KEV, HIBP, RansomLook and SANS ISC), and shall block export or redistribution where the licence forbids it.
- **TI-42** If `APP_COMMERCIAL=true`, the system shall refuse to enable non-commercial sources.
- **TI-43** Admins shall be able to enable or disable sources, set intervals and keys (encrypted and write-only), and see per-source health: last success, lag, error rate and items per day.
- **TI-44** Users shall be able to export STIX 2.1 bundles within their TLP rights. A TAXII 2.1 server is planned for v2.
- **TI-45** Analysts shall be able to add a curated item (link, title, summary in their own words, TLP, Admiralty grade). LinkedIn posts are entered only this way, as link-outs.

**Quality (ISO 25010)**
- **Performance:** dashboard p95 under 500 ms with 1 million items; an event reaches the browser in under 5 s after commit.
- **Availability:** 99.5% for the app; the ingestion backlog clears within 1 hour after an outage.
- **Accessibility:** WCAG 2.2 AA.
- **Security:** ASVS 5.0 L2 (the blueprint's checklist).

## 3. Sources

**Tier 1 (build in this order):**

| # | Source | Access | Licence |
|---|---|---|---|
| 1 | CISA KEV | JSON feed, plus a GitHub mirror | CC0 |
| 2 | FIRST EPSS | API | Free |
| 3 | CVEProject cvelistV5 | GitHub deltas | Free |
| 4 | CISA Vulnrichment | GitHub | CC0 |
| 5 | NVD API 2.0 | `lastModStartDate`, key | Public domain. Limits: 5/30 s without a key, 50/30 s with one [K] |
| 6 | OSV.dev | API, plus `modified_id.csv` | Free, no rate limit |
| 7 | GitHub Advisories | REST, `ecosystem=composer`/`npm` | Free |
| 8 | Packagist security advisories | `api/security-advisories?updatedSince=` | Free |
| 9 | CIRCL Vulnerability-Lookup | API + RSS: JVN, CNVD, BDU, CERT-FR, vendor CSAF, sightings | TLP:CLEAR |
| 10 | ENISA EUVD | API, no key; send its own User-Agent | No licence found [?] |
| 11 | VulnCheck KEV | API, free key | Commercial use OK, but must credit "VulnCheck KEV" |
| 12 | Exploit-DB CSV, Metasploit metadata, Nuclei templates | GitHub/GitLab | Use the data; don't bundle their code |
| 13 | ZDI published and upcoming | RSS | Link-out |
| 14 | Vendor PSIRTs: MSRC (CVRF/CSAF), Cisco openVuln, Fortinet, Palo Alto, Chrome, Oracle CPU | RSS/API | Link-out |
| 15 | Government: CISA, NCSC UK, CERT-EU, CERT-FR, Canadian Cyber Centre, JPCERT | RSS | Varies; credit them |
| 16 | Malaysia and Singapore: MyCERT, NACSA/NC4, CSA Singapore | HTML only | Scrape politely, a few times a day |
| 17 | abuse.ch Feodo and SSLBL | CSV/JSON, Auth-Key | CC0 |
| 18 | abuse.ch ThreatFox and URLhaus | API, Auth-Key | **Non-commercial only** |
| 19 | AlienVault OTX; MISP feeds (CIRCL, Botvrij) | API/feeds | Free |
| 20 | RansomLook | API + RSS | CC BY 4.0 |
| 21 | HIBP breach catalogue | `/api/v3/breaches`, `/latestbreach`, no key | CC BY 4.0 |
| 22 | MISP warninglists | GitHub | Public domain |

**Tier 2: news and research RSS** (headline, link and own-words summary only):
- Talos, Unit 42, Check Point Research, Microsoft Threat Intelligence, Google/Mandiant, CrowdStrike, Recorded Future, SOCRadar, Cyble, CloudSEK (feeds confirmed working [V]);
- BleepingComputer, The Hacker News, SecurityWeek, The Record, SANS ISC;
- **Cyber Security News** (`cybersecuritynews.com/feed/`) and GBHackers (`feeds.feedburner.com/gbhackers`);
- cvemon trending; Bluesky Jetstream and Mastodon hashtags (CVE-ID filter);
- ransomware.live (non-commercial, 30-minute interval);
- PoC-in-GitHub (labelled "unverified").

**Tier 3 (later or paid):** X, Reddit, Telegram, ISACs, Recorded Future, Google TI, Flashpoint, HIBP domain search (Pro).

**LinkedIn:** manual curation only (TI-45). LinkedIn's terms ban scraping, its API offers no reading of other feeds, and it has had no RSS since 2013. The app uses the same organisations' own RSS feeds instead.

**Source grading:** each source has an Admiralty grade (A–F reliability, 1–6 credibility), shown on items. News aggregators are C3 by default, and an alert links to the original vendor or CERT advisory.

## 4. Architecture
```
Scheduler -> FetchSource job (per source; rate limiter; ETag/If-Modified-Since; cursor)
          -> raw_items (JSONB) -> Normaliser -> upsert newer-wins -> Enrich (KEV/EPSS/exploits/ATT&CK/warninglists)
          -> Score -> Match assets -> Alerts -> Notifications (mail/Slack/Telegram/webhook)
          -> ItemPublished event -> Reverb -> Echo -> Livewire 4 components on private channels
```
- **Stack:**
  - Laravel 13 with the Livewire 4 starter kit and Flux; Filament 5 admin;
  - Supabase Postgres through the session pooler, with the private schema and the Data API off;
  - Redis (not provided by Supabase) for queues, Horizon and Reverb scaling;
  - Laravel Reverb.
- **Each connector** is a class implementing `SourceConnector { fetch(Cursor): RawBatch; normalise(RawItem): iterable<Record>; licence(): Licence; }`. Connectors are registered in config and switched on and off in the admin panel.
- **Libraries:**
  - `rootshell/cvss-calculator` for CVSS 4;
  - `cboxdk/laravel-ssrf` as the SSRF guard;
  - thin clients on Laravel's HTTP client for NVD, OSV, MISP and TAXII, since no maintained PHP clients exist.
- **Postgres:** typed columns plus JSONB raw data; `inet`/`cidr` columns; full-text search plus `pg_trgm`; monthly partitions with `pg_partman` for indicators and raw items; retention set per table.
- **Projects to learn from (study only, don't copy AGPL code):** MISP, OpenCTI's connector model, IntelOwl, OpenCVE and CIRCL vulnerability-lookup.

## 5. Data model (first version)
`sources`, `source_licences`, `fetch_runs`, `raw_items`, `vulnerabilities`, `vulnerability_aliases`, `vulnerability_metrics` (CVSS/EPSS history), `kev_entries`, `advisories`, `exploits`, `indicators`, `indicator_sightings`, `threat_reports`, `ransomware_victims`, `breaches`, `attack_techniques`, `item_attack_technique`, `assets`, `watch_rules`, `alerts`, `triage_events`, `curated_items`.

All item tables carry `tlp`, `source_id`, `first_seen_at`, `modified_at`, `admiralty` and, when tenancy is on, `tenant_id`.

## 6. TLP → ABAC matrix
| TLP | View | Notify | Export (STIX/CSV) | Send to external enrichment |
|---|---|---|---|---|
| CLEAR | anyone signed in | yes | yes | yes |
| GREEN | tenant/community | yes | within community | yes |
| AMBER | named orgs or access list | members only | no (lead may approve) | no |
| AMBER+STRICT | own org's access list | members only | no | no |
| RED | named users only | **never** | **never** | **never** |

## 7. Security (adds to the blueprint's ASVS L2)
STRIDE threats specific to this app, for THREATS.md:
- feed poisoning or a hijacked source (TI-04, TI-05);
- stored XSS from feed text (TI-23);
- SSRF through source URLs (TI-05);
- malicious PoC downloads (TI-13);
- TLP leaks through notifications, exports or enrichment (TI-40);
- API key theft (encrypted, write-only keys; `.env` blocked by hooks);
- WebSocket channel authorisation bypass (ABAC on every channel);
- licence breach (TI-41, TI-42).

## 8. Build order (blueprint stages)
1. **Stage 0–1:** brief, APPLICABILITY.md and SPEC.md built from section 2, keeping the TI IDs.
2. **Stage 2:** DESIGN.md (schema first), THREATS.md and the risk register. A DPIA is needed only if personal data is stored (HIBP lookups, analyst accounts).
3. **Stage 3:** TASKS.md. One task per connector, each with recorded fixtures (no live calls in CI).
4. **Stage 4, in phases:**
   - **Phase A (MVP):**
     1. Skeleton: sources, fetch runs, raw items, the health page.
     2. Connectors: KEV → EPSS → cvelistV5 → Vulnrichment → OSV/GHSA/Packagist → NVD → CIRCL → EUVD → VulnCheck KEV.
     3. Then: scoring, assets and watch rules, the Reverb dashboard, email alerts.
   - **Phase B:** exploit/PoC, vendor and government RSS, MY/SG scrapers, Tier 2 news RSS, curated items.
   - **Phase C:** IOC feeds plus warninglists, ransomware and breaches, ATT&CK mapping, Slack/Telegram/webhook alerts, STIX export.
5. **Stages 5–9:** VERIFY, REVIEW, PR/CI, release (SBOM), then operate.
6. **After the core, add modules one at a time** through the enhancement flow (E1), each behind its own flag:
   - set up the module structure (E0), right after Stage 3 of the core;
   - write the project skills (E7);
   - **TVM** (E2) → **AI threat intelligence** (E4) → **OSINT** (E5) → backlog items in the order of value, reviewed each month (E3).

## 9. Definition of done (per task)
- Pint, PHPStan level 8 and Pest are green; the Stop-hook gate passes.
- The TI IDs the task covers have passing tests.
- Connectors are tested against recorded fixtures, including a malformed payload and an oversize payload.
- No new `Gate::before` bypasses; every Livewire action and broadcast channel checks ABAC.
- The licence record and attribution are present for any new source.
- VERIFY.md has its evidence line.
- The PR passes the `quality` and `security` checks, and a human merges it.

## 10. Open items to confirm while building
- NVD rate limits.
- CISA and MyCERT RSS URLs.
- EUVD licence.
- Wordfence and OpenCVE terms.
- Whether the Cyber Security News feed fetches correctly (it was blocked from the research sandbox).
- Whether the app will be sold, which sets `APP_COMMERCIAL` and decides which sources may be enabled.

## 11. Built to grow: modules and continuous enhancement
The app is a **core plus modules**. New capabilities, starting with Threat and Vulnerability Management (TVM), are added without rewriting the core.

**Extension rules (enforced from the first version):**
- **TI-50** Each capability lives in its own module under `app/Modules/<Name>/`, with its own service provider, migrations, routes, Livewire components, Filament resources, policies, ABAC rules, config, tests and `MODULE.md`. A module talks to the core only through contracts and events, never by editing core internals.
- **TI-51** The core publishes stable extension points:
  - contracts: `SourceConnector`, `Enricher`, `Scorer`, `Matcher`, `Notifier`, `Exporter`, `Importer`, `DashboardWidget`;
  - domain events: `ItemPublished`, `ItemRescored`, `AlertRaised`, `TriageChanged`, `AssetChanged`, `FindingOpened`, `FindingClosed`.
  
  Contracts are versioned. A breaking change needs an ADR and a deprecation period of one release.
- **TI-52** Each module is switched on per environment or tenant with a Laravel Pennant feature flag, managed in the admin panel. A disabled module adds no routes, menus, jobs or channels.
- **TI-53** Each module registers its ABAC resources and actions with the policy engine, and the admin simulator covers them. The default is deny.
- **TI-54** Migrations are additive only: no destructive change without a two-step expand-and-contract release.
- **TI-55** Each module carries its own TI-xx IDs (block numbers below), tests, VERIFY lines and a CHANGELOG entry. CI runs the whole suite, so a module can't break the core.
- **TI-56** Settings, sources and scoring weights are data or config, not code, so most enhancements need no deploy.

**ID blocks:** core TI-01–TI-56; TVM TV-01…; AI threat intel AI-01…; OSINT OS-01…; later modules each get their own prefix (ASM-, IR-, CMP-, PIR- and so on).

**Enhancement process (continuous):**
1. Raise an idea as a GitHub issue using the "Enhancement" form.
2. Write it into MASTER.md §12 (backlog), or into a new module spec `docs/modules/<name>/SPEC.md`, with new IDs.
3. Run it through the normal stages, using the enhancement prompt in MASTER-PROMPT.md.
4. Release it behind a flag, then switch it on.
5. Record lessons in L1.

Each release updates the risk register, THREATS.md and the SBOM.

## 12. Roadmap and backlog of modules
**Module 1: Threat and Vulnerability Management (TVM), next after phase C**
- **TV-01 Asset inventory:** an import or CRUD list of assets (servers, apps, cloud, network devices, software and versions, owner, business criticality, exposure: internet-facing or internal, data classification). CPE and purl are matched automatically.
- **TV-02 Findings import:** results from scanners and SCA tools via importers:
  - SARIF (Semgrep, CodeQL), CycloneDX and SPDX SBOMs with VEX;
  - Trivy, Grype, OSV-Scanner, Dependabot alerts;
  - Nessus/Tenable, OpenVAS/Greenbone, Qualys CSV/XML;
  - an "Other" CSV mapping.
  
  Results are de-duplicated into **findings**, one per asset and vulnerability.
- **TV-03 Contextual risk score:** combines CVSS 4, EPSS, KEV, exploit availability, asset criticality, exposure and compensating controls. Uses SSVC decisions (Act, Attend, Track*, Track), and shows the calculation.
- **TV-04 Remediation SLAs:** tiers from the blueprint's vulnerability-management template. For example, KEV plus internet-facing is due in 7 days; Critical 15; High 30; Medium 90; Low 180. The tiers are configurable. Overdue findings escalate.
- **TV-05 Workflow:** Open → Assigned → In remediation → Fixed → Verified (closed by re-scan or new evidence), with these side routes:
  - Risk accepted: needs an approver, a reason, an expiry and the ISO 31000 risk link;
  - False positive;
  - Mitigated by a compensating control.
- **TV-06 Ticketing:** two-way sync with GitHub Issues, Jira or ServiceNow through `Exporter`/`Importer` contracts. Webhooks are signed.
- **TV-07 Threat-informed prioritisation:** when the core publishes a new KEV entry, EPSS jump, exploit or campaign, the matching findings are re-scored and their owners alerted within 15 minutes.
- **TV-08 VEX and SBOM:** keep an SBOM per app, produce OpenVEX statements (not affected, affected, fixed or under investigation) and track CRA/SBOM readiness.
- **TV-09 Metrics:** MTTR by severity, SLA compliance %, open risk over time, risk acceptances due to expire, top vulnerable assets, KEV exposure. The dashboard can be exported to PDF/CSV.
- **TV-10 Audit and evidence:** every state change is audited with a reason. Evidence packs map to ISO 27001 A.8.8, NIST SSDF RV.1–RV.3, PDPA and Malaysia's Cyber Security Act 2024 obligations.

TVM reuses the core feeds, scoring, ABAC, notifications and admin panel. It adds only the asset, finding, SLA and exception logic.

**Module 2: AI-based threat intelligence (prefix AI-)**
Guardrails apply to every AI feature:
- AI output is a suggestion, labelled "AI-generated", with the source items cited and linked. It never changes a score, TLP or status without a human click.
- **Data by TLP:** only CLEAR/GREEN text may go to an external model API. AMBER and RED items may only use a self-hosted model (for example Qwen3 via vLLM or Ollama on your own GPU), or no AI.
- **Model choice:** behind an `LlmProvider` contract (external API or self-hosted), set per tenant. Prompts and model versions are stored, and every call is logged (ISO 42001, the AI-use policy, EU AI Act transparency).
- **Prompt-injection defence:** feed text is untrusted. It goes in as quoted data, never as instructions. The model gets no tools that can fetch URLs or change data. Output is schema-validated and HTML-escaped.
- **Evaluation:** a golden set of labelled items, run in CI for each prompt or model change. Precision and recall targets are recorded in VERIFY.md.

Requirements:
- **AI-01 Summaries:** a three-line summary plus "why it matters" for each item and cluster, in English and Bahasa Melayu.
- **AI-02 Extraction:** pull CVEs, IOCs, malware names, threat actors, ATT&CK techniques, affected products and sectors from unstructured reports and news into structured fields. Results go to a review queue, and a person accepts each one.
- **AI-03 Clustering and de-duplication:** group stories about the same campaign or CVE from many sources, using embeddings (pgvector on Supabase), into one "event" with a timeline.
- **AI-04 "Does this affect me?":** explains the match between an item and your assets or findings (TVM), with confidence and the evidence.
- **AI-05 Ask the intel (RAG chat):** questions answered only from stored items within the user's TLP and ABAC rights, always with citations. It says "not found" rather than guessing.
- **AI-06 Trend and anomaly detection:** spikes in mentions of a CVE, actor or sector, or of Malaysia/APAC, across sources. This is statistical, with an AI explanation.
- **AI-07 Prioritisation assist:** suggests SSVC decisions and remediation steps, which a person confirms.
- **AI-08 Report drafting:** weekly threat briefs, executive and board summaries, and advisory drafts in TLP format, for a person to edit and approve.
- **AI-09 Detection content assist:** draft Sigma/YARA/KQL queries from a report, marked untested, to be tested in a lab before use.
- **AI-10 Translation:** non-English sources (JVN, CNVD via CIRCL, CERT-FR, Telegram exports) translated with the original kept.

**Module 3: OSINT (prefix OS-)**
Legal and ethical guardrails apply to every OSINT feature:
- **Passive only:** no scanning, logging in, buying data, joining closed forums, or interacting with threat actors.
- **Allowed sources and terms:** only sources whose terms allow it, and robots.txt is respected.
- **Scope and approval:** each target needs a documented legal basis and scope. Collections are limited to the organisation's own assets, brands and staff (with consent), or to public threat-actor data. An intel lead approves each new collection.
- **Personal data:** minimised and kept only as long as the retention period, with a DPIA under PDPA. There is no profiling of private individuals.
- **Retention:** raw OSINT is kept for 90 days by default.
- **Malaysian law:** the Computer Crimes Act 1997, the Communications and Multimedia Act 1998, PDPA and the Cyber Security Act 2024 are reviewed with counsel before go-live.

Requirements:
- **OS-01 Watchlists:** keywords, your domains, brands, executives' corporate email domains, IP ranges, app names and code-repository names.
- **OS-02 Surface-web monitoring:** news and blog RSS, paste sites with published APIs or feeds, and GitHub code search through the API (leaked keys and configs mentioning your domains). Results are matched against the watchlists.
- **OS-03 Domain and certificate intel:** CertStream/crt.sh for new certificates that look like your brands, newly registered typosquat domains (dnstwist-style permutations generated locally), and WHOIS/RDAP lookups through approved APIs. A suspect domain is never visited directly; any screenshot comes only from a sandboxed third-party service such as urlscan.io, with its terms respected.
- **OS-04 Social signals:** Bluesky Jetstream, Mastodon hashtags and, if paid for, the X API. Telegram only through exports or a vetted commercial feed (legal review first). LinkedIn only as curated link-outs.
- **OS-05 Leak and breach exposure:** the HIBP domain search (Pro plan) for your own domains, RansomLook and ransomware.live (non-commercial) mentions of your organisation, suppliers and sector.
- **OS-06 Dark-web signals (optional, commercial only):** through a licensed provider's API (for example Flashpoint, Intel 471 or SOCRadar), never direct crawling.
- **OS-07 Enrichment pivots:** from an IOC or domain to passive DNS, ASN, geolocation and reputation, through approved APIs (OTX, AbuseIPDB, GreyNoise, CIRCL passive DNS), within quotas and TLP rules.
- **OS-08 Entity graph:** links between actors, malware, infrastructure, CVEs, victims and sources (STIX relationships), shown as a graph that can be explored.
- **OS-09 Case notebook:** an analyst workspace with pinned items, notes, the Admiralty grade per piece of evidence and export to STIX/PDF, with chain-of-custody hashes.
- **OS-10 Collection management:** each feed and watch has a requirement owner (the PIR, a priority intelligence requirement), a review date and a value score. Low-value collections are retired.

**Other features worth adding (backlog):**

| Prefix | Feature | Summary |
|---|---|---|
| PIR- | Intelligence requirements | Stakeholders' questions (for example "ransomware on Malaysian banks") drive which feeds, watches and reports run (the intelligence cycle) |
| ACT- | Threat actor profiles | Actor pages with aliases (MISP galaxy, ATT&CK groups), motives, targeted sectors and countries, TTPs and latest activity |
| SEC- | Sector and geo views | Filters and dashboards for Malaysia, ASEAN and your industry (finance under RMiT, government, healthcare, energy) |
| MAP- | Live threat map | A global and APAC map of attack and IOC activity, built from aggregate data only |
| CAL- | Patch calendar | Patch Tuesday, Oracle CPU, vendor cycles, and KEV due dates against your assets |
| SUP- | Supplier risk | Vendors and SaaS you use, matched against breaches, ransomware leaks and their advisories |
| API- | Public REST API and webhooks | Token-scoped, TLP- and ABAC-filtered, rate-limited; for a SIEM, SOAR or other tools |
| MOB- | Mobile and PWA push | An installable web app with push alerts for critical items |
| GAME- | Exercises | Tabletop scenarios built from real current threats, linked to IR- |


| Prefix | Module | Summary |
|---|---|---|
| ASM- | Attack surface monitoring | Your own domains and certificates (crt.sh/CertStream), exposed services through approved APIs only, typosquat and phishing domain watch |
| IR- | Incident and case management | Cases from alerts, timeline, playbooks, the breach register (PDPA 72 h), links to the blueprint's incident template |
| TX- | TAXII 2.1 server and MISP sync | Share and receive STIX within TLP rights |
| HUNT- | Threat hunting | ATT&CK coverage map, Sigma/YARA rule library, IOC sweep export to a SIEM |
| CMP- | Compliance mapping | Map controls and findings to ISO 27001, NIST CSF 2.0, PCI DSS, the RMiT (BNM) and NACSA codes of practice |
| BRAND- | Brand and credential exposure | HIBP domain monitoring (Pro), leak and ransomware mentions of your organisation |
| REP- | Reporting | Scheduled executive and board reports, a weekly threat brief |

## 13. Skills from GitHub (adding agent skills safely)
Details and the candidate list are in `research/github-skills.md`. Skills use the SKILL.md format. They go in `.claude/skills/<name>/` or are installed as a pinned plugin (`/plugin install`).

**Rules:**
- **SK-01 Vet before install:**
  - read the whole SKILL.md and every bundled script, hook, MCP server and `bin/` file;
  - record the repo, commit SHA, licence, what it runs and any network calls in `docs/skills/REGISTER.md`;
  - an intel lead or the repo owner approves it.
- **SK-02 Pin and freeze:** install from a tagged commit, not `main`. Auto-update stays off for third-party marketplaces. Updates are reviewed as a diff, like a dependency (Dependabot-style).
- **SK-03 Prefer prompt-only skills:**
  - skills with scripts, hooks or MCP servers need a stronger review, because they run outside the sandbox (a Jan 2026 study found about a quarter of public skills had vulnerabilities, and those with scripts were twice as likely);
  - reject any skill that disables TLS checks, reads `.env` or secrets, or calls unknown hosts.
- **SK-04 The kit's guard rails still apply:** a skill cannot loosen the permissions or hooks in `.claude/settings.json`, and the deny rules always win.
- **SK-05 Relevance only:** install only skills tied to a stage or module of this app. Domain collections are read as references, and the useful parts are rewritten into our own project skills.
- **SK-06 Own project skills:** built with `skill-creator`, with no scripts and no network calls, kept under `.claude/skills/` in the repo, reviewed in PRs and tested on a sample task.

**Recommended set (verified on 2026-12-12):**

| Use | Skill (source) | Notes |
|---|---|---|
| Laravel, Livewire, Pest, Filament | Laravel Boost guidelines and skills (`laravel/boost`, MIT), including Filament's `filament-development` | Already in the blueprint. The docs search calls Laravel's API. DB tools use a read-only role. |
| Supabase and Postgres | `supabase/agent-skills` (MIT): `supabase`, `postgres-best-practices` | Dev project only, read-only |
| UI | UI/UX Pro Max (pinned, MIT), Anthropic `frontend-design` | Already in the blueprint |
| Testing and skill authoring | Anthropic `webapp-testing`, `skill-creator` | |
| Security review | Claude Code `/security-review`; Trail of Bits `static-analysis` (Semgrep/CodeQL), `insecure-defaults`, `differential-review` (CC-BY-SA-4.0); `agamm/claude-code-owasp` (MIT) | `/security-review` is not hardened against prompt injection, so use it on trusted branches only |
| Detection content | Trail of Bits `yara-authoring` | For AI-09 and HUNT- |
| SBOM/VEX | `CycloneDX/skills` (Apache-2.0, reference files only) | For TV-08 and release |
| Domain reference (read, don't bulk-install) | `mukul975/Anthropic-Cybersecurity-Skills` (Apache-2.0, about 817 skills, not from Anthropic): MISP, STIX/TAXII, OpenCTI, Sigma | Many bundle scripts, and the MISP example disables TLS. Rewrite what you need into project skills. |

**Project skills to write (SK-06):** `ti-connector` (how to add a source: the contract, licence record, fixtures, tests), `ti-module` (module skeleton and the E1 flow), `ti-security` (defang and escape, SSRF, TLP/ABAC checks), `ti-tvm-importer` (adding a scanner or SBOM importer), `ti-ai-guardrails` (TLP routing, prompt-injection defences, evaluation).

**Skills inside the app (AI module):** the AI module may load analyst playbooks, such as "triage a KEV addition" or "write a weekly brief", as prompt-only, SKILL.md-style files stored in the repo. They follow the same vetting rules (SK-01–SK-03), never contain executable code, and are versioned and evaluated like prompts (AI guardrails).

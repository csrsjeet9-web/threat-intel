# THREATS 001: Threat Intelligence Live Updates, core release

Spec: ./SPEC.md   Design: ./DESIGN.md   Status: Draft   <!-- Draft -> Reviewed -->
System model: docs/security/THREAT-MODEL.md

This is the stage 2 threat model that MASTER-PROMPT S2 calls `docs/THREATS.md` (BRIEF §7 kit paths;
SPEC "Threat model" names this file). Method: the four questions, STRIDE per element and flow, LINDDUN
for personal data. Every MASTER §7 threat is covered. No new acceptance criteria are proposed: each threat
maps to an existing TI AC, an ASVS ID from SPEC, or a risk-register entry. The light DPIA is
docs/privacy/DPIA.md.

## 1. What are we working on?
The app pulls hostile, third-party data (vulnerability, IOC, ransomware and news feeds) over HTTPS,
stores it raw, then as typed records with a TLP label, scores it, matches it against each user's assets,
and pushes item ids live over Reverb and alerts over email, Slack, Telegram and signed webhooks. Users
are Viewers, Analysts and Intel leads (feed roles) and the kit's four admin roles (panel only).

```mermaid
flowchart LR
  subgraph EXT1 [Untrusted: feed sources]
    feeds[(CISA, FIRST, NVD, OSV, abuse.ch, RSS ...)]
  end
  subgraph EXT2 [User-chosen destinations]
    hook[Webhook / Slack / Telegram]
    mail[Mail provider]
  end
  browser([Browser: viewer / analyst / intel lead / admin])
  subgraph APP [Trust boundary: our server]
    gw[OutboundHttp gateway: HTTPS, allowlist, SSRF guard, size cap]
    jobs[Queue jobs: fetch, normalise, enrich, score, match, deliver]
    pdp{ABAC PDP + TLP policies}
    lw[Livewire pages]
    fil[Filament admin]
    rev[Reverb]
  end
  db[(Supabase Postgres, schema laravel)]
  feeds -- HTTPS --> gw --> jobs --> db
  jobs --> pdp
  jobs -- ids only --> rev -- WSS private channels --> browser
  browser -- HTTPS session --> lw --> pdp
  browser -- HTTPS session + 2FA --> fil
  jobs -- via gw --> hook
  jobs --> mail
  lw --> db
  fil --> db
```

New trust boundaries for this spec:
- Feed sources to the app: all content is hostile.
- The app to user-entered webhook and Slack URLs: user-controlled outbound destinations.
- Reverb private channels: a second delivery path to the browser.

## 2. What can go wrong?
L = likelihood, I = impact (1-5, docs/risk/RISK-REGISTER.md §1). Score = L x I, before mitigation.

| ID | Element / flow | STRIDE | Threat (attacker does...) | L | I | Score |
|---|---|---|---|---|---|---|
| 001-T1 | feed -> fetch | T / S | Poisons a feed or hijacks a source (DNS, account, mirror) to inject false or malicious records, or floods/empties it (MASTER §7) | 3 | 4 | 12 |
| 001-T2 | feed text -> pages, broadcasts, mail | T / E | Puts `<script>` or HTML in a CVE description, RSS title or IOC so it runs in a user's or admin's browser (stored XSS, MASTER §7) | 3 | 4 | 12 |
| 001-T3 | fetch -> source URL, redirect | I / E | Makes the server request an internal address: a redirect from a source, a changed source URL, DNS rebinding to 169.254.169.254 or 127.0.0.1 (SSRF, MASTER §7) | 2 | 4 | 8 |
| 001-T4 | user webhook / Slack URL -> deliver | I / E | Enters a webhook URL pointing at an internal service or metadata endpoint, or a host that later resolves internally (SSRF via webhook) | 2 | 4 | 8 |
| 001-T5 | exploit/PoC rows | E | Gets the app (or an analyst via a link) to download or run a malicious PoC repository (MASTER §7) | 2 | 5 | 10 |
| 001-T6 | indicator rows | I / E | Gets the app to visit, resolve, preview or screenshot an IOC, tipping off the attacker or hitting malware infrastructure | 2 | 4 | 8 |
| 001-T7 | notify / export / enrich / broadcast | I | Leaks an AMBER, AMBER+STRICT or RED item through an alert, STIX export, external enrichment call or channel (TLP leak, MASTER §7) | 3 | 4 | 12 |
| 001-T8 | source API keys | I | Steals a feed API key from the panel, logs, exports, error pages or the repo (MASTER §7) | 2 | 3 | 6 |
| 001-T9 | /broadcasting/auth, channel names | E / I | Subscribes to another user's or a higher-TLP channel (channel authorisation bypass, MASTER §7) | 2 | 4 | 8 |
| 001-T10 | stored news, exports, non-commercial feeds | none (compliance; MASTER §7 lists it) | Stores full articles or excerpts, exports a no-redistribution source, or enables a non-commercial feed in a commercial deployment (licence breach, MASTER §7) | 3 | 3 | 9 |
| 001-T11 | assets, watch rules, alert targets, `{id}` and Livewire ids | E / I | Changes an id in a URL or a Livewire public property to read or edit another user's records (IDOR) | 3 | 4 | 12 |
| 001-T12 | Livewire forms, model writes | T / E | Sends extra fields (`tlp`, `tenant_id`, `user_id`, `source_id`) to raise or lower TLP or take ownership (mass assignment) | 3 | 4 | 12 |
| 001-T13 | Filament panel, intel-lead grant | E | An intel lead with `admin.access` (ADR-0008) reaches users, impersonation, settings or keys | 2 | 4 | 8 |
| 001-T14 | Livewire actions | E | Calls a triage, TLP-change, export or curated-item action directly without the role | 3 | 4 | 12 |
| 001-T15 | webhook receiver | S / R | Replays or forges an alert webhook to the user's own system | 2 | 3 | 6 |
| 001-T16 | failed fetch / schema error | D / T | Makes a failure path fail open: partial data committed, older good data overwritten, no alert (Top 10:2025 A10) | 3 | 3 | 9 |
| 001-T17 | XML feeds (RSS, CSAF, CVRF) | I / D | Uses XML external entities or entity expansion to read files or exhaust memory (XXE) | 2 | 4 | 8 |
| 001-T18 | queue jobs | E | A job acting "as system" notifies or exports items to a user who may not see them (confused deputy) | 2 | 4 | 8 |
| 001-T19 | oversize or slow responses | D | Sends a huge or never-ending response to exhaust memory, disk or workers | 3 | 3 | 9 |
| 001-T20 | TLP rules for community / RED | I | An unclear "community" or RED rule lets an Analyst or Viewer see RED or AMBER (SPEC Q-7, Q-9) | 2 | 4 | 8 |

Skipped, with reason:
- File uploads: the core has none (branding uploads are kit features, already threat-modelled).
- Payment or money flows: none.

### Privacy (LINDDUN)
| ID | Category | Threat | L | I |
|---|---|---|---|---|
| 001-P1 | Linking | A user's assets and watch rules reveal their organisation's software stack and exposure; combined with alerts they show what is unpatched | 2 | 4 |
| 001-P2 | Identifying | Ransomware-victim and breach records may name people (small businesses, sole traders) | 3 | 2 |
| 001-P3 | Non-repudiation | Triage reasons and export approvals are permanently attributed to a user (intended for audit; users must know) | 2 | 2 |
| 001-P4 | Detecting | Access decision logs and audit logs (user id, IP) show who looked at which AMBER/RED item | 2 | 2 |
| 001-P5 | Data disclosure | Alert targets (Slack/webhook URLs, Telegram chat ids) and emails leak through logs or a broken owner check | 2 | 3 |
| 001-P6 | Unawareness | Users don't know what is logged or kept, or how long | 2 | 2 |
| 001-P7 | Non-compliance | Personal data kept longer than needed, or no export/delete path (PDPA, docs/privacy/DPIA.md) | 2 | 3 |

### Abuse cases (all already covered by SPEC ACs; listed for test design)
- IF a user requests another user's asset, watch rule or alert target THEN THE SYSTEM SHALL respond 404 and change nothing (TI-31.1).
- IF a user may not view an item THEN THE SYSTEM SHALL neither authorise them on a channel that carries it nor send it to them (TI-30.2).
- IF a webhook URL fails the HTTPS, SSRF or allowlist check THEN THE SYSTEM SHALL refuse to save it and re-check before each delivery (TI-32.4).
- IF a fetch fails schema or volume checks THEN THE SYSTEM SHALL mark the run failed and keep earlier data (TI-04.1, TI-04.2).

## 3. What are we going to do about it?
| Threat | Mitigation | Proof (AC / test / ASVS ID) | Residual | Risk ID |
|---|---|---|---|---|
| 001-T1 | Schema validation per connector; 5x / 0.2x volume check; nothing committed on failure; per-source kill switch; field provenance; warninglist flag; HTTPS + host allowlist | TI-04.1, TI-04.2, TI-04.3, TI-05.1, TI-05.2, TI-10.2, TI-21; V2.2.1, V16.5.2, V16.5.3 | medium (a valid-looking false record still passes) | R-4 |
| 001-T2 | Escaped output only (`{{ }}`, `x-text`); no `{!! !!}` on feed fields (arch test); broadcasts carry ids only; mail templates escape; defang component | TI-23.1, TI-23.2; V1.1.2, V1.2.1, V3.2.2 | low | R-5 |
| 001-T3 | `OutboundHttp`: HTTPS only, per-source host allowlist, `cboxdk/laravel-ssrf` on the resolved IP with the connection pinned to it, redirects refused, timeouts | TI-05.1, TI-05.2, TI-05.4; V1.3.6, V12.2.1, V13.2.4, V15.3.2 | low | R-6 |
| 001-T4 | Same gateway; admin-managed webhook host allowlist; checks on save **and** before each delivery; no redirects | TI-32.4, TI-05.2; V1.3.6, V13.2.4, V15.3.2 | low | R-15 |
| 001-T5 | Exploit URLs stored as text and links only, never fetched, cloned or run; "unverified PoC" label | TI-13; V13.2.4 | low | R-7 |
| 001-T6 | Indicators never passed to `OutboundHttp` (arch test); defanged, never links; no previews | TI-22, TI-23.1; V13.2.4, V3.2.2 | low | R-7 |
| 001-T7 | One ABAC decision path for view, notify, export, enrich (deny policies for RED and AMBER); per-user fan-out on `users.{id}.items`; ids-only payloads; AMBER export only with an audited approval; RED never notified or exported | TI-30.2, TI-32.3, TI-40.2, TI-40.3, TI-40.4, TI-44.1, TI-44.2; V8.2.2, V14.2.3, V16.3.2 | low-medium | R-8 |
| 001-T8 | Keys in `.env` (unreadable to Claude) or `SettingsRepository` encrypted write-only secrets; never logged (HTTP client log redaction), never broadcast or exported; gitleaks in CI | TI-43.2; V11.3.2, V11.3.3, V13.3.2, V16.2.5 | low | R-9 |
| 001-T9 | Channel callbacks check the user id and feed role through ABAC (default deny); AMBER/RED only on per-user channels after a PDP check; Reverb `allowed_origins`; `/broadcasting/auth` behind `auth` | TI-30.1, TI-30.2; V4.4.2, V4.4.4, V8.2.1 | low | R-10 |
| 001-T10 | Licence record per source; attribution shown; export blocked where redistribution is forbidden (EUVD); news stored as title + link + date only, summaries only by curators; non-commercial sources refused when `APP_COMMERCIAL=true` | TI-24, TI-41.1, TI-41.2, TI-41.3, TI-42, TI-45 | low-medium | R-11, R-14 |
| 001-T11 | Kit owner policy on assets, watch rules and alert targets; `whereAccessible()` on lists; `#[Locked]` on every Livewire id property plus `Gate::authorize` in each action; 404 on deny | TI-31.1; V8.2.2, V8.3.1 | low | |
| 001-T12 | `#[Fillable]` allowlists exclude `tlp`, `tenant_id`, `user_id`, `source_id`; values set server-side; TLP changed only through `ChangeTlpLabel` | TI-31.1, TI-40.5; V2.2.1, V8.2.3 | low | |
| 001-T13 | Intel-lead gets only `admin.access`, `sources.view`, `sources.manage`; every other ability is denied by AdminGate (403); keys need `settings.integrations.manage` | TI-43.1, TI-43.2, ADR-0008 negative tests (IntelLeadPanelAccessTest); V8.2.1 | low | |
| 001-T14 | `Gate::authorize` inside each action class (triage, retag, approve-export, export, create curated); actions are POST/Livewire, never GET | TI-33.2, TI-40.5, TI-44.1, TI-45; V3.5.3, V8.2.1 | low | |
| 001-T15 | HMAC-SHA-256 over timestamp + body; timestamp header so receivers can reject old messages; per-target secret, encrypted and write-only | TI-32.1; V11.4.1, V13.2.1 | low (receiver must check the timestamp) | |
| 001-T16 | Checks run before commit; one transaction per batch; failed run keeps earlier data and alerts admins (panel + email) | TI-04.1, TI-04.2, TI-02.2; V2.3.3, V16.3.4, V16.5.2, V16.5.3 | low | R-4, R-13 |
| 001-T17 | `LIBXML_NONET`, no entity substitution, size cap before parsing | TI-10.1 (fixtures), TI-05.3; V1.5.1 | low | |
| 001-T18 | `DeliverAlertJob` and `ExportStixBundle` reload the user and check `notify`/`export` as that user, not as the system | TI-32.3, TI-40.2, TI-44.1; V8.2.2 | low | R-8 |
| 001-T19 | Streamed size cap per source; timeouts; `min_interval`; `WithoutOverlapping` | TI-01, TI-05.3; V15.2.2 | low | |
| 001-T20 | Decided in SPEC (Q-7, Q-9): community = all signed-in users; RED only to named intel leads; deny policies `feed-red-needs-intel-lead`, `feed-amber-needs-analyst`; grant wrapper refuses non-intel-leads on RED; matrix tests per role x TLP | TI-40.2, TI-40.6; V8.2.2 | low | R-16 |
| 001-P1 | Assets, watch rules and alerts are owner-only; never broadcast on shared channels; never sent to enrichment | TI-31.1, TI-30.2; V8.2.2 | low | |
| 001-P2 | Store only what the source publishes; no enrichment of names; retention as for items; listed in the DPIA | DPIA §2, §7 | low | |
| 001-P3 | Intended audit; stated in the privacy notice (DPIA §5) | TI-33.3, TI-44.2; V16.2.1 | low | |
| 001-P4 | Kit decision log; access limited to `decisions.view`/`audit.view` admins | V16.3.2 | low | |
| 001-P5 | Alert targets encrypted at rest; secrets write-only; HTTP logs redact URLs with tokens; owner-only | TI-31.1, TI-32.1; V16.2.5 | low | |
| 001-P6 | Privacy notice listing data, purposes and retention (DPIA §5) | DPIA | low | |
| 001-P7 | Retention per table (DESIGN §1.8); account deletion exists (starter kit); portability recorded as a gap in the DPIA | DPIA §5, §7 | medium (no export yet) | |

## 4. Did we do a good enough job?
Filled in at stage 6 by the security review: every mitigation has a passing test or a register entry.
| Reviewer | Date | All mitigations proven? | Notes |
|---|---|---|---|
| | | | |

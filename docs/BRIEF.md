# Brief: Threat Intelligence Live Updates

Status: Approved (2026-12-13)   Stage: 0
Source of intent: `docs/MASTER.md` (v2, 2026-12-12), section 1. Everything here traces to it; nothing is added.

## 1. Intent (MASTER §1)
A web app that shows, **as they happen**, the latest information-security **threats and
vulnerabilities** from trustworthy sources. It ranks them by real risk and tells each user when
something affects **their** systems. Everything shown must be:
- traceable to its source,
- used within that source's licence (MASTER §3),
- shared only within its TLP 2.0 label (MASTER §6).

## 2. Who it is for and why
- **Context:** personal / learning use. The app will not be sold, so `APP_COMMERCIAL=false`
  (answers MASTER §10, item 6). Non-commercial sources (abuse.ch ThreatFox/URLhaus, ransomware.live)
  may be enabled, with their licence records and attribution.
- **Why:** one place to see new CVEs, KEV additions, EPSS rises, IOCs, advisories and research,
  ranked by priority (Act / Attend / Track, TI-11), with alerts when a watched asset matches (TI-31).

## 3. Users and roles (MASTER §1, on the kit's ABAC module and admin panel)
| Role | Can |
|---|---|
| Viewer | See TLP:CLEAR and GREEN items within their tenant; manage their own watchlist and alerts |
| Analyst | Viewer, plus: see AMBER items on access lists, add curated items (LinkedIn or news link-outs), change triage status, add notes |
| Intel lead | Analyst, plus: approve sharing, raise or lower a TLP label, manage sources, see RED items when named on them, export STIX |
| Admin (the kit's 4 admin roles: super-admin, security-admin, support, config-admin) | Sources and API keys, feature flags, users, ABAC policies, audit |

- **Tenancy:** single-tenant by default (`ABAC_TENANCY=false`); switch on for an MSSP or
  multi-organisation setup. The kit's `config/abac.php` defaults to `true`; the owner has set
  `ABAC_TENANCY=false` in `.env` (confirmed with `php artisan config:show abac.tenancy`).

## 4. Scope of the core release (MASTER §2, TI-01 to TI-56)
| Area | IDs |
|---|---|
| Ingestion: per-source schedule, raw-then-typed idempotent storage, newer-wins merge, failure and volume checks, HTTPS + allowlist + size limits + SSRF guard | TI-01 to TI-05 |
| Vulnerabilities: multi-source build with field provenance, Act/Attend/Track priority, live re-score, "unverified PoC" label | TI-10 to TI-13 |
| Threats: IOCs, malware/C2, ransomware victims, breaches, alerts, news; warninglists; never visit an IOC; defang and escape; news as headline + link + own-words summary | TI-20 to TI-24 |
| Live updates and alerts: Reverb broadcast on ABAC-authorised private channels, assets and watch rules, alert delivery (email, Slack, Telegram, HMAC webhook), triage with audit | TI-30 to TI-33 |
| Sharing, licences, admin: TLP matrix, licence records and attribution, commercial switch, source admin and health, STIX 2.1 export, curated items | TI-40 to TI-45 |
| Built to grow: modules, contracts and events, Pennant flag per module, ABAC registration, additive migrations, per-module IDs, settings as data | TI-50 to TI-56 |
| Quality (ISO 25010): p95 < 500 ms at 1M items; event to browser < 5 s; 99.5% availability; backlog clears within 1 h; WCAG 2.2 AA; ASVS 5.0 L2 | MASTER §2 "Quality" |

Sources: MASTER §3, Tier 1 first in the listed order, then Tier 2 news/research RSS. Tier 3 is later or paid.

## 5. Out of scope for the core release (MASTER §1)
- Blocking or response actions.
- SIEM or EDR integration (webhook only).
- Dark-web crawling (never; OS-06 uses only licensed providers).
- Telegram, X or Reddit ingestion.
- AI features (module AI-, MASTER §12).
- OSINT watchlists (module OS-, MASTER §12).
- Threat and Vulnerability Management (module TV-, MASTER §12).
- TAXII 2.1 server (planned for v2, TI-44).
- LinkedIn ingestion of any kind other than curated link-outs (TI-45).

## 6. Constraints
- **Stack:** Laravel 13, Livewire 4 starter kit + Flux, Filament 5 admin, Pennant, Reverb, Pest,
  PHPStan level 8 (MASTER §4, §9). Native Windows, hooks in Git Bash (CLAUDE.local.md).
- **Database:** SQLite now; Supabase Postgres (`threat-intel-dev`, Singapore, Data API off, SSL
  enforced) when the SB prompts run. Postgres-only features in MASTER §4 (JSONB, `inet`/`cidr`,
  `pg_trgm`, `pg_partman`) wait until then and need a design decision for SQLite tests.
- **Secrets:** the API keys live in `.env` as `NVD_API_KEY`, `ABUSECH_AUTH_KEY`, `OTX_API_KEY`,
  `VULNCHECK_API_TOKEN`; later also as encrypted write-only settings (TI-43).
- **Security rules:** never fetch, resolve or render an IOC as a link; defang and escape all feed
  text; SSRF guard and host allowlist on every outbound request; ABAC in every Livewire action,
  policy, query scope and broadcast channel; TLP matrix enforced.
- **Tests:** connectors tested only against recorded fixtures in `tests/Fixtures/<source>/`,
  including one malformed and one oversize payload. No live calls in tests or CI.
- **Packages:** only those MASTER names (`rootshell/cvss-calculator`, `cboxdk/laravel-ssrf`,
  Reverb, Horizon/Redis) or that you approve; each is proposed and approved before install.

## 7. Decisions on the open items (MASTER §10, owner, 2026-12-13)
| Open item | Decision |
|---|---|
| NVD rate limits | Verify with a one-off check command the owner runs, before the NVD connector task |
| CISA and MyCERT RSS URLs | Verify with check commands. If MyCERT has no RSS, scrape its HTML only if its robots.txt and terms allow it |
| EUVD licence | Restrict: ingest with ENISA credit, block export and redistribution until terms are found |
| Wordfence and OpenCVE terms | Defer: neither is in MASTER §3, so neither is built |
| Cyber Security News feed | Test-fetch with a check command in phase B, before its connector |
| Will the app be sold? | No: `APP_COMMERCIAL=false` |

Other stage 0 decisions: the kit's file paths are kept (`docs/compliance/APPLICABILITY.md`,
`docs/risk/RISK-REGISTER.md` + `risk-register.yaml`), so MASTER-PROMPT's `docs/risk/register.md`
means those files; the stage 1 spec goes in `specs/001-core/SPEC.md` (kit path; MASTER-PROMPT S1's `docs/SPEC.md` means that file);
PDPA is treated as applying (DPIA lite at stage 2); R-1, R-2, R-4, R-5 and R-8
are accepted until 2027-03-13.

## 8. Examples of the outcome
- A CVE is added to CISA KEV: within minutes it appears on the dashboard without a reload, re-scored
  to **Act**, with "CISA KEV" shown as the source of the KEV field (TI-10, TI-11, TI-12, TI-30).
- A Viewer never sees, is notified about, or can export a TLP:AMBER item they are not listed on (TI-40).
- An IOC `http://bad.example/x` is shown as `hxxp://bad[.]example/x`, as text, never as a link (TI-23).

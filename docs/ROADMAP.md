# Roadmap

Status as of 2026-12-13. Source: `docs/MASTER.md` §8 (build order), §11 (modules), §12 (module
backlog), §13 (skills). Order is fixed by MASTER; each line moves through the blueprint stages
(0 Brief, 1 Spec, 2 Design, 3 Tasks, 4 Implement, 5 Verify, 6 Review, 7 PR, 8 Release).

Status values: Not started | In progress (stage N) | Done.

## Core (ID prefix TI-)
| # | Item | IDs | Contents (MASTER §8) | Status |
|---|---|---|---|---|
| 0 | Brief and environment | - | BRIEF.md, APPLICABILITY.md, risk register opened, this roadmap | Done (approved 2026-12-13) |
| 1 | Core spec, design, tasks | TI-01 to TI-56 | `specs/001-core/SPEC.md` from MASTER §2 (kit path, owner decision 2026-12-13); DESIGN.md (schema first), THREATS.md, risk register; TASKS.md with one task per connector and recorded fixtures | In progress: stages 0-2 done (spec approved 2026-12-13; design, THREATS.md, DPIA lite, risks R-14 to R-16 and ADRs 0001-0010 approved 2026-12-13); stage 3 done: `specs/001-core/TASKS.md` approved 2026-12-13 (86 tasks, ADR-0011 and ADR-0012); next: E0 (module skeleton), then stage 4 task T01 |
| A | Phase A (MVP) | TI-01 to TI-05, TI-10 to TI-12, TI-30, TI-31, TI-32 (email), TI-40, TI-41, TI-42, TI-43 | 1. Skeleton: sources, fetch runs, raw items, health page. 2. Connectors: KEV -> EPSS -> cvelistV5 -> Vulnrichment -> OSV/GHSA/Packagist -> NVD -> CIRCL -> EUVD -> VulnCheck KEV. 3. Scoring, assets and watch rules, Reverb dashboard, email alerts | Not started |
| B | Phase B | TI-13, TI-20 (advisories, news), TI-24, TI-45 | Exploit/PoC, vendor and government RSS, MY/SG scrapers, Tier 2 news RSS, curated items | Not started |
| C | Phase C | TI-20 (IOCs, ransomware, breaches), TI-21, TI-22, TI-23, TI-32 (Slack/Telegram/webhook), TI-33, TI-44 | IOC feeds plus warninglists, ransomware and breaches, ATT&CK mapping, Slack/Telegram/webhook alerts, STIX export | Not started |

Notes:
- The phase-to-ID mapping above is my reading of MASTER §8; the binding mapping is in
  `specs/001-core/TASKS.md` (approved 2026-12-13): for example triage (TI-33) is in phase B and TLP
  change (TI-40.5) in phase C. TI-22, TI-23, TI-33 and TI-40 apply from the first screen that shows feed data,
  so their tests start in phase A even where the feature that most needs them is in B or C.
- Stages 5-9 (verify, review, PR/CI, release with SBOM, operate) run per phase.

## Deferred (out of the core)
| Item | From | Why | Decided |
|---|---|---|---|
| Bluesky Jetstream (CVE-ID filter) | MASTER §3 Tier 2 | It is a WebSocket stream; the core allows only HTTPS outbound requests (TI-05.1) and no WSS through the gateway | owner, 2026-12-13 (stage 3, Q-S3-1; TASKS.md T67) |

## Modules (after the core; one at a time, each behind its own Pennant flag)
| # | Item | ID prefix | Contents | When (MASTER §8.6) | Status |
|---|---|---|---|---|---|
| E0 | Module skeleton | TI-50 to TI-56 | `app/Modules/<Name>/` structure: service provider, migrations, routes, Livewire, Filament resources, policies, ABAC rules, config, tests, `MODULE.md`; extension contracts and domain events; Pennant flag per module | Right after stage 3 of the core | Designed 2026-12-13 (DESIGN 001 §13, ADR-0013, `docs/modules/_template/MODULE.md`); built in T01, T02, T02a, T03, T03a |
| E7 | Project skills | SK- (SK-01 to SK-06) | `ti-connector`, `ti-module`, `ti-security`, `ti-tvm-importer`, `ti-ai-guardrails`, built with skill-creator, prompt-only; vetting record in `docs/skills/REGISTER.md` | After the core, before the first module | Not started |
| M1 | Threat and Vulnerability Management (E2) | TV- (TV-01 to TV-10) | Asset inventory, findings import, contextual score (SSVC), SLAs, workflow, ticketing, threat-informed re-scoring, VEX/SBOM, metrics, audit and evidence | Next after phase C | Not started |
| M2 | AI threat intelligence (E4) | AI- (AI-01 to AI-10) | Summaries, extraction, clustering, "does this affect me?", RAG chat, trends, prioritisation assist, report drafting, detection content assist, translation; TLP-routed models, prompt-injection defences, evaluation | After TVM | Not started |
| M3 | OSINT (E5) | OS- (OS-01 to OS-10) | Watchlists, surface-web monitoring, domain and certificate intel, social signals, leak exposure, dark-web signals via licensed providers only, enrichment pivots, entity graph, case notebook, collection management | After AI | Not started |
| BL | Backlog (E3, reviewed monthly, ordered by value) | PIR-, ACT-, SEC-, MAP-, CAL-, SUP-, API-, MOB-, GAME-, ASM-, IR-, TX-, HUNT-, CMP-, BRAND-, REP- | Features and modules listed in MASTER §12 "Other features worth adding" | After OSINT | Not started |

Each module gets its own `docs/modules/<name>/SPEC.md`, IDs, tests, VERIFY lines and CHANGELOG entry
(TI-55), and each release updates the risk register, THREATS.md and the SBOM (MASTER §11).

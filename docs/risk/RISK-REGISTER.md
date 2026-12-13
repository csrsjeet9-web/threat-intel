# Risk register

Owner: repo owner   Machine-readable copy: `docs/risk/risk-register.yaml` (CI `risk-gate` reads it)

One register for the whole life cycle: security, privacy, project, quality, supplier and AI risks.
The process follows ISO 31000:2018 clause 6 (and ISO/IEC 27005:2022, ISO/IEC/IEEE 16085:2021),
in our own words below. The YAML file is the source of truth for open entries; this page holds
the plan and a readable summary. `/risk-review` keeps the two in step.

## 1. Risk management plan (scope, context, criteria) - set at stage 0 (2026-12-13)
- **Scope:** Threat Intelligence Live Updates (docs/BRIEF.md), its data (feed records, user
  accounts, assets and watch rules, audit logs), its suppliers (the feed sources in MASTER §3, GitHub,
  Supabase), and the delivery project.
- **Context:** personal / learning project, one owner, not sold (`APP_COMMERCIAL=false`), no budget,
  no deadline. Malaysia-based owner; PDPA scope to confirm (docs/compliance/APPLICABILITY.md §5).
  The app handles hostile input by design (threat feeds), so security risks dominate.
- **Scales:** likelihood 1 (rare) to 5 (almost certain); impact 1 (negligible) to 5 (severe:
  breach of personal data, money loss, regulatory notice, weeks of outage). Score = L x I (1-25).
  The 5x5 matrix matches NACSA's risk toolkit.
- **Appetite:** scores of **12 or more** must be treated, or explicitly accepted by the risk acceptor
  before merge to main. Scores 15+ cannot be accepted for more than 90 days.
- **Risk acceptor:** repo owner.
- **Review cadence:** every PR that touches the register; a full review monthly and at each release.

## 2. How the register is used at each stage
| Stage | Activity (31000 step) | What to do here |
|---|---|---|
| 0 Brief | Context and criteria; first identification | Fill section 1; seed business, privacy (PDPA) and project risks |
| 1 Spec | Identification | Risky out-of-scope items and open questions get entries |
| 2 Design | Analysis and evaluation | THREATS.md items not fully mitigated by an AC become entries |
| 3 Tasks | Treatment planning | Treatment tasks name the risk ID |
| 4-5 Implement, verify | Treatment | Tests prove the treatment; update `residual` |
| 6 Reviews | Identification, evaluation | Unfixed findings: entry with owner and due date |
| 7 PR, release | Gate (risk acceptance) | CI `risk-gate`: nothing above appetite without `accepted_by`; no overdue `review_by` |
| Operate | Monitoring and review | CVEs, incidents and supplier changes become entries |
| 8 Learn | Improvement; recording and reporting | Close or re-score; recurring causes become rules or hooks |
| Always | Communication and consultation | Register changes are visible in PRs; the acceptor is consulted for every acceptance |

## 3. Register (summary; keep in step with the YAML)
R-1 to R-3 are the kit's seed entries. R-4 to R-13 are the first ten app risks (MASTER §7, §10).
R-14 to R-16 were added at stage 2 from the spec's candidate risks (specs/001-core/THREATS.md).

| ID | Title | Type | Source | Links | L | I | Score | Treatment | Owner | Due | Status | Review by | Residual |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| R-1 | Laravel tables reachable via Supabase Data API | security | design | T-2 | 3 | 5 | 15 | reduce | repo owner | 2027-03-13 | treating | 2027-01-13 | 3 |
| R-2 | Free Supabase plan has no automatic backups | continuity | brief | CONTINUITY.md | 3 | 4 | 12 | reduce | repo owner | 2027-03-13 | treating | 2027-01-13 | 4 |
| R-3 | AI-generated code invents APIs, endpoints, fields or packages | ai | brief | AI-USE-POLICY.md, MASTER §10 | 3 | 3 | 9 | reduce | repo owner | | treated | 2027-01-13 | 3 |
| R-4 | Feed poisoning or hijacked source | security | brief | TI-04, TI-05, TI-21 | 3 | 4 | 12 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 6 |
| R-5 | Stored XSS from feed text | security | brief | TI-23, ADR-0012, 001-T2 | 3 | 4 | 12 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 4 |
| R-6 | SSRF through source URLs, webhooks or redirects | security | brief | TI-05 | 2 | 4 | 8 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 2 |
| R-7 | Malicious PoC downloaded or executed | security | brief | TI-13, TI-22 | 2 | 5 | 10 | avoid | repo owner | 2027-03-13 | open | 2027-01-13 | 2 |
| R-8 | TLP leak via notifications, exports, enrichment or broadcasts | security | brief | TI-30, TI-32, TI-40, TI-44 | 3 | 4 | 12 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 4 |
| R-9 | Feed API key theft or leak | security | brief | TI-43 | 2 | 3 | 6 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 2 |
| R-10 | Reverb private-channel authorisation bypass | security | brief | TI-30, TI-53 | 2 | 4 | 8 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 2 |
| R-11 | Source licence breach | supplier | brief | TI-24, TI-41, TI-42, TI-45 | 3 | 3 | 9 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 3 |
| R-12 | [K]/[?] source details turn out wrong | project | brief | MASTER §10 | 4 | 2 | 8 | reduce | repo owner | 2027-01-31 | open | 2027-01-13 | 2 |
| R-13 | Upstream source changes or stops; silent degradation | continuity | brief | TI-04, TI-10, TI-43 | 3 | 3 | 9 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 3 |
| R-14 | Licence breach via stored news summaries or excerpts | supplier | threat-model | R-11, TI-24, TI-45 | 2 | 3 | 6 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 2 |
| R-15 | SSRF via user-entered webhook or Slack URLs | security | threat-model | R-6, TI-05, TI-32.4 | 2 | 4 | 8 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 2 |
| R-16 | TLP leak via unclear community/RED rule | security | threat-model | R-8, TI-40.2, TI-40.6 | 2 | 4 | 8 | reduce | repo owner | 2027-03-13 | open | 2027-01-13 | 2 |

## 4. Accepted risks
Accepted at stage 0 approval, as an interim decision while the treatments are built (they stay
`open`/`treating` in the YAML; the acceptance lets work merge until the expiry date).

| ID | Accepted by | Date | Expires | Reason |
|---|---|---|---|---|
| R-1 | repo owner | 2026-12-13 | 2027-03-13 | Not live (SQLite); Data API already off on threat-intel-dev; SB2 completes the treatment |
| R-2 | repo owner | 2026-12-13 | 2027-03-13 | No data worth backing up until Supabase is in use; weekly dump set up with the SB prompts |
| R-4 | repo owner | 2026-12-13 | 2027-03-13 | Treatment (TI-04, TI-05, TI-21) is built in phases A and C |
| R-5 | repo owner | 2026-12-13 | 2027-03-13 | Treatment (TI-23) is built with the first screen that shows feed data |
| R-8 | repo owner | 2026-12-13 | 2027-03-13 | Treatment (TI-40 matrix) is built in phase A, before any notification or export |

## 5. Closed risks
| ID | Closed on | How |
|---|---|---|
| | | |

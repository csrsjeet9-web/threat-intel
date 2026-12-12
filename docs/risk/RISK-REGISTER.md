# Risk register

Owner: <name>   Machine-readable copy: `docs/risk/risk-register.yaml` (CI `risk-gate` reads it)

One register for the whole life cycle: security, privacy, project, quality, supplier and AI risks.
The process follows ISO 31000:2018 clause 6 (and ISO/IEC 27005:2022, ISO/IEC/IEEE 16085:2021),
in our own words below. The YAML file is the source of truth for open entries; this page holds
the plan and a readable summary. `/risk-review` keeps the two in step.

## 1. Risk management plan (scope, context, criteria) - set at stage 0
- **Scope:** <app>, its data, its suppliers, and the delivery project.
- **Context:** <client, regulation (PDPA, CRA?), team size, budget, deadline>.
- **Scales:** likelihood 1 (rare) to 5 (almost certain); impact 1 (negligible) to 5 (severe:
  breach of personal data, money loss, regulatory notice, weeks of outage). Score = L x I (1-25).
  The 5x5 matrix matches NACSA's risk toolkit, which Malaysian NCII clients may expect.
- **Appetite:** scores of **12 or more** must be treated, or explicitly accepted by the risk acceptor
  before merge to main. Scores 15+ cannot be accepted for more than 90 days.
- **Risk acceptor:** <name / role> (the person who signs off residual risk before go-live).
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
| ID | Title | Type | Source | Links | L | I | Score | Treatment | Owner | Due | Status | Review by | Residual |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| R-1 | Laravel tables reachable via Supabase Data API | security | design | T-2 | 3 | 5 | 15 | reduce | <name> | <date> | open | <date> | 3 |
| R-2 | Free Supabase plan has no automatic backups | continuity | brief | CONTINUITY.md | 3 | 4 | 12 | reduce | <name> | <date> | open | <date> | 4 |
| R-3 | AI-generated code invents APIs or packages | ai | brief | AI-USE-POLICY.md | 3 | 3 | 9 | reduce | <name> | | treated | <date> | 3 |

## 4. Accepted risks
| ID | Accepted by | Date | Expires | Reason |
|---|---|---|---|---|
| | | | | |

## 5. Closed risks
| ID | Closed on | How |
|---|---|---|
| | | |

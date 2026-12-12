# SPEC NNN: <Feature name>

Status: Draft            <!-- Draft -> Approved (by the user) -> Done -->
Owner: <name>   Created: <YYYY-MM-DD>   Related: <issue / ADR links>

## Brief
<The original request in the user's words, or a link to docs/brief.md. Keep it; later steps are checked against it.>

## Problem
<Who has what problem today, in two or three sentences. No solution here.>

## Users and roles
| Role | Description |
|---|---|
| Guest | Not signed in |
| User | Signed-in account holder |

## User stories
- **US-1** As a <role>, I want <capability>, so that <benefit>.

## Acceptance criteria (EARS)
Each criterion is testable, has an ID, is referenced by name in at least one test, and names its
**Source** (a user story, a brief line, a threat from THREATS.md, an ASVS ID, or a regulation), so
every requirement can be traced back to why it exists.
Patterns: `WHEN <trigger> THE SYSTEM SHALL <response>` (event), `WHILE <state> THE SYSTEM SHALL ...` (state),
`IF <unwanted condition> THEN THE SYSTEM SHALL ...` (error/negative), `THE SYSTEM SHALL ...` (always).

- **AC-1** WHEN <trigger> THE SYSTEM SHALL <observable response>. Source: US-1
- **AC-2** IF <unwanted condition> THEN THE SYSTEM SHALL <response, e.g. respond 403 and change nothing>. Source: US-1, ASVS V8.<n>.<n>
- **AC-3** ... Source: <brief line / NNN-T1 / PDPA portability>

## Permissions (who may do what)
| Action | Guest | User (own records) | User (others' records) | Admin |
|---|---|---|---|---|
| <view list> | redirect to login | yes | no (not listed) | <yes/no> |
| <update> | redirect to login | yes | 403 | <yes/no> |

## Data
<Entities and fields touched, sensitive data (personal data, secrets), retention.>
Classification: <public | internal | confidential | personal data | sensitive personal data (PDPA: health, biometric, financial...)>.
Personal data? <no | yes: update docs/privacy/DPIA.md; add export (portability) and delete/anonymise ACs>.

## Security and privacy requirements (OWASP ASVS 5.0.0)
Target level: <L1 | L2 (default for personal data or money) | L3>. Checklist: docs/security/ASVS-L2.md.
List only the requirements this feature touches; the security reviewer verifies exactly these IDs.
| ASVS ID | Requirement (our words) | How this feature meets it | Proved by |
|---|---|---|---|
| V8.<n>.<n> | Access to each record is checked against its owner on the server | XPolicy | AC-2 test |
| V2.<n>.<n> | Input validated against an allowlist of fields and rules | Form Request | AC-3 test |
Threat model: <./THREATS.md (required for full-flow features) | not needed: reason>.
Risk register entries: <R-n, or none>.

## Quality requirements (ISO/IEC 25010:2023)
One line per characteristic: relevant? If yes, a measurable target and how it is checked.
| Characteristic | Relevant | Target | Checked by |
|---|---|---|---|
| Functional suitability | yes | All ACs pass | Pest |
| Performance efficiency | <yes/no> | <e.g. p95 < 500 ms with 10k rows; no N+1> | <test / manual> |
| Compatibility | <yes/no> | <browsers, API clients> | |
| Interaction capability | <yes/no> | WCAG 2.2 AA; usable at 375 px | Pest browser a11y, Playwright axe |
| Reliability | <yes/no> | <failure paths handled: queue retry, provider timeout (Top 10 A10)> | |
| Security | yes | ASVS items above | security-reviewer |
| Maintainability | yes | PHPStan level 8, no new baseline entries, arch tests | Stop gate, CI |
| Flexibility | <yes/no> | <config via env, no hard-coded hosts> | |
| Safety | <usually no> | | |

## Validation and limits
| Field | Rules |
|---|---|
| <title> | required, string, max 120 |

## UI states (if there is UI)
Empty, loading, success, validation error, forbidden, not found.

## Out of scope
- <Things that will NOT be built in this spec, so nobody builds them.>

## Manual checks (only what cannot be automated)
- <e.g. "Looks right on a 375px phone screen">

## Open questions
- <Resolve before Status: Approved.>

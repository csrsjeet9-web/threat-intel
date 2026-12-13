# ADR 0002: Base priority rule and EPSS threshold (Q-13, Q-15)

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
TI-11.1 computes Act / Attend / Track from KEV status, EPSS, CVSS 4 (falling back to 3.1) and exploit or
PoC availability, with asset match per user on top, using a rule set in config (TI-56). TI-12 re-scores
when EPSS crosses a configured threshold from below. The cut-offs and threshold were left to design
(SPEC Q-13, Q-15).

## Decision
Defaults in `config/scoring.php`, evaluated top to bottom:
- **Act**: in any KEV list; or EPSS >= 0.50; or CVSS >= 9.0 and (exploit/PoC available or EPSS >= 0.10).
- **Attend**: CVSS >= 7.0; or EPSS >= 0.10; or exploit/PoC available.
- **Track**: everything else.
- CVSS 4 base score when a v4 vector exists (`rootshell/cvss-calculator`), else CVSS 3.1.
- An unverified PoC counts as "exploit/PoC available"; the explanation says so.
- Asset match raises the priority one level for that user only; `base_priority` is per item.
- EPSS threshold for TI-12: **0.10**, crossing from below; any new KEV listing also re-scores.
- `score_explain` stores the inputs, the rule key and the config version (TI-11.2).

## Consequences
Known-exploited vulnerabilities always land in Act. The threshold matches the Attend cut-off, so a
TI-12 re-score always has a visible effect. Changing the numbers is a config change, not a deploy of
code (TI-56), but it changes priorities for every item on the next re-score.

## Alternatives considered
- Full SSVC decision tree: needs inputs (mission impact, automatable) the core does not have; the TVM
  module (TV-03) covers it later.
- A weighted numeric score: harder to explain on the item than a first-match rule.

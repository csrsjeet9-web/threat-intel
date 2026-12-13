# ADR 0010: Field lengths, per-user limits and retention (Q-24)

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
SPEC "Validation and limits" left field lengths and per-user limits to design (Q-24, ASVS V2.1.1,
V2.1.3); SPEC "Data" left retention to design.

## Decision
Field limits as in DESIGN §4.4, held in `config/limits.php`: triage reason 3-1000; curated URL
http/https up to 2048, title 3-255, summary 20-2000; assets per type (CPE 2.3 up to 512, npm up to 214,
domain up to 253, valid CIDR); watch rule term up to 255; webhook URL up to 2048; per user 500 assets,
100 watch rules, 10 alert targets; source interval min_interval to 7 days; default response cap 25 MB.
Retention as in DESIGN §1.8: raw_items 90 days, indicator_sightings 365 days, fetch_runs 180 days,
alerts 365 days after delivery, items and metrics indefinite; audit and decision logs
indefinite (kit default), reviewed at the first release.

## Consequences
Validation rules and the DPIA retention table read from one source. Raising a limit is a config change.
Pruning runs daily (`model:prune`) and partitions are dropped monthly on Postgres.

## Alternatives considered
- No per-user limits: lets one account fill the database and slow matching for everyone.

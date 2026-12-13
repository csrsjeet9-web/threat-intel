# ADR 0004: Partition raw_items and indicator_sightings, not indicators

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
MASTER §4 says "monthly partitions with pg_partman for indicators and raw items". On Postgres every
unique key of a partitioned table must include the partition column. `indicators` needs one global
unique key (type, value_hash) so the newer-wins upsert (ADR-0001) can use `ON CONFLICT`.

## Decision
Owner decision, 2026-12-13: partition `raw_items` (by `fetched_at`) and `indicator_sightings` (by
`seen_at`) monthly. `indicators` stays a normal table with its global unique key. The growth MASTER
worried about is in sightings (one row per source per sighting), which are append-only.

## Consequences
This departs from MASTER §4's wording, deliberately. Retention for raw items (90 days) and sightings
(365 days) is done by dropping partitions. Partitioned tables carry no foreign keys into them on
Postgres. `indicators` may need partitioning later if it passes tens of millions of rows; that would be
a new ADR.

## Alternatives considered
- Partition `indicators` as written: identity would need lookup-then-insert under an advisory lock,
  slower and more code.

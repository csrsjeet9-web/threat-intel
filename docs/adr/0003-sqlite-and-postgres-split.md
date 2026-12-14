# ADR 0003: SQLite for local and tests, Postgres features behind driver checks

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
Local development and tests use SQLite (CLAUDE.md, BRIEF §6). MASTER §4 wants Postgres features
(JSONB, `inet`/`cidr`, `pg_trgm`, full-text search, monthly partitions with `pg_partman`) on Supabase.
BRIEF §6 says these need a design decision for SQLite tests.

## Decision
- Use Laravel column types that map on both drivers: `jsonb()` (TEXT on SQLite), `ipAddress()`
  (`inet` on Postgres, varchar on SQLite).
- Postgres-only DDL (partitions, `cidr`, `pg_trgm` GIN and full-text indexes) runs in the same
  migrations inside `if (DB::getDriverName() === 'pgsql')` branches; SQLite gets plain tables.
- Postgres-only behaviour is tested in `tests/Pgsql` (the kit's pattern), run on demand against a
  local Postgres, not in the default suite.
- `pg_partman` and `pg_trgm` availability on Supabase is checked at the SB prompts; if `pg_partman` is
  missing, a `partitions:ensure` command creates next month's partitions with plain DDL.

## Consequences
The default suite stays fast and needs no database server. Query code must not rely on Postgres-only
operators unless a SQLite path exists or the feature is Postgres-only and tested in `tests/Pgsql`.
Search uses `LIKE` on SQLite and trigram/full-text on Postgres behind one scope.

## Alternatives considered
- Postgres for all tests: slower, needs a server in CI and on Windows; rejected for now.
- Drop the Postgres features: loses the p95 target at 1 million items (MASTER §2 Quality).

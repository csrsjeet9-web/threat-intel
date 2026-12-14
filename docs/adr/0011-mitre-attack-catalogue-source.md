# ADR 0011: MITRE ATT&CK as the catalogue source for technique names

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 3 answer Q-S3-4, specs/001-core/TASKS.md)

## Context
DESIGN §1.4 has `attack_techniques` (technique_id, name, tactic) and `item_attack_technique`, and
MASTER §4 lists ATT&CK in the enrich step. MASTER §3 names no source for the ATT&CK catalogue itself,
so without one the tables could hold only the technique ids that ingested records carry, with no names
or tactics.

## Decision
Add MITRE ATT&CK, from MITRE's official STIX data on GitHub (`mitre-attack/attack-stix-data`), as a
catalogue source in Phase C. It is a normal source: a `config/sources.php` entry, a connector behind
`OutboundHttp` (GitHub host on its allowlist), a cursor, fixtures, and a `source_licences` record with
its licence/terms and attribution text, shown like any other attribution (TI-41.1, TI-41.2). It fills
`attack_techniques` only; item links come from technique ids carried by ingested records.

The current terms of use are checked with a check command when the task starts (R-12) [K: MITRE
publishes ATT&CK under its own terms of use, which ask for a copyright notice]. If the terms do not allow
this use, the task falls back to technique ids only (no names, no catalogue source) and this ADR is
superseded.

## Consequences
Technique names and tactics can be shown on items. One more source to keep healthy and licensed.
TASKS.md T80 is unblocked and gains a check command and a licence record.

## Alternatives considered
- Technique ids only, no catalogue - kept as the fallback; ids without names are of little use to readers.
- Bundling a copy of the catalogue in the repo - goes stale and still needs the licence; a source with a cursor is the existing pattern.

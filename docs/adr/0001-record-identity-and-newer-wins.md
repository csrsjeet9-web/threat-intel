# ADR 0001: Record identity and the newer-wins rule (Q-11)

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
TI-02.2 needs idempotent ingestion and TI-03.1 says a stored record changes only when the incoming
`modified_at` is newer. The spec left the identity of each record type and the missing/equal
`modified_at` case to design (SPEC Q-11). Many fields of one vulnerability come from different sources
(TI-10.1), and some sources (RSS, the CISA KEV catalogue rows) have no per-record modification time.

## Decision
- Identity per type (DESIGN §4.1): vulnerability by any alias (canonical id = CVE when known);
  `kev_entries` by (source_id, cve_id); advisories, exploits, threat reports, ransomware victims and
  breaches by (source_id, external_id), with SHA-256 of the URL when a source has no id; indicators by
  (type, value_hash); techniques by technique_id; curated items are never upserted.
- Newer-wins is applied per field, with `field_provenance[field].modified_at`:
  newer updates; equal, older or incoming-missing leave the field; stored-missing with incoming-set
  updates; both missing updates only when `content_hash` differs.
- Same timestamp from two sources: the order in `config/sources.php` `precedence` decides.
- Alias collisions merge into the vulnerability whose canonical id is a CVE, in one audited transaction.
- A no-change upsert fires no event.

## Consequences
Re-running any raw input gives identical rows (TI-02.2). Field provenance is always available for
TI-10.2. The merge routine must move every child row (aliases, metrics, KEV rows, exploits, alerts,
triage) and is tested on its own. Sources without timestamps update only when their content changes.

## Alternatives considered
- Whole-record newer-wins: one late source would overwrite fresher fields from others.
- Treat missing `modified_at` as "now": every fetch would rewrite unchanged records and fire events.

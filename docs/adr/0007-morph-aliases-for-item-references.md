# ADR 0007: Morph aliases for references to items

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
Alerts, triage states and events, ACL entries and ATT&CK technique links all point at "an item",
which can be any of nine item tables (DESIGN §1). The kit's ACL already stores `resource_type` as a
morph alias.

## Decision
Use an enforced morph map (`Relation::enforceMorphMap`) with the aliases `vulnerability`, `kev_entry`,
`advisory`, `exploit`, `indicator`, `threat_report`, `ransomware_victim`, `breach`, `curated_item`.
Item references are `item_type` (alias) + `item_id`.

## Consequences
Class names never reach the database, so renaming a class is not a data migration. Morph references
have no database foreign key; deletes of items (rare: items are kept indefinitely) must clean up
alerts, triage and ACL rows in the same transaction.

## Alternatives considered
- A shared `items` super-table with real FKs: one more join on every list and a second identity to keep
  in step.

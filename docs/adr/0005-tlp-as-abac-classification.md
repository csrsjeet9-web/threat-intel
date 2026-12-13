# ADR 0005: TLP enforced through the kit's ABAC module

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
TI-40.2 requires the TLP matrix (MASTER §6) to be enforced through ABAC for viewing, notifying,
exporting and external enrichment, with a 404 on denied views and lists that show only permitted
items (TI-40.3). The kit's ABAC module (docs/kit/ACCESS-CONTROL.md) already has a `classification`
resource attribute, deny-overrides, ACL entries and `whereAccessible()`.

## Decision
- Item models implement `ProtectedResource`; `tlp` maps to the `classification` attribute (no new
  attribute). `sensitive_classifications` = amber, amber_strict, red.
- Feed roles are ABAC roles `viewer`, `analyst`, `intel-lead`. Admin roles get no item policy (Q-6).
- Actions: `view` (ACL bit), and policy-only `notify`, `export`, `enrich`, `triage`, `retag`,
  `approve-export`.
- Config policies (DESIGN §5): allow CLEAR/GREEN view/notify/enrich to feed roles; separate denies for
  AMBER without analyst/intel-lead, RED without intel-lead, RED notify/export/enrich, AMBER enrich,
  AMBER+STRICT export; allow export of CLEAR/GREEN to intel-lead.
- AMBER and RED access lists are ACL `view` grants; RED grants to non-intel-leads are refused.
- AMBER export needs an audited `export_approvals` row (TI-44.2).

## Consequences
One decision path for every use of an item, including lists (SQL) and jobs. Every new item type must
register its morph alias and map `tlp`. Denials on AMBER/RED are always logged.

## Alternatives considered
- Hand-written Laravel policies per model: a second pattern beside the kit, and no SQL list filter.

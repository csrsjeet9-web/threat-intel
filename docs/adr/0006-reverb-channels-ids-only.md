# ADR 0006: Reverb channel layout and ids-only payloads

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
TI-30.1 broadcasts new and changed items over Reverb to the channels of users ABAC allows; TI-30.2
forbids authorising or sending to anyone who may not view the item. Feed text is hostile (TI-23.2).

## Decision
- Private `feed.clear-green`: CLEAR/GREEN item ids; callback requires a feed role (default deny).
- Private `users.{userId}.items`: AMBER, AMBER+STRICT and RED item ids, sent only to users for whom the
  PDP allows `view` at broadcast time; callback requires `{userId}` = the authenticated id.
- Private `users.{userId}.alerts`: the user's own alert ids.
- Payloads carry only `{type, id, priority, changed_at}`; the browser reloads the item through an
  authorised Livewire call. No feed text is ever broadcast.
- With tenancy on, names are prefixed `tenants.{tenantId}.` and the tenant guard applies.
- Reverb `allowed_origins` set to the app URL; WSS in production.

## Consequences
A channel bug can leak at most an id, never content. Each AMBER/RED item costs one PDP check per
eligible user at broadcast time, acceptable for a single-tenant app. The dashboard makes one extra
request per update, within the 5-second target.

## Alternatives considered
- One channel per TLP level with full payloads: a single authorisation bug leaks AMBER/RED text.
- Per-user channels for everything: needless fan-out for CLEAR/GREEN.

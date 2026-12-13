# ADR 0008: Source management in Filament, with a narrow intel-lead grant

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 2, specs/001-core/DESIGN.md)

## Context
TI-43.1 lets Intel leads and admins enable or disable sources and set intervals; TI-43.2 lets only
admins set API keys (SPEC Q-8). Intel leads are a feed role, not one of the kit's four admin roles.

## Decision
Owner decision, 2026-12-13: one Filament `SourceResource`. New permissions `sources.view`,
`sources.manage`, `webhook-hosts.manage`. The feed role `intel-lead` gets only `admin.access`,
`sources.view` and `sources.manage` in `config/admin-panel.php`. API keys stay in Settings >
Integrations (`settings.integrations.manage`, write-only secrets), which intel-lead does not have.

## Consequences
One UI for one action. An intel lead can open the admin panel but sees only Sources: every other
screen is denied by AdminGate (403). This is proven by an explicit negative test
(`tests/Feature/Admin/IntelLeadPanelAccessTest.php`): 403 on Users, Roles & groups, impersonation,
Settings including Integrations, Webhook hosts and Feature flags; 200 on Sources; no API key field or
value visible; saving integration settings is denied and the stored key is unchanged.

## Alternatives considered
- A separate Livewire Sources page in the app for Intel leads: two UIs for the same action.

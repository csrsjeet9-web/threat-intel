# THREATS NNN: <Feature name>

Spec: ./SPEC.md   Design: ./DESIGN.md   Status: Draft   <!-- Draft -> Reviewed -->
System model: docs/security/THREAT-MODEL.md

Required for a full-flow feature (new table, new role or permission, personal data, money,
uploads, webhooks, external calls). Written in plan mode right after the schema is approved
(`/threat-model`). Keep it to one screen.

## 1. What are we working on?
<Two or three sentences: what this feature adds to the system model.>

```mermaid
flowchart LR
  u([User]) -- HTTPS --> c[XController]
  c --> p{XPolicy}
  c --> m[(laravel.x)]
```
New or changed trust boundaries: <none | e.g. webhook from provider Y>.

## 2. What can go wrong?
| ID | Element / flow | STRIDE | Threat (attacker does...) | L | I | Score |
|---|---|---|---|---|---|---|
| NNN-T1 | GET /x/{id} | E / I | Changes {id} to another user's record | 4 | 4 | 16 |
| NNN-T2 | POST /x | T | Sends fields not in the form (mass assignment) | 3 | 3 | 9 |

Privacy (LINDDUN) if the feature stores personal data: <categories that apply, one line each>.

Abuse cases (become IF ... THEN acceptance criteria):
- IF a user requests a record they do not own THEN THE SYSTEM SHALL respond 404 and reveal nothing.

## 3. What are we going to do about it?
| Threat | Mitigation | Proof (AC / test / ASVS ID) | Residual | Risk ID (if not fully mitigated) |
|---|---|---|---|---|
| NNN-T1 | XPolicy::view, scoped query | AC-6, `it('forbids other users (AC-6)')`, ASVS V8 | low | |
| NNN-T2 | `#[Fillable]` allowlist, Form Request | AC-3, ASVS V2 | low | |

## 4. Did we do a good enough job?
Filled in at stage 6 by the security review: every mitigation has a passing test or a register entry.
| Reviewer | Date | All mitigations proven? | Notes |
|---|---|---|---|
| | | | |

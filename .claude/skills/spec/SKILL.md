---
name: spec
description: Interview the user about a feature, then write specs/NNN-slug/SPEC.md with numbered EARS acceptance criteria, a permissions section and out-of-scope items. Use at the start of any feature that takes more than an hour or touches data or permissions.
argument-hint: "<feature in a few words>"
disable-model-invocation: true
---

# /spec: capture the outcome before any code

Feature: $ARGUMENTS

You are writing the contract that every later step is checked against. Do not
write or change application code in this skill.

## 1. Look before you ask
- Read CLAUDE.md, `specs/` (existing specs and their numbering), any ADRs in `docs/adr/`, and the brief
  (`docs/brief.md` or whatever the user pasted). Quote the brief in the spec's Brief section.
- Look at the code areas this feature touches (models, routes, policies). If Laravel Boost
  is connected, use its Application Info and Database Schema tools rather than guessing.
- Note what already exists that the feature must reuse or must not break.

## 2. Interview
Ask questions until you could write acceptance criteria a stranger could test.
- Ask at most 4 questions per message. Offer concrete options (a, b, c) with your
  recommended choice first, so the user can answer "1a 2c 3a".
- Cover: who the users/roles are; the happy path; what each role may and may not do;
  validation rules and limits; empty, error and edge states; what is explicitly out
  of scope; data retention or privacy concerns; how we will know it works.
- Challenge assumptions. If the request conflicts with existing code or an ADR, say so.
- Stop when the answers stop changing the spec. Do not invent requirements the user did not agree to.

## 3. Write the spec
- Write the user stories first and show them; agree on them before writing acceptance criteria.
- Pick the next number: `specs/NNN-short-slug/` (NNN = highest existing + 1, zero-padded).
- Copy `specs/_template/SPEC.md` there and fill it in.
- Every acceptance criterion gets an ID (AC-1, AC-2 ...) and uses EARS form, e.g.
  `WHEN a signed-in user submits a valid note THE SYSTEM SHALL save it and return 201.`
  `IF a user requests a note they do not own THEN THE SYSTEM SHALL respond 403.`
- Each criterion must be checkable by an automated test. If it is not, rewrite it or move it to "Manual checks".
- Include at least one negative/authorization criterion for anything that reads or writes user data.
- Give every AC a `Source:` (user story ID, brief line, threat ID, ASVS ID or regulation).
- Fill "Security and privacy requirements": the ASVS level from docs/compliance/APPLICABILITY.md and only
  the ASVS 5.0 IDs this feature touches, copied from docs/security/ASVS-L2.md (never invent IDs).
- Fill "Quality requirements (ISO/IEC 25010)": one line per characteristic, a measurable target where relevant.
- Personal data: classify it, add export (portability) and delete/anonymise ACs, and note that
  docs/privacy/DPIA.md needs updating.
- Say whether the feature is full-flow (new table, role, personal data, money, uploads, webhooks, external
  calls): then THREATS.md is required at design (`/threat-model`).
- Risky out-of-scope items and open questions: list them for `/risk-review`.
- Write `.kit-state/active-spec` containing the folder path (e.g. `specs/003-notes`).

## 4. Gate
Show the user the AC list and the out-of-scope list, and ask for approval or changes.
Do not continue to design until the user approves. On approval set `Status: Approved` in the spec.
Next step for the user: `/design specs/NNN-slug`.

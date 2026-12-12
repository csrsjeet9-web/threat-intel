---
name: design
description: Turn an approved SPEC.md into DESIGN.md (files, models, migrations, policies, routes, risks, test plan) by exploring the codebase first. Best run in plan mode.
argument-hint: "<spec folder, e.g. specs/003-notes>"
disable-model-invocation: true
---

# /design: decide how, before writing code

Spec folder: $ARGUMENTS (if empty, read `.kit-state/active-spec`).

Best used in plan mode (Shift+Tab until "plan mode on", or start the prompt with /plan),
so nothing is edited until the user approves the plan.

## 1. Preconditions
- SPEC.md exists and says `Status: Approved`. If not, stop and tell the user to finish `/spec`.

## 2. Explore (read only)
- Find existing implementations of similar things and follow their patterns. Name the
  files you will imitate. Do not create a second way of doing something that already exists.
- Check the installed versions (composer.lock, or Boost Application Info) and use APIs for
  those versions. Use Boost Search Docs for anything you are not sure about.
- Check the schema (Boost Database Schema, or the migrations).

## 3. Schema first
Fill in the DB schema table of `specs/_template/DESIGN.md` first (tables, columns, types, nullability,
indexes, foreign keys and their delete behaviour) and show it to the user on its own. Everything
downstream depends on it, so get it approved before designing the rest.

## 3b. Threat model (full-flow features)
Right after the schema is approved, run the `/threat-model` steps for this spec folder (or tell the user
to run `/threat-model specs/NNN-slug`). Threats not fully mitigated go to the risk register.
The rest of the design must show where each mitigation lives (policy, `#[Locked]`, Form Request, test).

## 4. Write DESIGN.md
Copy `specs/_template/DESIGN.md` into the spec folder and fill in the rest:
- Approach in a few sentences, and the alternatives you rejected (one line each).
- Files to add/change, grouped by layer: migration, model (+ `#[Fillable]`/casts), factory,
  policy, form request, action/service, controller, routes, views/resources, jobs/events.
- Authorization: which policy method guards each AC that involves access.
- Data: new tables/columns, indexes, foreign keys, and the migration `down()`.
- Test plan: a table mapping every AC to the Pest test(s) that will prove it
  (file + test name). Every AC must appear, and every THREATS.md mitigation and SPEC ASVS ID maps to a test.
- UI: for pages, link `specs/NNN-slug/UI.md` (prompt UI-P3) and list the browser tests (`tests/Browser`).
- Risks and open questions. Anything non-obvious that future readers need: write an ADR
  from `docs/adr/0000-template.md` and link it.
- Keep it short. A reviewer should read it in five minutes.

## 5. Gate
Present the design and the AC-to-test table. Ask the user to approve or edit
(in plan mode they can press Ctrl+G to edit the plan). Do not write code.
Next step for the user: `/tasks`.

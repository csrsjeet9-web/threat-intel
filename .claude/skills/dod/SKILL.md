---
name: dod
description: Run the Definition of Done for the active spec and print an evidence table - quality gate, AC-to-test mapping, audit, reviews, docs. Use before opening a pull request.
argument-hint: "[spec folder]"
---

# /dod: is it actually done?

Spec folder: $ARGUMENTS (default: `.kit-state/active-spec`). Checklist: `docs/definition-of-done.md`.

Go through every item in docs/definition-of-done.md and mark it PASS, FAIL or N/A with
evidence. Run the commands; do not rely on earlier output from this session.

Minimum checks:
1. `vendor/bin/pint --test`
2. `vendor/bin/phpstan analyse --no-progress` (and: no new baseline entries; `git diff --stat phpstan-baseline.neon` if it exists)
3. `vendor/bin/pest` (with `--coverage --min=80` when a coverage driver exists)
4. `composer audit` and `composer validate`
5. AC coverage: for each AC-n in SPEC.md, grep the tests for `AC-n` and list the test(s).
   Any AC without a test is a FAIL.
6. All tasks in TASKS.md ticked.
7. No debugging leftovers in changed files: `git diff main...HEAD -- app routes resources | grep -nE 'dd\(|dump\(|ray\(|var_dump\('` (adjust the base branch).
8. No `env(` calls outside `config/`: `grep -rn "env(" app routes resources/views || true`.
9. Reviews done: spec-reviewer and security-reviewer findings addressed or explicitly accepted by the user.
10. Docs: README/ADR updated if behaviour or a decision changed.
11. Evidence files: specs/NNN-slug/VERIFY.md and REVIEW.md exist and are filled; THREATS.md exists for a
    full-flow feature; every SPEC ASVS ID has a test.
12. Governance: `python3 .github/scripts/risk-gate.py docs/risk/risk-register.yaml` and
    `bash .github/scripts/docs-lint.sh` pass; DPIA updated if personal data changed.
13. Front end (if package.json): `npm run build` passes; `npm audit --audit-level=high` clean.

Print a table: item | PASS/FAIL/N-A | evidence (command + key output line).
If anything FAILs, say what to do next. Do not open a PR yourself unless asked.

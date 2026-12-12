# Definition of Done

A task or feature is done only when every applicable item is true and there is
evidence (the command and its output). `/dod` walks this list.

## Every task (enforced by the Stop hook and CI)
- [ ] `vendor/bin/pint --test` passes
- [ ] `vendor/bin/phpstan analyse` passes at the level in phpstan.neon, no new baseline entries or `@phpstan-ignore` without a stated reason
- [ ] `vendor/bin/pest` passes, including the architecture tests; no tests skipped, focused or deleted
- [ ] Tests for this task were written first and seen failing (red commit precedes green commit)
- [ ] One commit per task, message names the AC IDs

## Every feature (before the PR)
- [ ] Every AC in SPEC.md has at least one test with the AC ID in its name, and the test would fail without the code
- [ ] Negative cases covered: guest, other user (403/404), invalid input
- [ ] All tasks in TASKS.md ticked
- [ ] `composer audit` clean (or advisories accepted by the user in writing)
- [ ] `composer validate` passes
- [ ] Coverage at or above the CI minimum (`pest --coverage --min=80`) where a coverage driver exists
- [ ] No `dd()`, `dump()`, `ray()`, `var_dump()`; no `env()` outside `config/`
- [ ] spec-reviewer verdict READY; security-reviewer has no open High/Medium findings; simplifier pass done and the gate still green
- [ ] Boost tools were actually used where relevant (schema, docs search), and the skills named in the task were used
- [ ] `/verify` run: feature exercised, logs clean
- [ ] Docs updated: ADR for non-obvious decisions, README for setup changes, CLAUDE.md for anything corrected twice
- [ ] PR description links the spec and includes the AC -> test table
- [ ] CI green and a human approved the PR

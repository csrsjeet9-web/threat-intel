---
name: implement-task
description: Implement one task from the active TASKS.md test-first. Writes failing Pest tests for the task's acceptance criteria, commits them, freezes the tests, implements until the quality gate is green, then commits and ticks the task.
argument-hint: "<task number> [spec folder]"
disable-model-invocation: true
---

# /implement-task: red, commit, freeze, green, commit

Arguments: $ARGUMENTS. The first is the task number; the optional second is the spec
folder (default: the path in `.kit-state/active-spec`).

Work on exactly this one task. If you notice other problems, list them at the end; do not fix them now.

## 0. Prepare
- Read SPEC.md, DESIGN.md and TASKS.md. Find the task. Read the existing code it touches.
- Use Boost: `database-schema` for the current tables, `search-docs` for any API you are unsure of in
  the installed versions. Use the `testing-best-practices` and `laravel-best-practices` skills if Boost installed them.
- Run `git status`. If there are unrelated uncommitted changes, stop and ask the user.
- Run `rm -f .kit-state/tests-frozen` (tests start unfrozen).

## 1. Red: tests first
- Write the Pest tests listed for this task, one behaviour per test, named after the AC
  (for example `it('forbids editing another user\'s note (AC-4)')`).
- Cover the negative cases in the AC: wrong user (403), guest (redirect/401),
  invalid input (422 / session errors), not found (404).
- Use factories and `RefreshDatabase`. No sleeps, no real network, no reliance on test order.
- You may create factories and minimal stubs (empty classes, routes) only so the tests
  can fail for the right reason, not to make them pass.
- Run only the new tests, e.g. `vendor/bin/pest tests/Feature/NoteTest.php`.
  Show the output. They must FAIL, and fail because the behaviour is missing (not because
  of a typo or a missing import). Fix the test if it fails for the wrong reason.
- Commit the tests: `git add tests database/factories && git commit -m "test: <task> (red)"`.

## 2. Freeze
- Run `mkdir -p .kit-state` and `touch .kit-state/tests-frozen`.
  From now on a hook blocks edits to existing test files. If a test turns out to be
  wrong, stop and tell the user which test and why; they decide. Never weaken a test.

## 3. Green
- Implement the smallest change that makes the tests pass, following DESIGN.md and the
  conventions in CLAUDE.md. Reuse existing patterns.
- Run the task's tests until they pass, then the full suite: `vendor/bin/pest`.
- Run `vendor/bin/phpstan analyse` and fix all errors in code you touched. Do not add
  `@phpstan-ignore` or baseline entries without telling the user why.
- When you finish your turn the Stop hook runs pint --test, phpstan and pest. If it
  reports a failure, fix the cause.

## 4. Done with the task
- Run `rm -f .kit-state/tests-frozen`.
- Tick the task in TASKS.md (`- [x]`) and add the commit subject next to it.
- Commit: `git add -A && git commit -m "feat: <task> (AC-x, AC-y)"`.
- Report with evidence, not a summary: the tests you added (names), the command output proving
  they pass, the files changed, which Boost tools and skills you used, and anything you noticed
  but did not fix.
- Suggest `/clear` before the next task, then `/implement-task <next>`.

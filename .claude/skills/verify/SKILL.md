---
name: verify
description: Project recipe for verifying a change end to end in this Laravel app - run the full quality gate, check routes, and exercise the changed feature for real. Use after implementing a task or before opening a PR.
---

# /verify: prove it works, with evidence

Collect evidence (the exact command and its output) for each step. Do not summarise a
step as passing without showing its output.

1. Quality gate: `bash .claude/hooks/stop-quality-gate.sh </dev/null; echo "gate exit=$?"`
   (exit 0 = pint, phpstan and pest all green).
2. Full test suite with coverage if a coverage driver is installed:
   `vendor/bin/pest --coverage --min=80`. If it says no coverage driver, run `vendor/bin/pest` and say so.
3. Routes for the feature exist and carry the expected middleware:
   `php artisan route:list --path=<feature path> -v`.
4. Exercise the feature as a user would:
   - For HTTP endpoints, the feature tests already hit the real routes; name which tests cover which AC.
   - If the dev server is running (`composer run dev`) and the user agrees, open the pages or
     call the endpoints and report what you saw. If Boost is connected, check its
     Last Error / Read Log Entries / Browser Logs tools for new errors.
   - If `pestphp/pest-plugin-browser` is installed, run the browser tests (`vendor/bin/pest tests/Browser`).
5. `composer audit --locked --abandoned=report` and, if package.json exists, `npm run build` and
   `npm audit --audit-level=high` (report advisories; do not change dependencies without asking).
6. UI changed: `vendor/bin/pest tests/Browser` (smoke + axe) and, if present, `npx playwright test tests/e2e`
   (WCAG 2.2 incl. target size). Report the axe result per page and theme.
7. For each ASVS ID in SPEC.md and each mitigation in THREATS.md, name the test that proves it.
8. Write the results into `specs/NNN-slug/VERIFY.md` (copy `specs/_template/VERIFY.md`): real commands and
   trimmed real output, never a summary. Then show the table: check | command | result, and list anything
   you could not verify and why.

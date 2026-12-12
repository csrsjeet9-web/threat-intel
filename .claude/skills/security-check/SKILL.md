---
name: security-check
description: Security pass over the current branch's changes using the security-reviewer subagent plus composer audit, focused on OWASP Top 10 2025 and Laravel-specific pitfalls. Use before a PR that touches auth, data access, input handling, uploads or dependencies.
argument-hint: "[base branch, default main]"
---

# /security-check

Base branch: $ARGUMENTS (default `main`).

1. Get the change set: `git diff --stat <base>...HEAD` and `git diff <base>...HEAD`.
2. Run `composer audit --locked --abandoned=report` and `npm audit --audit-level=high` (if package.json
   exists) and include the results. Include the latest `security` workflow result if pushed
   (`gh run list --workflow security --limit 1`).
3. Delegate to the **security-reviewer** subagent (`@agent-security-reviewer`). In the
   delegation prompt, include: the list of changed files, the active SPEC.md path
   (from `.kit-state/active-spec`) so it can check the permissions section, the ASVS IDs listed in
   SPEC.md and the mitigations in THREATS.md, and the instruction to report only real, exploitable
   issues with file:line, skip style.
4. Show its findings grouped by severity (High / Medium / Low), each with a proposed fix.
5. Write `specs/NNN-slug/REVIEW.md` section 2-3 (from `specs/_template/REVIEW.md`): findings with
   severity, ASVS / Top 10:2025 reference, and THREATS.md question 4. Unfixed findings: propose
   risk-register entries (`/risk-review`).
6. Do not fix anything until the user picks which findings to address. Fixes then go
   through the normal test-first loop: a failing test that demonstrates the issue first.

The built-in `/security-review` command is an alternative general-purpose pass; this
skill adds the Laravel checklist and the spec's permission rules.

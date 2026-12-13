# Workflow

The aim: what ships is what you asked for, and each claim of "done" is backed by checks
that ran. Eight stages, each with a gate. Most gates are your approval; the ones that
must never be skipped are hooks and CI.

```
 1 Spec ──you approve──> 2 Design ──you approve──> 3 Tasks ──you approve──>
 4 Implement task N (red → commit → freeze → green → commit)  ── Stop hook gate, every turn ──┐
   └── repeat per task, /clear between tasks <─────────────────────────────────────────────────┘
 5 Verify ──> 6 Reviews ──> 7 PR + CI ──CI green + you approve──> merge ──> release (SBOM) ──> 8 Learn
```

Two things run alongside every stage:
- **One risk register** (`docs/risk/risk-register.yaml` + RISK-REGISTER.md): seeded at the brief,
  extended by each THREATS.md, updated by reviews, checked by `risk-gate` in CI at every push and
  release, and reviewed with `/risk-review` on the `review_by` date and after incidents.
- **The UI track** (U0-U6, below) for features with screens.

Which standard each stage answers to: [STANDARDS.md](STANDARDS.md). GitHub security features and
their private-repo costs: `docs/security/SECURITY-FEATURES.md` in the app.

Default stack: Laravel 13 Livewire starter kit (Blade, Livewire 4, Alpine, Flux free components),
Pest, Supabase Postgres, a public GitHub repo. React + Inertia is a documented alternative only
(README "Alternatives"); Filament for admin is a separate module.

## Size the process to the change

| Change | Do | Skip |
|---|---|---|
| Typo, copy, config value, dependency bump | Ask for it directly. The Stop gate still runs. | Spec, design, tasks |
| Bug | Prompt B1 in PROMPTS.md: a failing test that reproduces it, commit, fix | Spec and design (write a one-line AC in the PR) |
| Small feature (under half a day, one area, no new permissions) | Short `/spec` (3-5 ACs), plan mode instead of `/design`, one or two tasks | DESIGN.md (plan-mode plan is enough), ADRs |
| Feature that touches data, permissions or several areas | Full flow | Nothing |
| Refactor or upgrade | Rector/Boost-guided, its own branch, gate green before and after | Spec (write the goal and "behaviour unchanged" as the AC) |

Signs you need the full flow: new tables, new roles or permission rules, money, personal
data, anything you could not explain in two sentences.
Signs you are overdoing it: more acceptance criteria than lines of code changed, or a
spec nobody will read again.

## 0. Brief and environment

- Write the request down as a document, not a chat message: `docs/brief.md` (who, what, why,
  constraints, examples). Paste or link it when you run `/spec`.
- Before the first feature: core packages installed first, then `php artisan boost:install`
  (rerun it after adding packages so guidelines and skills match). Check `/mcp` shows
  laravel-boost connected; in the first task, check the transcript shows Boost tool calls
  (`search-docs`, `database-schema`). Installed but unused is the common silent failure.
- A separate test database from day one. The skeleton's phpunit.xml uses in-memory SQLite,
  which is separate. If you switch tests to MySQL/Postgres, create `.env.testing` with its own
  `DB_DATABASE` first. Destructive commands are blocked by a hook either way.

- Once per project: GitHub set-up (prompts G1-G10; you run `! gh auth login` yourself), Supabase
  set-up if used (SB1-SB5; you create the project and type the connection details into `.env`,
  never into the chat), and the security documents: `docs/compliance/APPLICABILITY.md`, a system-level
  `docs/security/THREAT-MODEL.md`, the seeded risk register and, when personal data is involved,
  `docs/privacy/DPIA.md` (set `personal_data: true`; CI then fails while placeholders remain).

The document chain is: **brief -> user stories -> DB schema -> numbered tasks, each listing
its acceptance tests**. Each link is reviewed before the next is written, with `/clear` between.
Listing the tests in every task is the single change that most improves results.

## 1. Spec (outcome capture)

- Run `/spec <feature>`. Claude reads the code, then interviews you with multiple-choice
  questions, then writes `specs/NNN-slug/SPEC.md`.
- Acceptance criteria are numbered (AC-1 ...) and written in EARS form
  (`WHEN ... THE SYSTEM SHALL ...`, `IF ... THEN THE SYSTEM SHALL ...`) so each maps to a test.
- User stories come first and are agreed before the acceptance criteria are written.
- The Permissions table says who may do what; it is what the security review checks against.
- "Out of scope" is as important as scope: it is what stops Claude adding extras.
- Each AC carries a `Source:` (story, brief line, regulation). The spec lists the **OWASP ASVS 5.0.0
  requirement IDs** that apply (pick from `docs/security/ASVS-L2.md`, Level 2 by default) and the
  ISO/IEC 25010 quality requirements that matter (performance, accessibility, ...), plus the data
  classification.

**Gate:** you read the AC list and out-of-scope list and set `Status: Approved`.
Questions to ask yourself: could a stranger write a test for each AC? Is every "no" case
(guest, other user, invalid input) there?

## 2. Design (plan mode)

- Start a fresh session (`/clear`) so the design reads the spec, not the interview.
- Switch to plan mode (Shift+Tab until "plan mode on") and run `/design specs/NNN-slug`.
  In plan mode Claude can read and run read-only commands but cannot edit code.
- It explores existing patterns (and Boost's schema/docs tools), then shows the **DB schema
  on its own first**. Review it carefully: money as integer cents, nullability, indexes,
  foreign keys and delete behaviour; schema mistakes are the most expensive to fix later.
- Then the rest of DESIGN.md: files by layer, which policy enforces each permission, and an
  AC-to-test table.
- Edit the plan with Ctrl+G if needed. Accept with "manually approve edits" if you want to
  watch the file being written.

- **Threat model.** `/threat-model specs/NNN-slug` writes `THREATS.md`: a small data-flow diagram,
  STRIDE (and LINDDUN when personal data is involved) per trust boundary, and for each threat a
  mitigation that points to an AC, a test, or a risk ID. Threats you accept become rows in the risk
  register. Required for the full flow (new table, role, personal data or money); optional otherwise.

**Gate:** every AC appears in the test plan; the approach reuses existing patterns; every threat has
a mitigation or a risk ID.
Non-obvious decisions get an ADR (`docs/adr/`).

## 3. Tasks

- `/tasks` turns the design into TASKS.md: numbered vertical slices, each with its AC IDs,
  **the acceptance tests to write first** (including guest/other-user/invalid cases) and the
  files to touch, sized for one prompt and one commit. Every threat mitigation from THREATS.md
  appears in some task.

**Gate:** the coverage line lists every AC; no task is bigger than about 90 minutes.

## 4. Implement, one task at a time, test first

`/implement-task N` runs this loop:
1. **Red.** Write Pest tests for the task's ACs (AC IDs in the test names), including the
   negative cases. Run them and show they fail for the right reason.
   (Optionally delegate this to `@agent-test-writer`, which a hook keeps inside `tests/`.)
2. **Commit the tests.** The red commit is the proof that tests came first.
3. **Freeze.** `touch .kit-state/tests-frozen`. Now `guard-tests.sh` blocks every edit to
   existing test files. If a test is wrong, Claude must stop and tell you.
4. **Green.** Implement. `pint-on-edit.sh` formats each PHP file as it is written.
   When Claude tries to end its turn, `stop-quality-gate.sh` runs Pint (check), PHPStan and
   Pest; on failure it exits 2, the output goes back to Claude, and it keeps working.
5. **Unfreeze, tick the task, commit.**

Then `/clear` and the next task. **One task per prompt**, with `/clear` between tasks, keeps
context small and diffs reviewable. A task that runs much past ten minutes of agent work is
too big: stop it and split it (2.1, 2.2).
Name the skills you want used ("use the testing-best-practices skill"); skills do not always
trigger by themselves. Afterwards ask "which skills and Boost tools did you use?".

Note: the Stop gate also fires if a turn ends while the tests are still red, which is why
the loop runs straight through to green. If you want to inspect the red tests first, stop
Claude with Esc, look, then tell it to continue; or set `CLAUDE_KIT_GATE=off` for that session.

**Gate (automatic):** the Stop hook. **Gate (yours):** skim the diff of each commit.

## 5. Verify

- `/verify` runs the full gate, coverage, route list, `composer audit`, `npm audit`, `npm run build`,
  and exercises the feature (and browser tests with axe if you add `pest-plugin-browser`). It writes
  `specs/NNN-slug/VERIFY.md` with the commands and their real output.
- Ask for evidence, not summaries: test names and counts, the actual query and its result,
  the log line, the mail in the mail catcher, the file in storage. Do not accept "all tests pass"
  without the output.
- If you run the app (`composer run dev`), look at it yourself. Tests prove the ACs; your
  eyes prove it is what you meant.

## 6. Reviews (fresh eyes, read-only)

- `@agent-spec-reviewer` with the spec folder: checks every AC is implemented and proven
  by a test that would fail without the code, and nothing out-of-scope was built.
  It has only Read/Grep/Glob, so it cannot "fix" things on the way.
- `/security-check`: the security-reviewer agent plus `composer audit`, in a fixed order:
  1. who may do what (policies; change every ID in the URL to another user's: IDOR),
  2. what comes in (validation, uploads, webhooks: signature *and* amount/status/owner),
  3. where secrets live, 4. whether tests prove each of the above,
  5. production hardening (debug off, HTTPS, headers, `composer audit`).
- Simplifier pass, last: the official `laravel-simplifier` agent (`/plugin marketplace add
  laravel/agent-skills`, `/plugin install laravel@laravel`) or the built-in `/simplify`, on the
  branch's commits. It removes duplication (e.g. the same approve logic in two places) without
  changing behaviour; the Stop gate proves that.
- Fix correctness and security findings through the same test-first loop (a failing test
  that shows the problem, then the fix). Ignore style nitpicks: Pint and PHPStan own style.

- Findings go into `specs/NNN-slug/REVIEW.md` with severity, ASVS ID and the threat they relate to.
  A finding you decide not to fix becomes an accepted risk in the register (owner, expiry), not a
  silent "won't fix".

**Gate:** spec-reviewer says READY; no open High/Medium security findings; accepted risks registered.

## 7. PR and merge

- `/dod` prints the Definition of Done with evidence.
- Ask Claude to open the PR (prompt P7) with the spec link and the AC -> test table
  (`.github/pull_request_template.md`). `git push` always asks for your permission.
- CI (`.github/workflows/ci.yml`) re-runs everything on a clean machine: composer
  validate/audit, Pint, PHPStan, Rector dry-run, `env()` check, Pest with 80% coverage.
- `security.yml` runs alongside: gitleaks, Semgrep (PHP), CodeQL (javascript-typescript and
  actions; CodeQL has no PHP), OSV-Scanner, `composer audit` + `npm audit`, dependency review,
  actionlint + SHA-pin check, docs-lint and risk-gate. On a private repo set the `PRIVATE_REPO`
  variable so findings fail the job instead of uploading to code scanning (paid there).
- Protect `main` with a ruleset (prompt G6, once both workflows have run): required PR and checks,
  no force push, no deletion. While you work alone GitHub will not let you approve your own PR, so
  required approvals stay at 0 and your merge is the sign-off. Claude never merges (`gh pr merge` is
  blocked by a hook).
- **Release.** `/release vX.Y.Z` walks `docs/release/RELEASE-CHECKLIST.md`: risk-gate green, VEX
  statements for known-but-unexploitable findings, tag, then the `sbom` and `release-assets` jobs
  attach CycloneDX SBOMs (composer and npm), a source tarball and SHA-256 checksums (plus build
  attestations when `ENABLE_ATTESTATIONS` is set). `/sbom` makes the same SBOMs locally.

**Gate:** CI green + your approval. You merge.

## UI track (U0-U6, features with screens)

Runs between Spec and Implement for UI work. Prompts UI-P0 ... UI-P6 in PROMPTS.md.

| Stage | Output | Gate |
|---|---|---|
| U0 Brief | `docs/ui/BRIEF.md` (users, feel, references, motion budget, WCAG 2.2 AA) | you approve |
| U1 Design system | `docs/ui/DESIGN-SYSTEM.md` + the `@theme` tokens in `resources/css/app.css`; ui-ux-pro-max (`--stack laravel`) for data, frontend-design for direction | contrast table passes |
| U2 Components | `docs/ui/COMPONENTS.md`: existing Blade > Flux free > custom Blade > a design ported from 21st.dev/shadcn | every third-party design logged in THIRD-PARTY-COMPONENTS.md |
| U3 Page spec | `specs/NNN/UI.md`: layout at 375/768/1280, states, Livewire properties and actions, UI-1..UI-6 ACs | you approve |
| U4 Build | Blade views + Livewire components, test first like any task; motion through `resources/js/motion.js` | Stop gate |
| U5 Check | Pest browser tests (smoke, no console errors, axe) in light, dark and 375 px; keyboard walk-through | results in VERIFY.md section 4 |
| U6 Polish | one pass on spacing, copy, focus and motion against the design system | you look at it |

21st.dev and shadcn components are React. On this stack they are **design references only**: read
them, then rewrite them as Blade + Tailwind + Alpine. They are never installed into the app.
Motion is the vanilla `motion` package (`animate`, `inView`) called from Alpine or `data-motion`
attributes; reduced motion is honoured by a CSS media query and by a JS check.

## Operate

- Vulnerabilities: `docs/security/VULN-MGMT.md` (CVSS 4.0 + EPSS + CISA KEV; fix within 72 h / 14 d /
  30 d / 90 d by priority). Dependabot alerts and the weekly OSV/audit jobs feed it.
- Reports from outside: SECURITY.md and `/.well-known/security.txt` (renew `Expires` yearly; CI warns
  30 days before).
- Incidents and breaches: `docs/security/INCIDENT-RESPONSE.md` (PDPA 72 h Commissioner / 7 days
  individuals, CRA and Cyber Security Act timers), `docs/privacy/BREACH-REGISTER.md`.
- Backups and restore tests: `docs/ops/CONTINUITY.md` (Supabase Free has no backups: weekly `pg_dump`).

## 8. Learn

- Anything you corrected twice goes into CLAUDE.md "Gotchas" or a `.claude/rules/` file.
- A rule that must never be broken becomes a hook or a deny rule, not more prose.
- After each feature, `/memory` to check CLAUDE.md is still under 200 lines and current.
- Write the root cause in `docs/learn/LESSONS.md` and name the rule, hook or arch test that now
  prevents it. Once a year, fill in `docs/compliance/SAMM-ASSESSMENT.md`.
- Mark the spec `Status: Done`. Delete specs that no longer describe reality, or update them.

## Secrets

Never paste a secret into a prompt; refer to the variable name (`STRIPE_SECRET`) and put the
value in `.env` yourself. If one is pasted, rotate it. Read every line Claude adds to `.env.example`
and `config/` (one documented case: an agent put the user's own email in as the admin default).
`.env` is unreadable to Claude by deny rule and by hook.

## What is enforced vs advised

| Enforced (hooks, permissions, CI) | Advised (CLAUDE.md, skills, rules) |
|---|---|
| Pint formatting on every PHP edit | Search for existing patterns first |
| No ending a turn while Pint/PHPStan/Pest fail | One task per session, `/clear` between |
| No skip/todo/only, no deleting tests or test cases | Tests written before the code (proved by the red commit) |
| No editing tests while frozen | AC IDs in test names (checked by `/dod` and the reviewer) |
| No edits to `.env*`, `vendor/`, `composer.lock`, committed migrations, hooks/settings | Policies on every user-owned record (checked by tests and reviews) |
| No reading `.env` (file tools and shell); no `migrate:fresh`/`refresh`/`db:wipe` in any form; no force-push/`rm -rf` | Ask before adding packages (plus: `composer require` always asks) |
| Arch tests (`tests/Unit/ArchTest.php`): no `env()` outside config, no `dd()`, security preset | Name skills; check Boost tools were called |
| test-writer cannot write outside `tests/` | Keep CLAUDE.md short |
| CI gate and the `main` ruleset (G6) | Reviews before PR |
| No printing the gh token, no `gh secret set -f`, no `gh pr merge`, no `supabase db push`/`migration` (hook) | Threat model at design, ASVS IDs in the spec |
| security.yml: secrets, SAST, dependency and workflow checks; risk-gate; docs-lint | Risk register kept current (risk-gate checks dates and acceptances) |

## Parallel work and long runs

- `claude --worktree feature-x` starts a session in its own git worktree. List `.env` and
  `.env.testing` in `.worktreeinclude` (the kit adds it) so they are copied; run
  `composer install` in the new worktree.
- For unattended runs (`claude -p`), answer first: what is done, how is it checked, what may
  it touch, what stops it (`--max-turns`), who signs off. The hooks still apply.

<!-- claude-kit: project instructions. Keep under 200 lines. Edit the <...> placeholders. -->
# <App name>

<One or two sentences: what the app does and for whom.>

## Stack (pin versions; check composer.lock if unsure)
- PHP 8.3 (WSL2 / CI). Laravel 13.x. Pest 4 (Pest 5 needs PHP 8.4+). PHPStan 2 + Larastan 3. Pint. Rector 2 + rector-laravel.
- Front end: Livewire 4 starter kit (Blade + Alpine + Flux free components), Tailwind 4, Motion (vanilla `motion`, via `resources/js/motion.js`). Admin: <Filament, if added>.
- Database: Supabase Postgres via the session pooler (5432, `DB_SSLMODE=require`, schema `laravel`); tests use SQLite in memory. Laravel migrations own the schema.
- GitHub: <public> repo, CI `ci.yml` + `security.yml`, ruleset on main. Use `gh` for GitHub work; never merge PRs.
- Laravel Boost MCP is configured (`.mcp.json`). Actually call its tools: `search-docs` before using an API you are not sure exists in these versions, `database-schema` instead of guessing columns, `last-error`/`read-log-entries` when something fails. When you finish a task, say which Boost tools and which skills you used.

## Commands
- Install: `composer install && npm ci` (ask the user before running installs)
- Dev server: `composer run dev`
- One test file: `vendor/bin/pest tests/Feature/NoteTest.php`
- One test: `vendor/bin/pest --filter="forbids editing"`
- Full suite: `vendor/bin/pest` (parallel: `vendor/bin/pest --parallel`). Architecture rules: `tests/Unit/ArchTest.php` (Pest `arch()`); add a rule there rather than a sentence here.
- Static analysis: `vendor/bin/phpstan analyse`
- Format: `vendor/bin/pint` (check only: `vendor/bin/pint --test`); a hook formats edited files for you
- Refactor preview: `vendor/bin/rector process --dry-run`
- Everything CI runs: `composer qa`
- Quality gate by hand: `bash .claude/hooks/stop-quality-gate.sh </dev/null`
- Sail users: prefix with `./vendor/bin/sail` (`sail artisan test`, `sail bin phpstan analyse`, `sail bin pint`).

## How we work (details: docs/WORKFLOW.md if present, else specs/_template)
- Features: brief -> `/spec` (user stories + ACs) -> `/design` in plan mode (DB schema first, reviewed) -> `/tasks` (numbered, each listing its acceptance tests) -> `/implement-task N` -> `/verify` -> reviews -> `/dod` -> PR.
- One task per prompt; the user runs `/clear` between tasks. If a task would take more than ~10 minutes of work, say so and propose a split.
- Bugs: write a failing test that reproduces it, commit it, then fix. No spec needed.
- Tiny changes (copy, config, one-liners): just do it; the Stop hook still runs the gate.
- Specs live in `specs/NNN-slug/` (SPEC.md, DESIGN.md, TASKS.md, plus THREATS.md for full-flow features, VERIFY.md, REVIEW.md, UI.md for pages). The active one is in `.kit-state/active-spec`.
- Security: SPECs list ASVS 5.0 IDs (docs/security/ASVS-L2.md); full-flow features get `/threat-model` at design; `/risk-review` at each gate; `/sbom` and `/release` before a release. Policies: docs/security/, docs/risk/, docs/privacy/, docs/ai/AI-USE-POLICY.md.
- Acceptance criteria have IDs (AC-1 ...). Put the AC ID in the test name.
- Before a PR: `@agent-spec-reviewer`, `/security-check` (order: authz/IDOR, inputs/webhooks, secrets, tests, prod hardening), then a simplifier pass (`laravel-simplifier` agent if installed, or `/simplify`). Fix correctness findings; ignore style nitpicks.
- Decisions not visible in code go in `docs/adr/NNNN-title.md`.

## Definition of done (docs/definition-of-done.md)
Pint clean, PHPStan clean at the configured level with no new baseline entries, Pest green,
every AC has a test, `composer audit` clean, reviews addressed, TASKS.md ticked, one commit per task.
Evidence, not summaries: show the command you ran and its output (test names and counts, the query, the log line). "Should work" is not done.

## Enforced by hooks (you cannot turn these off; do not try to work around them)
- Edited PHP files are formatted with Pint.
- Edits to `.env*` (except `.env.example`), `vendor/`, `composer.lock`, committed migrations and `.claude/settings*.json`/`.claude/hooks/` are blocked.
- Adding skip/todo/only markers to tests, deleting tests, or removing test cases is blocked.
- While `.kit-state/tests-frozen` exists, existing tests cannot be edited.
- Destructive database commands and reading `.env` from the shell are blocked, however they are invoked.
- You cannot end a turn while `pint --test`, `phpstan` or `pest` fails. Fix the cause; never weaken a test, add ignores or lower the PHPStan level to get green. If you are stuck, explain the failure and ask.

## Conventions (Claude cannot infer these)
- <Business logic goes in app/Actions/<Verb><Noun>.php single-method classes | in app/Services/>.
- <API responses use API Resources in app/Http/Resources | Blade views in resources/views/<feature>/>.
- <Naming: controllers are singular resource controllers (NoteController); routes are named notes.index ...>.
- <Legacy code in app/Legacy/ is not a pattern to copy.>
- Laravel 13 style: `#[Fillable([...])]` attributes on models are fine; follow whatever existing models use.
- Path-scoped rules in `.claude/rules/` load when you touch matching files (PHP/Laravel, migrations, Blade, front end/Livewire/Motion, Supabase, tests).
- UI: follow docs/ui/DESIGN-SYSTEM.md; 21st.dev/shadcn components are React, so use them only as design references and port to Blade/Livewire.

## Behaviour
- Look for an existing implementation before creating a new class, helper or pattern.
- If the spec is ambiguous or conflicts with the code, stop and ask; do not guess.
- Stay inside the current task. List other problems you notice at the end instead of fixing them.
- Never add a Composer/npm package without checking it exists on Packagist/npm and asking the user first.
- Never run destructive database commands (`migrate:fresh`, `migrate:refresh`, `db:wipe`): a hook blocks them. Tests use their own database (phpunit.xml / `.env.testing`), never the dev database.
- Secrets: refer to env var NAMES only. Never print, paste or invent secret values, never put a real email/key as a default, and add new variables to `.env.example` without values. If the user pastes a secret, tell them to rotate it.
- Challenge my assumptions when you think I am wrong. Say so plainly.

## Gotchas
- <Tests use SQLite in memory (phpunit.xml). Code that relies on MySQL-only SQL needs a MySQL test run.>
- <Queues run sync in tests; in production a worker is required.>
- <Anything corrected twice goes here or in .claude/rules/.>

## Pointers
- Active spec: see `.kit-state/active-spec` (also printed at session start).
- Templates: `specs/_template/`. ADRs: `docs/adr/`. DoD: `docs/definition-of-done.md`.
<!-- Laravel Boost keeps its own guidelines block below this line (boost:install / boost:update rewrite only that block). Do not edit inside it. Never write its tag name in this file, or Boost will treat that spot as the block start. -->

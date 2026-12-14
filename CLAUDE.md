<!-- claude-kit: project instructions. Keep under 200 lines. Edit the <...> placeholders. -->
# Threat Intelligence Live Updates

Shows the latest security threats and vulnerabilities from trustworthy sources as they happen, ranked by risk, with alerts when a user's assets are affected. Personal / learning use; intent lives in docs/MASTER.md.

## Stack (pin versions; check composer.lock if unsure)
- PHP 8.4 (local: native Windows, 8.4.28). Laravel 13.x. Pest 5 (needs PHP 8.4+). PHPStan 2 + Larastan 3. Pint. Rector 2 + rector-laravel.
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

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

# What was verified

Run on 2026-11-21 in a Linux container (not on Windows, not in WSL), PHP 8.3.6 CLI, Composer 2.8.12,
jq present. Everything was done in a scratch directory outside the shared folder. Claude Code
itself was **not** installed or run against the kit, so nothing here proves how a live Claude Code
session loads these files. What it does prove: the hook scripts behave correctly on sample hook
input, the config files are valid, and the gate works on a real Laravel 13 app.

## 1. Hook scripts (sample hook JSON on stdin, exit codes checked)

`scripts/test-hooks.sh` builds a throwaway git repo and runs 87 cases against the hooks (66 originally, 21 added with the security extension on 2026-11-22). Each case
pipes hook-style JSON (`tool_name`, `tool_input.file_path` / `content` / `old_string` /
`new_string` / `edits[]` / `command`) into a hook and checks the exit code (0 = allow,
2 = block, 1 = non-blocking warning).

| Run | Result |
|---|---|
| JSON read with jq (`CLAUDE_KIT_JSON=jq`) | 87 passed, 0 failed (re-run 2026-11-22) |
| JSON read with PHP (`CLAUDE_KIT_JSON=php`) | 87 passed, 0 failed (re-run 2026-11-22) |
| JSON read with python3 (`CLAUDE_KIT_JSON=python3`) | 87 passed, 0 failed (re-run 2026-11-22) |
| Default (auto), against the hooks installed in the Laravel app | 87 passed, 0 failed (re-run 2026-11-22) |

What the cases cover:
- **protect-paths.sh**: blocks `.env`, `.env.production`, `vendor/...`, `composer.lock`, a committed
  migration, `.claude/settings.json`, `.claude/hooks/*`, and a Windows-style `C:\app\.env` path.
  Allows `.env.example`, app code, an uncommitted new migration, a brand-new migration, `.claude/skills/...`.
- **guard-tests.sh**: blocks adding `->skip()`, `->skipOnCi()`, `->todo()`, `->only()`,
  `markTestSkipped` (also in a MultiEdit); blocks a Write or Edit that reduces the number of
  test cases; blocks `rm`, `rm -rf tests`, `git rm`, chained `&& mv`, `find tests -delete`.
  Allows new test files, adding tests, renaming a test. With `.kit-state/tests-frozen` present:
  blocks any edit to an existing test file and `sed -i` / `>` redirection / `git checkout` on
  tests; still allows new test files, app edits and running Pest.
- **guard-commands.sh**: blocks `migrate:fresh` (also `--env=testing`), Sail `db:wipe`,
  `docker compose exec ... migrate:refresh`, chained `migrate:rollback`, `cat .env`,
  `grep DB_ .env`, `head ./.env.production`. Allows `migrate`, `migrate:status`, `make:migration`,
  `cat .env.example`, `cp .env.example .env.testing`, `grep -rn "env(" app`.
  Added 2026-11-22: blocks `gh auth token` (also chained), `gh auth status --show-token`,
  `gh secret set -f .env`, `--env-file=.env`, `gh pr merge`, `cat ~/.config/gh/hosts.yml`,
  `supabase db push`, `npx supabase db diff`, `supabase migration new`, `supabase db reset --linked`,
  `npx shadcn add button --overwrite`; allows `gh auth status`, `gh pr create`,
  `gh secret set NAME --env production`, a local `supabase db reset`, `supabase db dump`,
  `npx shadcn add button --dry-run`.
- **tests-only.sh** (test-writer agent): allows `tests/` and `database/factories/`, blocks `app/`.
- **pint-on-edit.sh**: ignores non-PHP files; exits 1 (non-blocking) when Pint is missing.
- **session-start.sh**: exits 0. In the real app it printed PHP 8.3.6, Laravel v13.43.0,
  Pest v4.7.8, branch, change count, active spec `specs/001-notes`, open tasks.
- **stop-quality-gate.sh**: exits 0 with no composer.json; exits 2 when `vendor/` is missing;
  exits 0 when `CLAUDE_KIT_GATE=off`. Added: with a `types:check` npm script that fails it exits 2;
  with `CLAUDE_KIT_GATE_JS=off` it is skipped (exit 0); when the script passes it exits 0.

Shellcheck: **not run**. It was not installed, and running a downloaded shellcheck binary was
refused by this environment's permission policy. All scripts pass `bash -n`.

## 2. Config files

| Check | Result |
|---|---|
| `jq empty` on settings.json, settings.local.example.json, mcp.json, mcp.sail.json, pint.json | all valid |
| settings.json and settings.local.example.json against the SchemaStore `claude-code-settings.json` schema (Draft 7, jsonschema 4.26.0) | 0 errors each. The schema is strict: a deliberately wrong sample (unknown hook field, malformed `Bash(` rule) produced errors |
| ci.yml and optional claude-review.yml parsed with PyYAML | valid |
| Frontmatter of 7 skills, 3 agents, 4 rules parsed as YAML | valid (test-writer's `hooks:` block parses to the documented PreToolUse shape) |
| `php -l` rector.php, ArchTest.php | no syntax errors |

## 3. End to end on a fresh Laravel app

Packagist was reachable through the proxy. GitHub zip downloads (`api.github.com` zipballs and
`codeload`) timed out or returned 403, so Composer fell back to `git` clones for every package.
`phpstan/phpstan` ships no git source on Packagist, so for this run only it was installed from a
shallow `git clone --branch 2.3.7` of github.com/phpstan/phpstan used as a Composer `path`
repository. This workaround is specific to this container; on a normal connection plain
`composer require` works.

### Versions installed

| Package | Version |
|---|---|
| laravel/laravel skeleton | v13.11.0 (`composer create-project laravel/laravel`) |
| laravel/framework | 13.43.0 |
| pestphp/pest | 4.7.8 (Pest 4, because PHP is 8.3; Pest 5 requires 8.4) |
| pestphp/pest-plugin-laravel | 4.1.0 |
| phpunit/phpunit (via Pest) | 12.5.33 |
| phpstan/phpstan | 2.3.7 |
| larastan/larastan | 3.15.0 |
| rector/rector | 2.8.5 |
| driftingly/rector-laravel | 2.7.3 |
| laravel/pint | 1.32.3 |
| laravel/boost | 2.10.4 (with laravel/mcp 1.2.1) |
| laravel/pao | 1.1.6 (ships with the skeleton) |

### Steps and results

1. `composer create-project laravel/laravel notes-app`, then `git init` and commit.
2. `bash scripts/install-kit.sh notes-app --dry-run`: listed 36 copies, the CLAUDE.md merge, the
   .gitignore/.gitattributes lines and the composer scripts. Nothing changed (`git status` clean).
3. `bash scripts/install-kit.sh notes-app`: copied the files, renamed claude-config to `.claude`
   (and mcp.json, github, worktreeinclude to their dotted names), made the hooks executable,
   put the kit section on top of the skeleton's CLAUDE.md, added composer scripts
   `lint, stan, rector:check, qa`. `composer validate --strict` passed afterwards.
4. Dev tools: `composer remove --dev phpunit/phpunit --no-update`, then `composer require --dev
   pestphp/pest:^4 pestphp/pest-plugin-laravel:^4 larastan/larastan:^3 rector/rector:^2
   driftingly/rector-laravel:^2 laravel/boost -W`, then `vendor/bin/pest --init`, then
   `php artisan boost:install --guidelines --skills --mcp --no-interaction`.
5. Boost: wrote `.mcp.json` (same server as the kit's: `php artisan boost:mcp`), `boost.json`,
   5 skills in `.claude/skills/`, and its guidelines block in CLAUDE.md. Smoke test over stdio:
   `initialize` answered (server "Laravel Boost", protocol 2025-06-18) and `tools/list` returned
   browser-logs, database-connections, database-query, database-schema, get-absolute-url,
   last-error, read-log-entries, record-rule, search-docs.
6. Fresh app with the kit's configs: `pint --test` passed, `phpstan analyse` at **level 8** with
   Larastan: 0 errors, Pest 2 tests passed, the 8 arch tests in `tests/Unit/ArchTest.php` passed.
   Arch test check: a temporary class calling `env('APP_KEY')` made the env rule fail
   (`Expecting 'env' not to be used on 'App\Support\Leak'`); the class was then removed.
7. Rector dry-run: the first rector.php (with prepared sets) proposed changes to 24 files,
   including committed migrations, so it was changed to the conservative config now in the kit
   (PHP sets + Laravel composer-based sets, migrations skipped). That still proposed 2 closure
   rewrites on the fresh app; `rector process && pint` was applied once as a commit, and the
   dry-run then reported 0 changes.
8. Stop gate on the clean app: exit 0. A second run with no changes returned in 0.02 s (git-state cache).

### The feature: examples/notes-spec (Notes API with an ownership rule)

Spec: 8 EARS acceptance criteria, including AC-6 "IF a user views, updates or deletes a note they
do not own THEN 403". Followed the `/implement-task` loop by hand (as Claude would), passing each
file write through the hooks (protect-paths, guard-tests, pint-on-edit):

| Commit | What | Evidence |
|---|---|---|
| `test: T1 create and list notes (red)` | 7 tests for AC-1,2,3,4,8 + NoteFactory | run before code: 6 failed (404, route missing), 1 error (class Note not found) |
| (freeze) | `touch .kit-state/tests-frozen` | an Edit to NoteTest.php through guard-tests.sh: **exit 2**, "tests are frozen" |
| (gate while red) | stop-quality-gate.sh | **exit 2**, phpstan: NoteFactory references missing class App\Models\Note |
| `feat: T1 create and list notes (AC-1, AC-2, AC-3, AC-4, AC-8)` | migration, model with `#[Fillable(['title','body'])]`, User::notes, StoreNoteRequest, controller, routes | gate **exit 0**; full suite 17 passed |
| `test: T2 view, update, delete own notes (red)` | 8 more tests (AC-1,5,6,7,8), added through an Edit that guard-tests allowed | 8 failed (404) |
| `feat: T2 view, update, delete own notes (AC-1, AC-5, AC-6, AC-7)` | NotePolicy, UpdateNoteRequest, show/update/destroy | first gate run **exit 2**: phpstan found `App\Http\Controllers\Note` unknown (Pint had removed the then-unused `use App\Models\Note` in T1). Import added, gate **exit 0**; 25 tests, 63 assertions passed |

Every AC ID appears in at least one test name (AC-1 x2, AC-2, AC-3, AC-4, AC-5 x2, AC-6, AC-7, AC-8 x2).
`php artisan route:list --path=notes` shows the 5 routes. The code and tests are in `examples/notes-app-code/`.

### Deliberately broken changes (gate must go red)

| Break | Gate exit | What it reported |
|---|---|---|
| `NotePolicy::update()` returns `true` (authorization removed) | **2** | pest: `forbids other users ... (AC-6)` with data set PUT: expected 403, received 200 |
| Mangled formatting in NotePolicy | **2** | pint --test: fixers single_space_around_construct, function_declaration, method_argument_space |
| Policy returns `'yes'` (string) instead of bool | **2** | phpstan: `view() should return bool but returns string|false` (3 errors) |
| All reverted | **0** | |

The gate also returned 0 when given real Stop-hook JSON on stdin (`hook_event_name: Stop`).

### CI steps run locally (same commands as ci.yml)

| Step | Result |
|---|---|
| `composer validate --strict` | pass |
| `composer audit --locked` | **exit 2**: no vulnerabilities, but `symplify/rule-doc-generator-contracts` (required by rector-laravel 2.7.3) is abandoned. Changed to `--abandoned=report` in ci.yml and `composer qa`: exit 0 |
| `pint --test`, `phpstan --error-format=github`, `rector --dry-run`, `env()` grep | all pass |
| `pest --coverage --min=80` | **not verified**: no coverage driver (PCOV/Xdebug) in the container. CI installs PCOV via setup-php |
| `composer qa` (validate, audit, lint, stan, pest) | exit 0 |

### Installer re-runs (on a second clone of the fresh app)

- Second run: 0 copied, CLAUDE.md "already has the kit section", composer scripts "already present".
- A locally changed pint.json: skipped without `--force`; with `--force` overwritten and kept as
  `pint.json.kit-backup`. A bug where `--force` also backed up identical files was found and fixed.
- `--force` over an app where Boost had written `.mcp.json` replaces it (formatting only); restore
  Boost's from `.mcp.json.kit-backup`. Documented in README.

## 4. Problems found and fixed during verification

- **CLAUDE.md template vs Boost**: the template's closing comment contained Boost's literal block
  tag. `boost:install` treated that as the block start and swallowed the comment's end, leaving an
  unclosed HTML comment around Boost's guidelines. The comment no longer names the tag; re-running
  `boost:install` then left the kit section byte-identical (checked with diff).
- The laravel/laravel 13.11 skeleton ships its own CLAUDE.md/AGENTS.md telling an agent to install
  PHP via `curl | bash` and Boost by itself. Noted in SETUP.md; the kit section goes above it.
- rector.php: `withSetProviders()` is deprecated in Rector 2.8.5 (warning, not applied); removed.
- One transient PHPStan failure, `Undefined constant "Larastan\Larastan\LARAVEL_VERSION"`, right
  after adding the migration and controller. `php artisan` booted fine; after a `phpstan --debug`
  run and `clear-result-cache` it did not recur in the more than 10 later PHPStan runs. Cause unknown; listed in
  SETUP.md Troubleshooting.
- Inside a Claude Code session, Pint, PHPStan, Pest and Rector print compact JSON (laravel/pao).
  The gate's red output therefore reaches Claude as JSON with file, line and message, as seen above.
- Combined CLAUDE.md after Boost is 222 lines (kit 72 + Boost ~150). Boost's block is generated;
  keep the kit part short.

## 5. Security, UI and supply-chain extension (run 2026-11-22)

Same container: PHP 8.3.6, Composer 2.8.12, Node 22.23.5, npm 10.9.9, Python 3.13.18 (PyYAML 6.0.3,
jsonschema 4.26.0), Go 1.24.7. All work in the scratch directory.

### Workflows and GitHub config (static checks only; nothing ran on GitHub)
| Check | Result |
|---|---|
| actionlint v1.7.12 (built with `go install`) on ci.yml, security.yml, optional claude-review.yml (and again on the copies installed in the Livewire app) | exit 0, no findings |
| SchemaStore schemas (jsonschema 4.26.0): the three workflows, dependabot.yml, the three issue forms | 0 errors each |
| Every `uses:` pinned to a 40-character SHA with a version comment | yes. All tags resolved with `git ls-remote` (annotated tags peeled). The `workflow-lint` pin-check script, run locally: exit 0; after changing one line to `actions/checkout@v7` it failed with `Not pinned to a SHA` |
| settings.json (134 allow, 70 ask, 76 deny) against the Claude Code settings schema | 0 errors; a deliberately broken copy gave 2 errors |
| JSON/YAML parse of every template .json/.yml/.yaml file, and frontmatter of 11 skills, 3 agents, 6 rules | 36 files parsed, 0 errors |
| `bash -n` on all kit scripts, hooks and `.github/scripts/*.sh`; `py_compile` risk-gate.py | pass |
| ASVS 5.0.0 IDs and levels in docs/security/ASVS-L2.md compared with the official CSV (OWASP/ASVS tag v5.0.0_release) | all IDs and levels match (V9, V10, V17 deliberately left out) |

### Livewire starter kit app (the default stack)
`composer create-project laravel/livewire-starter-kit:dev-main` (the Packagist tags are old v1.0.x
Laravel 12 releases; `:dev-main` gives the current kit). Container-only workarounds: PHPStan came
from a local path repository (GitHub zipballs are blocked here), and the `fonts` block was removed
from vite.config because fonts.bunny.net is blocked. Neither is part of the kit.

Versions: laravel/framework v13.43.0, livewire/livewire v4.4.9, livewire/flux v2.22.0,
larastan/larastan v3.15.0, pestphp/pest v4.7.8, pest-plugin-laravel v4.1.0, rector/rector 2.8.5,
driftingly/rector-laravel 2.7.3, cyclonedx/cyclonedx-php-composer v6.2.0, motion 14.14.0, vite-plus 1.4.0.

| Step | Result |
|---|---|
| Starter kit as created: build, PHPUnit, PHPStan (its own level 7), Pint | build OK; 38 tests, 97 assertions passed; 0 PHPStan errors; Pint pass |
| `install-kit.sh --dry-run`, then for real | 81 files copied, 3 skipped (starter's dependabot.yml, phpstan.neon, pint.json); `public/well-known` became `public/.well-known/security.txt`; `/.claude`, `/.mcp.json`, `/CLAUDE.md` commented out in .gitignore (AGENTS.md left ignored); `git status` then listed `.claude/`, `.mcp.json` and `CLAUDE.md` |
| Pest 4 instead of PHPUnit (`composer remove --dev phpunit/phpunit`, `require pest:^4 pest-plugin-laravel:^4 -W`, `pest --init`) | 46 tests, 105 assertions passed (starter tests + kit ArchTest) |
| Rector ^2 + rector-laravel ^2, dry-run | 3 files to change (closures to arrow functions); applied once as the baseline commit, then dry-run clean |
| `npm install motion@14.14.0`, `import './motion';` in app.js, `npm run build` | built (333 modules; app JS 72.48 kB, 26.08 kB gzip). Runtime behaviour in a browser **not** checked |
| Stop gate (installed hook) | exit 0 on the clean app (about 5 s); exit 2 with a failing Pest test; exit 2 for `env()` in `app/` (Larastan `noEnvCallsOutsideOfConfig`); exit 2 on a Pint violation |
| `test-hooks.sh .claude/hooks` (installed copies) | 87 passed, 0 failed |
| CycloneDX SBOMs: `composer CycloneDX:make-sbom --spec-version=1.6 --omit=dev --validate`; `npm pkg set name version`; `npx @cyclonedx/cyclonedx-npm@7.0.1 --spec-version 1.6` | composer.cdx.json 262 kB, 103 components; npm.cdx.json 346 kB, 157 components; both CycloneDX 1.6 |
| `composer audit --locked --abandoned=report` | no advisories; 1 abandoned package reported (symplify/rule-doc-generator-contracts, via rector-laravel), exit 0 |
| `npm audit --package-lock-only --audit-level=high` | 0 vulnerabilities |
| gitleaks 8.30.1 (`gitleaks git .`), checksum verified | 5 commits scanned, no leaks |
| docs-lint.sh on the fresh install | exit 0 with 3 warnings (placeholder Expires 2099, example values in security.txt and SECURITY.md). Negative cases: expired Expires -> error; missing SECURITY.md -> error; `personal_data: true` with placeholders -> 2 errors, exit 1 |
| risk-gate.py on the seeded register | exit 0, 5 placeholder-date warnings. Negative cases, each exit 1 with a clear error: past `review_by`; score not equal to L x I; score >= appetite without acceptance; expired acceptance; acceptance longer than 90 days |

### React + Inertia starter kit (the documented alternative)
`laravel/react-starter-kit:dev-main` (Laravel 13.43.0): `npm install`, `npm run build` (fonts block
removed as above), `tsc` pass; PHPUnit 42 tests passed; PHPStan 0 errors; Pint pass. The kit was
not installed on this app.

### Could not run here
- Semgrep 1.186.0 is installed in scratch, but `--config p/php` needs semgrep.dev, which the proxy blocks.
- OSV-Scanner 2.7.1: api.osv.dev is blocked. It exits 127 (general error) when it cannot reach the
  API, so in CI a network failure fails the job and is not a silent pass.
- Pest browser tests and Playwright/axe: installing the browser plugin and Playwright's Chromium was
  refused by this environment's permission policy, so `tests/Browser` and the a11y spec are untested.
- CodeQL, dependency-review, the ZAP baseline, attestations, `gh release upload`: GitHub-only.

## 6. Not tested

- A live Claude Code session: that `/hooks`, `/mcp`, the skills, agents (including the test-writer's
  frontmatter hook), rules' `paths:` loading and the permission rules behave as intended inside
  Claude Code. Only schema validation and the scripts' own behaviour were tested.
- `install-kit.ps1` (no PowerShell in the container), including its new well-known and .gitignore logic.
- Every `gh` and `gh api` command in PROMPTS.md (G1-G10) and SECURITY-FEATURES.md: no GitHub login
  was available. They are marked [untested] where they appear.
- Supabase: no project, CLI or MCP was used (SB1-SB5 are from Supabase's documentation).
- `resources/js/motion.js` in a browser (Alpine `$motion` magic, `data-motion`, `livewire:navigated`).
- The UI/UX Pro Max CLI, the frontend-design plugin and the 21st MCP (not installed).
- Windows, WSL2, Git Bash, Sail/Docker and the `CLAUDE_KIT_EXEC` container prefix.
- GitHub Actions runs of ci.yml and the optional claude-review.yml (not run; the latter needs a key and your OK).
- Coverage thresholds (no coverage driver), Pest 5 on PHP 8.4, the PHPStan baseline flow on an existing app,
  Boost's `boost:update` (it answered "Please set up Boost with boost:install first" after the
  non-interactive install, so the composer `post-update-cmd` hook was not added).

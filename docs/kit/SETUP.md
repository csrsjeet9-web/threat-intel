# Setup

Every install below is a step **you** choose to run. Nothing in the kit installs anything
by itself. All tools listed are free. Claude Code itself runs on the Claude plan you
already have; the kit adds no paid service (the optional CI review job is off by default
and documented as costing usage).

Check what you already have before installing anything: each section starts with a check.

## 1. Windows: use WSL2 (recommended)

Why: hooks are bash scripts, CI runs on Linux, and the Claude Code sandbox works in WSL2.
Keeping the project inside the Linux filesystem (`~/code/...`, not `/mnt/c/...`) makes
Composer and tests much faster.

Check (PowerShell): `wsl --status` and `wsl -l -v`. If Ubuntu is listed with VERSION 2, skip to section 2.

Install (PowerShell as Administrator, needs a reboot):
```powershell
wsl --install -d Ubuntu-24.04
```
Then open "Ubuntu" from the Start menu, create your Linux user, and run `sudo apt update`.

Editors: VS Code with the "WSL" extension (`code .` inside Ubuntu) or PhpStorm's WSL support.
From Windows Explorer the files are at `\\wsl.localhost\Ubuntu-24.04\home\<you>\code`.

Alternative: Laravel Herd for Windows + Claude Code on native Windows with Git for Windows
(the hooks then run in Git Bash). Simpler to start, less like CI. Avoid mixing: run PHP,
Composer and Claude Code in the same environment.

## 2. PHP 8.3+ and Composer (inside WSL)

Check: `php -v` (need 8.3 or newer), `composer -V`, and
`php -m | grep -Ei 'mbstring|xml|curl|sqlite|zip|intl|bcmath'`.

Option A, Ubuntu 24.04 packages (PHP 8.3):
```bash
sudo apt install -y php8.3-cli php8.3-mbstring php8.3-xml php8.3-curl php8.3-sqlite3 \
  php8.3-zip php8.3-intl php8.3-bcmath unzip git
```
For PHP 8.4/8.5 (needed for Pest 5) the commonly used source is the `ppa:ondrej/php` PPA.

Option B, php.new (Laravel's one-line installer for PHP + Composer + Laravel installer):
see https://laravel.com/docs/13.x/installation. Read the script before piping it to bash.

Composer: follow https://getcomposer.org/download/ (it verifies the installer hash), then
`sudo mv composer.phar /usr/local/bin/composer`. The Ubuntu `composer` package also works but is older.

## 2b. Node 22+, GitHub CLI, Supabase CLI (inside WSL)

Node (the Livewire starter kit builds its CSS/JS with Vite; CI uses Node 22):
check `node -v` (22 or newer) and `npm -v`. If missing, install Node 22 LTS with a version manager
such as nvm or fnm, or from the NodeSource apt repository; read any install script before running it.

GitHub CLI: check `gh --version`. If missing, use GitHub's apt repository with its signed keyring
(https://github.com/cli/cli/blob/trunk/docs/install_linux.md), then `sudo apt install gh`.
Log in yourself: `gh auth login --hostname github.com --git-protocol https --web`. In WSL the
browser often does not open; copy the device URL into Windows and type the code. `gh auth status`
shows where the token went: without a keyring it is a plain-text file, so keep the machine locked.
Claude never logs in for you and cannot print the token (hook).

Supabase CLI (optional; only for `supabase login`, `link` and `db dump`, or a local stack that needs
Docker): `npm i -D supabase` and run it as `npx supabase`, or the `.deb` from the Supabase releases.
Laravel owns the schema, so its migration commands are not used.

Coverage driver (optional, for `pest --coverage` locally): `sudo apt install php8.3-pcov` or Xdebug.
CI installs PCOV by itself.

## 3. Laravel installer (optional)

```bash
composer global require laravel/installer
echo 'export PATH="$HOME/.config/composer/vendor/bin:$PATH"' >> ~/.bashrc && source ~/.bashrc
laravel --version
```
Without it, `composer create-project laravel/laravel my-app` does the same for a plain app.

## 4. Claude Code (inside WSL)

Check: `claude --version`. If present, run `claude update` only if you want the latest.

Install: follow https://code.claude.com/docs/en/setup (native installer for Linux/WSL).
Then `cd ~/code/my-app && claude` and sign in with your Claude account.

Optional, from inside Claude Code: `/plugin marketplace add laravel/agent-skills` then
`/plugin install laravel@laravel` (adds the laravel-simplifier agent). Optional again:
the `php-lsp` plugin from the official marketplace for code intelligence.

## 5. Create the app (new project)

```bash
mkdir -p ~/code && cd ~/code
laravel new my-app            # pick: Livewire starter kit, Pest, SQLite (or PostgreSQL for Supabase), Boost
# or, without the installer (note :dev-main, see below):
composer create-project laravel/livewire-starter-kit:dev-main my-app
cd my-app && git init && git add -A && git commit -m "chore: new laravel app"
```
The kit's default is the **Livewire** starter kit: Blade, Livewire 4, Alpine, Flux free components,
Tailwind 4, Fortify auth. One language for the agent and no TypeScript step. React + Inertia is a
documented alternative (README "Alternatives").

Packagist pitfall: `laravel/livewire-starter-kit` and `laravel/react-starter-kit` only have old
v1.0.x tags (Laravel 12). `composer create-project laravel/livewire-starter-kit` without `:dev-main`
gives you that old version. `laravel new` uses the current one.

The starter kit's `.gitignore` ignores `/.claude`, `/.mcp.json`, `/CLAUDE.md` and `/AGENTS.md`. The
install script comments out the first three so the kit's settings, hooks and memory are committed
(AGENTS.md stays ignored). Check `git status` shows `.claude/` after installing.

The starter kit also ships `.github/dependabot.yml` (GitHub Actions only), `.github/workflows/tests.yml`,
`phpstan.neon` (level 7) and `pint.json`. The installer leaves existing
files alone, so after installing: take the kit's `dependabot.yml` (it adds composer and npm) with
`install-kit.sh --force` or by hand, and delete the starter's test workflow if you keep the kit's
`ci.yml` (they run the same tests twice). Keeping the starter's `phpstan.neon` at level 7 is fine.

Its Vite config fetches fonts from fonts.bunny.net during `npm run build`. Behind a strict proxy
(or in CI without network) that fails; self-host the font or remove the `fonts` block.

## 6. Apply the kit (new or existing app)

From inside WSL:
```bash
bash /path/to/kit/scripts/install-kit.sh ~/code/my-app --dry-run   # see what it would do
bash /path/to/kit/scripts/install-kit.sh ~/code/my-app
```
From Windows PowerShell (kit on Windows, app in WSL):
```powershell
powershell -ExecutionPolicy Bypass -File .\kit\scripts\install-kit.ps1 -Target \\wsl.localhost\Ubuntu-24.04\home\<you>\code\my-app
```
The scripts copy files, rename `claude-config` to `.claude` (and `mcp.json`, `github`,
`worktreeinclude` to their dotted names), never overwrite existing files without
`--force`/`-Force` (which keeps `.kit-backup` copies), merge CLAUDE.md, and append to
`.gitignore`/`.gitattributes`. The bash script also adds composer scripts
(`lint`, `stan`, `rector:check`, `qa`) when they are missing.

Then install the dev tools (your call; these are the versions verified in VERIFIED.md):
```bash
# Pest 4 (PHP 8.3). On PHP 8.4+ you may use ^5 instead.
composer remove --dev phpunit/phpunit
composer require --dev pestphp/pest:^4 pestphp/pest-plugin-laravel:^4 -W
vendor/bin/pest --init
# Static analysis and refactoring
composer require --dev larastan/larastan:^3 rector/rector:^2 driftingly/rector-laravel:^2
# Laravel Boost (MCP server, guidelines, skills)
composer require --dev laravel/boost
php artisan boost:install
```
`boost:install` asks which agents and features to set up and writes `.mcp.json`, guideline
files and skills (non-interactive form, as verified: `php artisan boost:install --guidelines --skills --mcp --no-interaction`).
Run it after your other `composer require`s, and again whenever you add packages, so the
guidelines and skills match what is installed. If it rewrote `.mcp.json`, keep its version. If it added a
`<laravel-boost-guidelines>` block to CLAUDE.md, keep it below the kit section.

Note: since laravel/laravel 13.11 the skeleton ships a CLAUDE.md/AGENTS.md whose Boost block tells
an agent to install PHP (via a `curl | bash` script) and Boost by itself. The kit's CLAUDE.md section
(on top) says to ask first, `composer require` and `curl` always ask for permission, and once
`boost:install` has run the block is replaced with real guidelines. Run `boost:install` yourself
before your first Claude session.

Apply Rector's PHP-version rules once, as their own commit, so the CI dry-run starts clean
(on a fresh 13.x app this rewrote two closures):
```bash
vendor/bin/rector process && vendor/bin/pint && git commit -am "chore: rector baseline"
```

Check the gate, then commit:
```bash
bash .claude/hooks/stop-quality-gate.sh </dev/null; echo "gate exit=$?"   # 0 = green
bash /path/to/kit/scripts/test-hooks.sh .claude/hooks                     # hook self-test
git add -A && git commit -m "chore: add claude-kit"
```

### 6b. Front end: build, Motion
```bash
npm install                       # creates package-lock.json (commit it; CI uses npm ci)
npm install motion@14.14.0        # vanilla Motion (MIT); Motion+ is paid and not used
# add one line to resources/js/app.js:   import './motion';
npm run build
```
`resources/js/motion.js` (copied by the kit) exposes `data-motion="enter"` and Alpine's
`$motion.enter($el)`, skips all animation when the OS asks for reduced motion, and re-runs after
`wire:navigate`. Add the reduced-motion CSS block from docs/ui/DESIGN-SYSTEM.md to resources/css/app.css.

### 6c. UI skills (optional, free)
UI/UX Pro Max, pinned so you know what you installed (no GitHub releases; pin the version or commit):
```bash
npx ui-ux-pro-max-cli@2.15.0 init --ai claude --dry-run   # preview
npx ui-ux-pro-max-cli@2.15.0 init --ai claude             # writes .claude/skills/ui-ux-pro-max + sub-skills
rm -rf .claude/skills/{banner-design,brand,design,design-system,slides,ui-styling}
```
Remove the six sub-skills yourself (Claude may not `rm -rf`): two of them call **paid** image APIs
when a key is present and read `.env` files, and `ui-styling` runs `npx shadcn add`, which does not
apply to Blade. Use the core skill with `--stack laravel`. It needs Python 3 (`python3 --version`).
In Claude Code: `/plugin install frontend-design@claude-plugins-official` (Anthropic, Apache-2.0)
for design direction.

21st.dev and shadcn components are React. On the Livewire stack they are design references only:
Claude reads them and ports them to Blade (prompt UI-P2b). The 21st MCP (docs/mcp/README.md) is optional.

### 6d. SBOM plugin and browser tests
```bash
composer config allow-plugins.cyclonedx/cyclonedx-php-composer true   # before require, or it is skipped
composer require --dev cyclonedx/cyclonedx-php-composer:^6.2
npm pkg set name=my-app version=0.1.0     # the skeleton's package.json has neither; npm SBOM tools need them
# Pest browser tests (smoke, console errors, axe) - Pest 4 line:
composer require --dev pestphp/pest-plugin-browser:^4
npm install -D playwright@1.65.1 && npx playwright install --with-deps chromium   # --with-deps uses sudo apt
# optional WCAG 2.2 target-size check (Pest's default axe run does not include it):
npm install -D @playwright/test@1.65.1 @axe-core/playwright@4.14.0
```
`/sbom` then writes `sbom/composer.cdx.json` and `sbom/npm.cdx.json` locally; CI does the same on
every push to main and attaches them to each release.

### 6e. GitHub and Supabase
- GitHub: prompts G1-G10 in PROMPTS.md (repo, security settings, ruleset, environment, variables).
  For a **private** repo run `gh variable set PRIVATE_REPO --body true`, so security.yml fails the job
  on findings instead of uploading them to code scanning (a paid feature on private repos). Trade-offs
  are listed in `docs/security/SECURITY-FEATURES.md`.
- Supabase: prompts SB1-SB5. You create the project and type the values into `.env` yourself:
  ```dotenv
  DB_CONNECTION=pgsql
  DB_HOST=aws-<N>-<region>.pooler.supabase.com   # Session pooler (IPv4), from Connect
  DB_PORT=5432
  DB_DATABASE=postgres
  DB_USERNAME=postgres.<project-ref>
  DB_PASSWORD=
  DB_SSLMODE=require                              # verify-full + sslrootcert also checks the certificate
  DB_SEARCH_PATH=laravel
  ```
  `config/database.php` hard-codes `'search_path' => 'public'` for pgsql: change it to
  `env('DB_SEARCH_PATH', 'public')` (SB2). Turn the Data API off. Tests keep using SQLite in memory.
  The Free plan has no backups (docs/ops/CONTINUITY.md).

### Test database
The skeleton's `phpunit.xml` runs tests on in-memory SQLite, separate from your dev database.
If you move tests to MySQL/Postgres, first create `.env.testing` (`cp .env.example .env.testing`,
then give it its own `DB_DATABASE`) and point `phpunit.xml` at it. Without it, a test run (or an
agent running `migrate:fresh --env=testing`) can hit the dev database. The kit blocks
`migrate:fresh`/`refresh`/`reset`/`rollback` and `db:wipe` from Claude in any form.

### Existing app with lots of PHPStan errors
Pick a level, generate a baseline, and commit it, so only new errors fail:
```bash
vendor/bin/phpstan analyse --generate-baseline
```
Then uncomment `- phpstan-baseline.neon` in phpstan.neon. Lower `level:` if the baseline is huge.
If Pint would reformat the whole codebase, run `vendor/bin/pint` once as its own commit
before enabling the gate. Rector: run `vendor/bin/rector process --dry-run` and either
apply it as one commit or drop the Rector step from CI until you are ready.

### Sail (Docker) instead of host PHP
```bash
bash /path/to/kit/scripts/install-kit.sh ~/code/my-app --sail   # uses mcp.sail.json
cp .claude/settings.local.example.json .claude/settings.local.json
```
Set `"CLAUDE_KIT_EXEC": "docker compose exec -T laravel.test"` in `.claude/settings.local.json`
so hooks run Pint/PHPStan/Pest inside the container (start it with `./vendor/bin/sail up -d`).
The permission rules already include `./vendor/bin/sail ...` variants.

## 7. First session

```bash
cd ~/code/my-app && claude
```
- Approve the project's MCP server (laravel-boost) when asked; check with `/mcp`.
- Check `/hooks` lists SessionStart, PreToolUse, PostToolUse and Stop entries.
- Check `/memory` shows CLAUDE.md and the rules (frontend.md and supabase.md load only for their paths).
- Then follow docs/WORKFLOW.md, starting with `/spec`.

## Troubleshooting

- PHPStan prints `Undefined constant "Larastan\Larastan\LARAVEL_VERSION"`: Larastan could not boot
  the app. Run `php artisan about` to see the real error. It happened once in verification and was
  gone after `vendor/bin/phpstan clear-result-cache`.
- Tool output is compact JSON (`{"tool":"pest","result":"passed",...}`) inside Claude Code: that is
  `laravel/pao` (in the 13.x skeleton) detecting an agent. It includes failure details, so the Stop
  gate's feedback stays useful. In your own terminal you get normal output.
- `composer audit` exits 2 for abandoned packages even with no vulnerabilities (rector-laravel 2.7
  pulls in an abandoned symplify package). The kit uses `--abandoned=report` in CI and `composer qa`.
- A hook "does nothing" on Windows: check the `.sh` files have LF line endings (`.gitattributes`
  from the kit enforces it) and that `bash` is on PATH (WSL or Git Bash).

## Settings you may want (personal, not committed)

`.claude/settings.local.json` (copy from `settings.local.example.json`):
- `CLAUDE_KIT_EXEC`: container prefix for Sail/Docker.
- `CLAUDE_KIT_PEST_ARGS`: e.g. `--parallel` once the suite is large.
- `CLAUDE_KIT_GATE`: `off` for a docs-only session (CI still checks).
- `CLAUDE_KIT_PHPSTAN_MEMORY`: raise if PHPStan runs out of memory.

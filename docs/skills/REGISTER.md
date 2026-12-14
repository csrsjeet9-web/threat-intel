# Skills register

Source: `docs/MASTER.md` §13 (rules SK-01 to SK-06). Candidates: `docs/research/github-skills.md`.
To add a skill, run prompt E6 in `docs/MASTER-PROMPT.md`: Claude proposes and vets, the owner runs the
pinned install command, then the entry is added here. A skill not listed here is not installed or used
for this project's work (master prompt rule 9c).

## Rules (summary of MASTER §13)
- **SK-01 Vet before install:** read the whole SKILL.md and every bundled script, hook, MCP server and
  `bin/` file; record repo, commit SHA, licence, what it runs and network calls below; the owner approves.
- **SK-02 Pin and freeze:** install from a tag or commit, never `main`; auto-update off for third-party
  marketplaces; updates reviewed as a diff.
- **SK-03 Prefer prompt-only skills:** scripts, hooks or MCP servers need a stronger review; reject any
  skill that disables TLS checks, reads `.env` or secrets, or calls unknown hosts.
- **SK-04 Guard rails still apply:** a skill cannot loosen `.claude/settings.json` permissions or hooks.
- **SK-05 Relevance only:** tied to a stage or module of this app; domain collections are read as
  references and rewritten into project skills.
- **SK-06 Own project skills:** built with skill-creator, no scripts, no network calls, kept in
  `.claude/skills/`, reviewed in PRs and tested on a sample task.

## Register
"Runs" is what the skill bundles (all 20 are prompt-only: every file is Markdown, no scripts, hooks,
MCP servers or `bin/`). "Network calls" are the commands or tools the instructions tell Claude to run
that reach the network; these still go through the permission rules and hooks (SK-04). Pinned commit
is the app commit that added the skill. Kit skills marked "manual" have `disable-model-invocation: true`
(they run only when typed as `/name`).

| Skill | Source repo | Pinned tag / commit SHA | Licence | Runs (scripts, hooks, MCP, bin) | Network calls | Stage / module it serves | Vetted by, date | Approved by, date | Status |
|---|---|---|---|---|---|---|---|---|---|
| spec | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only; manual) | none | 1 Spec | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| design | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only; manual) | none | 2 Design | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| tasks | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only; manual) | none | 3 Tasks | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| implement-task | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only; manual) | Boost `search-docs` (Laravel's hosted docs API) | 4 Implement | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| verify | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only) | `composer audit`, `npm audit` (advisory databases); `npx playwright test` only if e2e tests exist | 5 Verify | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| dod | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only) | `composer audit`, `npm audit` | 7 PR | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| release | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only; manual) | `gh run list`, `gh pr list`, `gh release create/view`, `gh attestation verify` (GitHub API); `composer audit`, `npm audit` | 8 Release | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| risk-review | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only) | none | All stage gates | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| security-check | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only) | `gh run list` (GitHub API); `composer audit`, `npm audit` | 6 Review | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| threat-model | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only; manual) | none | 2 Design | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| sbom | php-claude-code kit (kit zip) | 5e352e1 | not stated | none (Markdown only) | `npx --yes @cyclonedx/cyclonedx-npm@7.0.1` (downloads and runs a pinned npm package); `syft` and `osv-scanner` only if installed (osv-scanner queries osv.dev); `composer audit`, `npm audit` | 8 Release; TV-08 | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| livewire-development | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Boost `search-docs` | 4 Implement (Livewire) | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| fluxui-development | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Boost `search-docs`; icon-site links only (heroicons.com, lucide.dev), not fetched | 4 Implement (UI) | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| fortify-development | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Boost `search-docs` | 4 Implement (auth) | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| pennant-development | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Boost `search-docs` | 4 Implement (TI-52 module flags) | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| tailwindcss-development | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Boost `search-docs` | 4 Implement (UI) | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| laravel-best-practices | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Boost `search-docs`; `composer audit`; `example.com` URLs are code samples only | 4 Implement, 6 Review | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| testing-best-practices | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Boost `search-docs`; laravel.com and pestphp.com doc links only, not fetched | 4 Implement (tests) | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| infer-conventions | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only; manual) | Boost `search-docs` | Onboarding / conventions | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |
| deploying-to-cloud | laravel/boost (`boost:install`) | a59b72b | MIT | none (Markdown only) | Tells Claude to `npm install -g @laravel/cloud-cli` (or `npx -y`) and run `cloud ...` commands against Laravel Cloud; may suggest `composer require league/flysystem-aws-s3-v3` | Release / hosting, only if Laravel Cloud is chosen | repo owner, 2026-12-13 | repo owner, 2026-12-13 | installed |

Notes from vetting:
- **deploying-to-cloud:** installs a global CLI and a Composer package if followed. Neither is named in
  MASTER.md, so both need owner approval first (master prompt rule 7). Hosting isn't chosen yet (SK-05).
- **sbom:** `npx --yes` runs a package from npm. It is pinned to 7.0.1, matching SK-02's intent.
- **Boost `search-docs`:** sends the search query to Laravel's hosted docs API (MASTER §13). Queries
  must never contain secrets, feed data or anything above TLP:CLEAR.

Status values: proposed | approved | installed | rejected | removed.

## Rejected
| Skill | Source repo | Reason (SK rule) | Date |
|---|---|---|---|
| | | | |

# Security features: GitHub and the kit

Owner: <name>   Last reviewed: <YYYY-MM-DD>   Repo visibility: <public (kit default) | private>

One table of every security feature this project uses or could use: what it costs, the free fallback,
and how to switch it on. Claude Code runs the `gh` commands only after you approve each one (they are
`ask` rules); **you** do `gh auth login` yourself (prompt G2). Commands marked [untested] were written
from GitHub's documentation and not run while building the kit (no GitHub login was available).

`R=OWNER/REPO` in the commands below.

## 1. Availability and cost (checked against GitHub docs, Nov 2026; re-check pricing before buying)
"Secret Protection" and "Code Security" are the two paid GitHub Advanced Security products for
private/internal repositories (sold per active committer per month, on Team or Enterprise plans).

| # | Feature | Public repo | Private repo | Free fallback for private repos | In the kit |
|---|---|---|---|---|---|
| F1 | Dependency graph | free | free | | used by Dependabot and SBOM export |
| F2 | Dependabot alerts | free | free | | G5 |
| F3 | Dependabot security updates (PRs for vulnerable deps) | free | free | | G5 |
| F4 | Dependabot version updates | free | free | | `.github/dependabot.yml` (composer, npm, github-actions, cooldown) |
| F5 | Secret scanning (provider patterns, alerts) | free, automatic | **Secret Protection** (org repos); none for user-owned private repos | `gitleaks` job in security.yml (+ optional pre-commit) | G5, security.yml |
| F6 | Push protection (block pushes containing secrets) | free, on by default for users | **Secret Protection** | gitleaks pre-commit hook on each machine | G5 |
| F7 | Code scanning with CodeQL (javascript-typescript, actions; **no PHP**) | free | **Code Security** | Semgrep CE with `--error` (log only) | security.yml `codeql` (advanced setup) |
| F8 | Code scanning: third-party SARIF upload (Semgrep, OSV) | free | **Code Security** | findings fail the job instead (PRIVATE_REPO=true) | security.yml `semgrep`, `osv-scan` |
| F9 | Copilot Autofix for code scanning alerts | free (CodeQL alerts) | **Code Security** | fix by hand through the B1 prompt | turn on in Settings |
| F10 | Dependency review (block PRs adding vulnerable deps) | free | **Code Security** | `osv-scan` + `deps-audit` on PRs | security.yml `dependency-review` |
| F11 | Private vulnerability reporting | free | not available | security.txt + SECURITY.md email | G5, SECURITY.md |
| F12 | Repository security advisories (draft, private fork, CVE request) | free | available for coordinating fixes; CVE requests are for public repos [check] | | VULN-MGMT.md section 6 |
| F13 | Rulesets / branch protection (required PR + checks, no force push) | free | **GitHub Pro/Team** or higher | local `pre-push` discipline only; the kit's deny rules on force-push | G6 |
| F14 | Environments with secrets, required reviewers, branch policy | free | **Pro/Team** or higher (reviewers: check your plan) | repo-level secrets, manual deploys | G7 |
| F15 | Artifact attestations (build provenance, SBOM) | free | **Enterprise Cloud** | attach SBOMs + SHA-256 checksums to the release | security.yml `release-assets` (ENABLE_ATTESTATIONS) |
| F16 | Dependency-graph SBOM export (SPDX) | free | free | CycloneDX from security.yml `sbom` | `gh api .../dependency-graph/sbom/generate-report` |
| F17 | Security overview / secret risk assessment | org level | org level (risk assessment is free for orgs) | | optional |
| F18 | 2FA for all contributors | free | free | | Settings > Password and authentication |
| F19 | CODEOWNERS | free | free (enforced via ruleset: needs F13) | | `.github/CODEOWNERS` |

**Private-repo trade-off in one line:** on GitHub Free a private repo keeps Dependabot (F1-F4) but loses
secret scanning, push protection, CodeQL, SARIF, Autofix, dependency review, private vulnerability
reporting, rulesets, environment protections and attestations. The kit keeps working (gitleaks,
Semgrep and OSV fail the job instead of uploading), but nothing stops a direct push to main.
Set `gh variable set PRIVATE_REPO --body true` so security.yml switches to the fallbacks; add
`GHAS_CODE_SECURITY=true` only if you buy Code Security.

## 2. Switching it on with `gh` (prompt G5 runs these one at a time, after your OK)
```bash
R=$(gh repo view --json nameWithOwner --jq .nameWithOwner)
# F2, F3: Dependabot alerts and security updates [untested]
gh api -X PUT "repos/$R/vulnerability-alerts"
gh api -X PUT "repos/$R/automated-security-fixes"
# F5, F6: secret scanning + push protection (public repos; private needs Secret Protection) [untested]
gh api -X PATCH "repos/$R" --input - <<'JSON'
{"security_and_analysis":{"secret_scanning":{"status":"enabled"},"secret_scanning_push_protection":{"status":"enabled"}}}
JSON
# F11: private vulnerability reporting (public repos) [untested]
gh api -X PUT "repos/$R/private-vulnerability-reporting"
# Merge settings: squash only, delete branches after merge [untested]
gh api -X PATCH "repos/$R" -F delete_branch_on_merge=true -F allow_merge_commit=false \
  -F allow_squash_merge=true -F allow_rebase_merge=false -F allow_auto_merge=false
# Read everything back
gh api "repos/$R" --jq '.security_and_analysis'
gh api "repos/$R/private-vulnerability-reporting" --jq .enabled
```
- **F7 CodeQL:** the kit uses *advanced setup* (the `codeql` job). If you prefer *default setup*
  (Settings > Code security > CodeQL analysis > Default), delete the `codeql` job first, because GitHub
  rejects advanced-setup results while default setup is on. API form [untested]:
  `gh api -X PATCH "repos/$R/code-scanning/default-setup" -f state=configured -f query_suite=extended`.
- **F9 Copilot Autofix:** Settings > Code security > Code scanning > Copilot Autofix (on by default for
  public repos where CodeQL runs). Review every suggested fix like any other PR.
- **F13 Ruleset:** only after `ci` and `security` have run once (check names must exist). Prompt G6 writes
  `ruleset-main.json`: required PR (0 approvals while you work alone: GitHub does not let authors
  approve their own PRs), squash only, required checks `quality`, `gitleaks`, `semgrep`, `deps-audit`,
  `governance`, plus the `osv-scan / ...` and `codeql (...)` names exactly as the PR checks list shows them;
  no deletion, no force push, no bypass actors.
- **F14 Environment:** `production` with you as required reviewer and `main` as the only deployment
  branch (G7). Secrets are set by you, one by one: `! gh secret set NAME --env production`.
  `gh secret set -f .env` is denied and blocked by a hook.
- **F15 Attestations:** `gh variable set ENABLE_ATTESTATIONS --body true`; verify a release with
  `gh attestation verify dist/app-vX.Y.Z.tar.gz -R "$R"`.
- **F18 2FA:** your account settings (not scriptable).

## 3. Kit jobs and what each maps to
| Job (security.yml / ci.yml) | Feature | Standards hook (docs/STANDARDS.md in the kit) |
|---|---|---|
| quality (ci.yml) | tests, PHPStan, Pint, Rector, composer audit, front-end build | SSDF PW.7/PW.8, ISO 27001 A.8.28/8.29 |
| gitleaks | F5/F6 fallback and second opinion | A.8.4, SSDF PS.1 |
| semgrep | F8 (PHP SAST, since CodeQL has no PHP) | PW.7, Top 10:2025 A05 |
| codeql | F7 (JS in resources/js; workflow files) | PW.7, A03/A08 |
| osv-scan, deps-audit | F2 second opinion, scheduled weekly | RV.1, A.8.8 |
| dependency-review | F10 | RV.1, A03 |
| workflow-lint | actionlint + SHA-pin check | A03, SLSA |
| governance | docs-lint (security.txt, policy files) + risk-gate | RFC 9116, ISO 31000 |
| sbom, release-assets | F15/F16, SBOM on every main push and release | SSDF PS.3, CRA Annex I, 2026 SBOM minimum elements |
| zap-baseline (optional) | DAST, passive | A.8.29, SAMM Security Testing |

## 4. Additional items (extend here)
Space for project- or client-specific controls, for example from a reference application package.
Keep the same columns so the table above stays the single list.

| # | Feature / control | Source | Public repo | Private repo | Fallback | How enabled | Evidence |
|---|---|---|---|---|---|---|---|
| X1 | | | | | | | |

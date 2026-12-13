# Blueprint: building PHP apps with Claude Code, structured so the result matches what you intended

Version 2 (2026-11-22). This version adds:
- the software-engineering, secure-development and risk standards;
- a GitHub repo and Supabase database set up by Claude Code;
- the UI tooling (UI/UX Pro Max, Motion, 21st.dev);
- SBOMs and code security (CodeQL and others);
- built-in ABAC with access lists;
- a complete admin panel.

Everything is PHP and Laravel. It's based on:
- 22 analysed YouTube videos (from 47 candidates);
- official Claude Code, Laravel, GitHub and Supabase documentation;
- about 45 GitHub repos;
- the current editions of the standards (checked 2026-11-22).

Every part of the kit was built and tested in a sandbox. See `kit/docs/VERIFIED.md`.

## The one idea that matters
Claude Code gets the outcome right when:
1. **Your intent is written down** as numbered, checkable acceptance criteria before any code exists.
2. **Every criterion has a test.**
3. **Machines, not prose, enforce the rules.** Hooks block bad actions, a quality gate won't let Claude finish while checks fail, and CI plus a human approval guard every merge.

## Stack (all PHP / Laravel)
| Layer | Pick |
|---|---|
| Framework | **Laravel 13**, PHP 8.3+, **Livewire starter kit** (Blade, Livewire 4, Alpine, Flux, Tailwind 4) |
| Admin | **Filament 5** at `/admin` (built-in module) |
| Access control | **ABAC + per-record access lists** (built-in module, no external service) |
| Database | **Supabase Postgres**: Laravel connects through the session pooler (port 5432, SSL). Laravel migrations own the schema. Supabase's public Data API is switched off, with tables in a private schema. |
| Agent context | **Laravel Boost** MCP; Supabase MCP **read-only, dev project only** |
| Quality | Pest 4, PHPStan 2 + Larastan (level 8), Pint, Rector |
| UI | **UI/UX Pro Max** skill (pinned; its paid-API sub-skills are removed) + Anthropic's frontend-design skill. **Motion** uses its plain-JS version called from Alpine and respects reduced-motion. **21st.dev** components are React, so they serve as design references that get rebuilt in Blade (the free plan allows 2 code retrievals a day). |
| Repo | **Public GitHub repo** (the security features are free there), set up by Claude Code with `gh` after you log in yourself |
| Windows | WSL2 (Ubuntu) with PHP, Composer, Node 22+, gh and Claude Code inside it |

## Workflow and gates
The full method is in `kit/docs/WORKFLOW.md`; every stage has a paste-ready prompt in `kit/docs/PROMPTS.md`.

| # | Stage | Main outputs | Standards it serves |
|---|---|---|---|
| 0 | Brief, setup | Brief, APPLICABILITY.md, risk register opened, AI-use policy | 12207/15288 agreement and planning; ISO 31000 context |
| 1 | Spec | SPEC.md: EARS criteria, each with a source; ASVS 5.0 IDs; ISO 25010 quality requirements; access rules | 29148; 25010; SSDF PW.1; ASVS |
| 2 | Design (plan mode) | DESIGN.md (schema first), THREATS.md (STRIDE + LINDDUN), DPIA if personal data, risks updated | 12207 architecture/design; SSDF PW.1; ISO 27001 A.8.25–8.27; PDPA |
| 3 | Tasks | TASKS.md: small tasks, each naming its tests | 12207 implementation planning |
| 4 | Implement | Test-first, one task per session; Stop gate = Pint + PHPStan + Pest | SSDF PW.5–PW.8; A.8.28 secure coding |
| 5 | Verify | VERIFY.md: evidence for every criterion | 12207 verification; 29119 |
| 6 | Review | REVIEW.md: spec, security (ASVS / Top 10:2025) and simplifier reviews | SSDF PW.7; A.8.29 |
| 7 | PR, CI, merge | CI quality and security jobs green; ruleset requires a PR; human merge | A.8.32 change management |
| 8 | Release | CycloneDX SBOMs (Composer + npm), checksums, optional attestation, VEX, release checklist | SBOM 2026 minimum elements; SLSA; CRA readiness |
| 9 | Operate and learn | Vulnerability triage (CVSS 4 + EPSS + CISA KEV, SLA tiers), incident and breach register, continuity and backups, lessons → new rules or tests | ISO 29147/30111; PDPA breach 72 h; ISO 31000 monitoring |

The traceability matrix (stage → clauses → evidence file → automated check) is in `kit/docs/STANDARDS.md`. It covers:
- ISO/IEC/IEEE 12207 (2026 edition) and 15288:2023, 29148, 25010:2023, 29119 and ISO/IEC 5055;
- NIST SSDF 800-218 v1.1, and the v1.2 draft's guidance on AI agents;
- OWASP SAMM v2, ASVS 5.0.0 and Top 10:2025;
- ISO/IEC 27001/27002 development controls, 27034, 29147 and 30111;
- ISO 31000, 27005 and 16085;
- SPDX (ISO/IEC 5962), CycloneDX (ECMA-424) and SLSA 1.2;
- the EU Cyber Resilience Act;
- ISO/IEC 42001 for AI use;
- Malaysia's PDPA (2024 amendments) and Cyber Security Act 2024.

ISO standards are paid documents: the kit cites only clause numbers and titles, in its own words. Two are still drafts (the new ISO 31000 and 29148), so wait before buying those.

## Security built in
- **Templates (18):**
  - threat model (system-wide and per feature), risk register (md + yaml, the ISO 31000 process);
  - ASVS L2 checklist annotated for Laravel;
  - vulnerability management, SECURITY.md + security.txt, OpenVEX;
  - DPIA (PDPA), incident response + breach register;
  - AI-use policy, suppliers, release checklist, continuity;
  - lessons learned, SAMM self-assessment.
- **GitHub security features** (`template/docs/security/SECURITY-FEATURES.md`):
  - CodeQL for JavaScript and the Actions workflows (CodeQL can't scan PHP, so Semgrep `p/php` covers it with SARIF upload);
  - secret scanning with push protection;
  - Dependabot alerts and updates, dependency review;
  - private vulnerability reporting, rulesets.
  All are free on public repos. Each has a free fallback for private repos: Gitleaks, Semgrep, OSV-Scanner and `composer`/`npm audit`.
- **CI (`security.yml`):** Semgrep, CodeQL, Gitleaks, OSV-Scanner, audits, dependency review, CycloneDX SBOMs, optional attestation and a ZAP baseline scan.
  - Every action is pinned to a commit SHA, after the 2026 Trivy action tag hijack.
  - Docs-lint and risk-gate jobs fail a PR if the risk register or security files are stale.
- **Claude Code guard rails:** permissions (134 allow / 70 ask / 76 deny) and hooks that:
  - block database wipes, `.env` reads, `gh auth token`, `gh pr merge`, `supabase db push`, and `shadcn --overwrite`;
  - guard tests from being deleted or skipped;
  - run Pint on every edit and the quality gate at the end.

## Built-in modules
- **ABAC + access lists** (`kit/docs/ACCESS-CONTROL.md`):
  - Rules use attributes of the user, the record, the action and the environment.
  - They're stored as safe JSON conditions; nothing is ever executed as code.
  - Per-record sharing works with users, roles or groups, with expiry, and sharers can't grant more than they hold.
  - Deny always wins and the default is deny; tenant isolation is guaranteed.
  - List pages are filtered in SQL, with the same rules as the permission checks.
  - The audit trail is append-only.
  - Optional Postgres row-level security for Supabase.
  - Tenancy is on by default; single-tenant apps set `ABAC_TENANCY=false`.
  - Built to NIST 800-162/178 and ASVS V8; tested on SQLite and PostgreSQL 16.
- **Admin panel** (`kit/docs/ADMIN-PANEL.md`):
  - Filament 5. Every action is an ABAC decision.
  - MFA is required (TOTP or email codes); four least-privilege admin roles.
  - **Accounts:** invite, suspend, unlock, reset MFA, sessions, API tokens, and time-limited, audited impersonation.
  - **Access control:** the policy editor and a simulator that explains decisions, plus groups and access lists.
  - **Configuration and customisation:** typed settings (secrets encrypted and write-only), Pennant feature flags, and branding shared with the main app.
  - **Communication:** safe email templates with preview.
  - **Monitoring:** audit and decision log viewers with CSV export, a security dashboard, maintenance mode and backup status.
  - Every write needs a reason and is logged.

## GitHub and Supabase, done by Claude Code
Prompts G1–G10 and SB1–SB5 are in PROMPTS.md.
- **You do:**
  - `gh auth login`;
  - create the Supabase project;
  - paste connection values into `.env`, never into chat.
- **Claude Code does:**
  - creates the repo and the ruleset (require a PR and the `quality` check, no force push);
  - sets up Dependabot, the security features, CODEOWNERS and the issue forms;
  - sets Laravel's database config for Supabase, with the private schema and default grants revoked;
  - adds a weekly backup job, because the free tier has no backups and pauses after 7 idle days.

## How to start
1. Follow `kit/docs/SETUP.md` (WSL2 and the tools; installs are steps you choose to run).
2. Create the app with the Livewire starter kit, then install Boost.
3. Run `kit/scripts/install-kit.sh myapp`. It renames `claude-config` → `.claude` and adds the `.github`, `.mcp.json` and `.well-known` files.
4. Install the ABAC module, then the admin panel, each with its `INSTALL.md`.
5. Open Claude Code and follow PROMPTS.md from P1. Work through the G and SB prompts for GitHub and Supabase.

## Not yet tested
Each of these was built and checked in the sandbox, but has not run for real:
- anything on live GitHub or Supabase (Actions runs, `gh` commands, Supabase CLI and MCP);
- a live Claude Code session loading the kit;
- Windows/WSL2 and `install-kit.ps1`;
- browser tests (Pest browser and axe; the install was blocked);
- Semgrep and OSV-Scanner lookups (their servers were unreachable);
- the admin panel's browser MFA screens;
- real email delivery.

Everything else that ran is in `kit/docs/VERIFIED.md`.

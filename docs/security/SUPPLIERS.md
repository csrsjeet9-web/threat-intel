# Suppliers and key components

Owner: <name>   Last reviewed: <YYYY-MM-DD>   (ISO/IEC 27001:2022 A.5.19-5.23; SSDF PW.4)

Review each row yearly and when a supplier changes terms, region or ownership. The SBOM
(`security.yml` `sbom` job) is the full component list; this page covers services and the
components we depend on most.

## Services
| Service | Purpose | Data shared | Region | Contract / DPA | Attestation | Plan / cost | Exit plan | Review |
|---|---|---|---|---|---|---|---|---|
| Anthropic (Claude Code) | AI coding assistant | source code, specs, test output (no PII, no secrets) | US | <commercial terms / DPA link> | <SOC 2 / ISO 27001 per trust page> | <plan> | other tools; the workflow is tool-agnostic | |
| GitHub | code, CI, security scanning | source code, CI logs | US | GitHub terms / DPA | SOC 2 | Free (public repo) | git remote elsewhere | |
| Supabase | Postgres database (+ storage?) | all app data | <region> | Supabase DPA | SOC 2 | Free: no backups, pauses after 7 idle days | `pg_dump` / weekly dump; any Postgres host | |
| <Host> | runs the app | all app data in transit | | | | | | |
| <Mail provider> | transactional mail | email, name | | | | | | |
| Have I Been Pwned (Pwned Passwords API) | breached-password check | 5-char SHA-1 prefix | | public API | n/a | free | drop `uncompromised()` | |
| 21st.dev (optional) | UI component search/retrieval | search terms; design context if enabled | | 21st terms | | Free: 2 retrievals/day | design reference only; port by hand | |
| Packagist / npm registry | package distribution | package names, IPs | | | | free | mirrors | |

## Key components (licence and maintenance)
| Component | Version (lockfile) | Licence | Why we trust it | Notes |
|---|---|---|---|---|
| laravel/framework | | MIT | official | |
| livewire/livewire | | MIT | official Laravel starter kit | |
| livewire/flux (free components only) | | MIT | official Livewire UI kit | Flux Pro (paid) not used |
| alpinejs (bundled with Livewire) | | MIT | | |
| laravel/fortify | | MIT | auth backend of the starter kit | |
| motion (vanilla `animate`/`inView`) | | MIT | | Motion+ (paid) not used |
| filament/filament (admin, if added) | | MIT | | |
| Designs ported from 21st.dev / shadcn | per component | per author | | rewritten as Blade; logged in docs/ui/THIRD-PARTY-COMPONENTS.md |
| GitHub Actions used in CI | pinned SHAs | | first-party or well-known | Dependabot `github-actions` keeps pins current |

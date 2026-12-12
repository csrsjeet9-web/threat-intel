# GitHub Agent Skills for the Threat Intel Live Updates app

Researched 2026-12-12 with WebSearch and WebFetch. The GitHub API (`gh api`) was blocked in this session, so star counts come from cached GitHub pages (fetched Oct to Dec 2026) and **last-commit dates could not be read**. Treat them as rough figures.

Legend: **[V]** = the repo page or official doc was fetched and the facts checked. **[?]** = seen only on a skill directory (skills.sh, claudeskills.info, tessl), not on the repo itself.
Stage: **Build** = helps Claude Code write, test or review the app. **Runtime** = useful as a pattern or reference for the app's own AI module (summaries, IOC extraction, triage).

## 1. Official and vendor skills (install these first)

| Repo / source | Skill(s) | What it does | Licence | Stars | Scripts / network | Relevance |
|---|---|---|---|---|---|---|
| [V] github.com/anthropics/skills | `example-skills`: frontend-design, skill-creator, webapp-testing, mcp-builder, doc-coauthoring and others. `document-skills`: pdf, docx, xlsx, pptx. `claude-api` | Anthropic's reference skills. skill-creator is for writing your own skills (for example a `laravel-threat-intel` house skill). webapp-testing drives Playwright | Apache-2.0 for many skills (no repo-wide licence shown); doc skills Apache-2.0 | ~198k | Some skills bundle Python scripts (webapp-testing, doc skills). Anthropic marks the repo "demonstration/educational" | High (Build): skill-creator, frontend-design, webapp-testing. Med (Runtime): claude-api, for the AI module |
| [V] github.com/anthropics/claude-code-security-review | `/security-review` command and GitHub Action | Claude reviews a PR diff for vulnerabilities. Already built into Claude Code as `/security-review` | MIT | ~6.7k | The Action calls the Claude API. README warns it is **not hardened against prompt injection**: run it only on trusted PRs | High (Build), as a PR gate |
| [V] laravel/boost (MIT, ~3.7k) and Laravel 13 Boost docs | Auto-installed skills: `livewire-development`, `pest-testing`, `tailwindcss-development`, `fluxui-development`, `volt-development`, `mcp-development`, `infer-conventions` and others. Packages can add their own through `resources/boost/skills/*/SKILL.md` | `php artisan boost:install` writes guidelines and skills for the agents you pick, matched to `composer.json`. Also runs an MCP server (`boost:mcp`) with DB schema/query, logs, last error, browser logs and Search Docs | MIT | ~3.7k | **Search Docs calls Laravel's hosted docs API** (sends queries out). The DB Query tool can reach your Supabase DB, so give it a read-only role | **High (Build)**: core of the Laravel 13 / Livewire 4 / Pest workflow |
| [V] Filament docs (filamentphp.com/docs/5.x/introduction/ai) | `filament-development` (free, installed through Boost). Filament Blueprint (paid): `planning-filament`, `reviewing-filament-plans`, `filament-security-audit` | Filament v5 conventions for resources, forms and tables. Blueprint adds planning and a security audit of the panel | Free skill ships with Filament (MIT). Blueprint is commercial | n/a | Installed through Boost; no scripts noted | **High (Build)** |
| [V] github.com/supabase/agent-skills | `supabase`, `supabase-postgres-best-practices` | Supabase products, CLI/MCP, auth and migrations; Postgres performance rules in 8 categories (indexes, RLS, connections and more) | MIT | ~2.9k | A `scripts/` folder holds release build tooling only. Install with `npx skills add` or `claude plugin marketplace add supabase/agent-skills` | **High (Build)**: postgres-best-practices especially; the JS-client parts matter less in a Laravel app |
| [V] github.com/trailofbits/skills | 44 plugins, including static-analysis (Semgrep/CodeQL/SARIF), semgrep-rule-creator, insecure-defaults, sharp-edges, differential-review, supply-chain-risk-auditor, variant-analysis, fp-check, **yara-authoring**, vulnerability-triage-brocards, mutation-testing, property-based-testing | Security audit workflows from a security firm | **CC-BY-SA-4.0** (share-alike: watch this if you copy text into your own skills) | ~7.6k | Several call local tools (semgrep, codeql, yara). supply-chain-risk-auditor covers npm/PyPI/Go, **not Composer** | **High (Build)**: security review and Semgrep for PHP. Med (Runtime): yara-authoring as a reference for the app's YARA rule view |
| [V] github.com/CycloneDX/skills | CycloneDX spec skill (`cyclonedx-spec.skill`) | Bundles the CycloneDX 1.6/1.7 schemas, OWASP guides, SBOM/VEX/VDR overviews and examples | Apache-2.0 | ~33 (new) | No scripts; reference files only. Low risk | **High (Build + Runtime)** for the SBOM/VEX features |

## 2. Laravel / PHP community skills

| Repo | Skill(s) | What it does | Licence | Stars | Scripts / network | Relevance |
|---|---|---|---|---|---|---|
| [V] github.com/olakunlevpn/olakunlevpn-filament-skills | Filament skill (SKILL.md + REFERENCE.md) | Filament **v5** resources, tables, actions, widgets, multi-tenancy, Pest and Livewire tests, Livewire 4 notes | MIT | ~25 (1 commit) | None seen | Med (Build): use only if the official `filament-development` skill falls short |
| [?] github.com/jeffallan/claude-skills | `laravel-specialist` (plus many other language skills) | Laravel 12+ with Eloquent, Sanctum, Horizon, Livewire and Pest templates | Not shown | ~12.7k | Snyk audit "Warn" on skills.sh | Low to Med: overlaps Boost; may lag behind Laravel 13 |
| [V] (via dev.to article) github.com/nasrulhazim/agent-skills | pest-testing, code-quality, php-best-practices, livewire-flux, ci-cd-pipeline and others (14) | A Laravel developer's personal skill set | Not stated | ? | Installed with **`curl \| bash` install.sh** into `~/.claude/skills`: avoid that, copy single folders instead | Low to Med |
| [V] (listed in VoltAgent) testmu-ai/phpunit-skill, laravel-dusk-skill; getsentry/sentry-php-sdk | Testing and Sentry setup | Dusk/PHPUnit test generation; Sentry for Laravel | ? | ? | ? | Low (Pest + Boost already cover this) |

## 3. Security, threat-modelling and OWASP skills

| Repo | Skill(s) | What it does | Licence | Stars | Scripts / network | Relevance |
|---|---|---|---|---|---|---|
| [V] github.com/agamm/claude-code-owasp | `owasp-security` | OWASP Top 10:2025, ASVS 5.0, LLM Top 10 (2026), Agentic AI security; notes for 20+ languages including PHP | MIT | ~431 | Has `scripts/` and `evals/` folders (contents not checked). Plugin: `/plugin marketplace add agamm/claude-code-owasp` | **High (Build)**. Med (Runtime): the LLM and agentic guidance covers the AI module |
| [?] github.com/unitoneai/securityskills (originally bobmatnyc/claude-mpm-skills) | `threat-modeling` (STRIDE), `sbom-analysis` | Structured STRIDE threat model from a design, API spec or code | Not shown | ~127 | Passed the Socket/Snyk/Gen checks on skills.sh | Med (Build): threat model of the ingestion pipeline and Reverb channels |
| [V] (listed in BehiSecc/awesome-claude-skills) BehiSecc/VibeSec-Skill | VibeSec | Secure-coding guardrails for web apps | ? | ? | ? | Low to Med |
| [?] Many other `threat-modeling` skills seen on skills.sh (melodic-software, rjmurillo, tyler-r-kendrick, lyndonkl, awesome-copilot `threat-model-analyst`) | | Overlapping STRIDE prompts | mixed | small | | Low: pick one at most |

## 4. Threat intel, CTI, OSINT, MISP, STIX, KEV/EPSS, Sigma

| Repo | Skill(s) | What it does | Licence | Stars | Scripts / network | Relevance |
|---|---|---|---|---|---|---|
| [V] github.com/mukul975/Anthropic-Cybersecurity-Skills (**not affiliated with Anthropic**, despite the name) | ~817 skills. Threat Intelligence (52): e.g. `collecting-threat-intelligence-with-misp`, `processing-stix-taxii-feeds`, `analyzing-threat-intelligence-feeds`, `modeling-threats-with-opencti`, `building-threat-intelligence-platform`. Vuln Mgmt (25). Supply chain (8), e.g. `generating-and-analyzing-sboms`. Detection: `building-detection-rules-with-sigma` | Broad SOC/CTI how-tos | Apache-2.0 | ~33.7k | **Many skills bundle `scripts/`** (PyMISP etc.). The MISP skill's example uses `ssl=False` and clones misp-docker: **review before use** | **Med to High (Runtime reference)**: domain knowledge for MISP/STIX/TAXII/feeds/Sigma. Copy ideas into your own skill rather than installing all 800 |
| [V] msaad00/agent-bom (`integrations/openclaw/vulnerability-intel/SKILL.md`) | `vulnerability-intel` | Checks packages/SBOMs against OSV, GHSA, NVD, **EPSS, CISA KEV** | Apache-2.0 (per skill metadata) | ? | **Needs the `agent-bom` Python package and makes network calls** to public APIs (an offline mode exists) | Med (Runtime pattern for CVE/KEV/EPSS enrichment); Low as a Build skill |
| [?] github.com/masriyan/claude-code-cybersecurity-skill | `Threat Intelligence & CTI` | Intelligence cycle, IOC normalising, STIX/TAXII, MISP | ? | ~12 | ? | Low to Med |
| [?] github.com/sherifeldeeb/agentskills | `threat-intelligence` | IOC extraction and dedupe, actor profiling, ATT&CK mapping (uses a `cti_utils` Python module) | ? | ~6 | Bundles Python | Low (Runtime idea source) |
| [?] Liberty91 CTI skills (78 skills, per a Feedly article; repo linked from liberty91.com/cti-skills) | TTP extraction, STIX bundles and more | CTI analyst workflows | ? | ? | ? | Med: worth a look; repo not checked |
| [?] aiskillstore/marketplace `detection-sigma`; briiirussell/cybersecurity-skills `siem-detection` | Sigma rule writing | | ? | ? | ? | Low to Med (Runtime: Sigma viewer/validator) |

## 5. UI/UX and lists

| Repo | Notes | Licence | Stars | Scripts / network | Relevance |
|---|---|---|---|---|---|
| [V] github.com/nextlevelbuilder/ui-ux-pro-max-skill (already in use) | Design system generator: styles, palettes, font pairs, UX rules, stack guides | MIT | ~160k | Bundles stdlib-only Python `scripts/search.py`; README says no network calls (the optional npm CLI install does use the network) | High (Build), already adopted |
| [V] VoltAgent/awesome-agent-skills | 1,000+ curated entries incl. Anthropic, Supabase, Trail of Bits, Cloudflare security-audit | MIT | ~37.9k | List only; no review process stated | Discovery only |
| [V] BehiSecc/awesome-claude-skills | Security section: VibeSec, OWASP, ffuf, ToB, varlock and others | not shown | ~10.3k | List only | Discovery only |
| [?] travisvn/awesome-claude-skills, ComposioHQ/awesome-claude-skills, hesreallyhim/awesome-claude-code | Popular lists | | | | Not fetched this session |

## How Claude Code loads skills ([V], code.claude.com docs)

- **Project:** `.claude/skills/<name>/SKILL.md`, committed to the repo. **Personal:** `~/.claude/skills/`. **Plugin:** `<plugin>/skills/<name>/SKILL.md`, invoked as `/plugin:skill`.
- **Plugins:** `/plugin marketplace add owner/repo`, then `/plugin install <plugin>@<marketplace>` (shell: `claude plugin install … --scope project|user|local`). Project scope writes `.claude/settings.json`; each collaborator still installs once.
- **Other installers:** `npx skills add owner/repo` (skills.sh CLI), `gh skill install`, and Laravel's `php artisan boost:install` (writes skills for the agents you choose).
- Useful frontmatter: `allowed-tools`, `disable-model-invocation: true` (manual `/name` only), `paths`, `context: fork`.

## Security guidance (official + research)

- [V] Plugin security doc: a plugin "can execute arbitrary code on your machine with your user privileges". Hooks, monitors, MCP/LSP servers and `bin/` run **outside the sandbox and permission rules**. Read `hooks/hooks.json`, `.mcp.json` and `bin/` before installing. Run `claude --plugin-dir <dir> plugin details <name>` to list what a plugin contains.
- [V] Official marketplace names (e.g. `claude-plugins-official`, `anthropic-agent-skills`) count only when sourced from `github.com/anthropics/`. Third-party marketplaces have **auto-update off by default**: keep it off, so files you reviewed can't change underneath you. Pin with `owner/repo#tag`.
- [V] Skills doc: a project skill's `allowed-tools` applies even in untrusted folders. Review skills checked into repos. Admins can set `allowManagedPermissionRulesOnly` and `"disableSkillShellExecution": true`.
- [V] arXiv 2601.10338 ("Agent Skills in the Wild"): 26.1% of skills had at least one vulnerability. 5.2% showed likely-malicious patterns. Skills with bundled scripts were 2.12x more likely to be vulnerable. Security/red-team skills had the highest flag rate. OWASP also runs an "Agentic Skills Top 10" project.

## Recommended shortlist

1. **Build:** Laravel Boost (+ `filament-development`, `pest-testing`, `livewire-development`), supabase `postgres-best-practices`, anthropics `skill-creator` / `frontend-design` / `webapp-testing`, `/security-review`, ToB `static-analysis` + `insecure-defaults` + `differential-review`, `owasp-security`, ui-ux-pro-max (kept).
2. **Domain reference (read, do not bulk-install):** mukul975 MISP/STIX/TAXII/Sigma/SBOM skills, CycloneDX spec skill, agent-bom vulnerability-intel (KEV/EPSS pattern), ToB yara-authoring.
3. **Write your own** project skill (`.claude/skills/threat-intel-domain/`) with skill-creator: CVE/KEV/EPSS fields, STIX 2.1 object map, feed adapters, TLP handling. No bundled scripts, no network calls.

# Master prompt: build the Threat Intelligence Live Updates app with Claude Code

Version 2 (2026-12-12): the complete set. It covers the core app plus continuous enhancement: modules (TVM, AI threat intelligence, OSINT) and GitHub skills. It follows the same method as `kit/docs/PROMPTS.md`: one stage per session, checkpoints where you approve, and machines enforcing the rules.

## Order of use
1. Do the setup, then paste the master prompt (Stage 0).
2. Run stages S1–S8 for the core. Add E0 right after S3.
3. Write the project skills (E7). Use E6 whenever a GitHub skill is needed.
4. Add the modules with E2 (TVM), E4 (AI threat intelligence) and E5 (OSINT). Each one is an E1 run through the same stages.
5. Run E3 every month to pick the next improvements.

## Before you paste anything (you do these; Claude doesn't)
1. Do the setup in `kit/docs/SETUP.md`: WSL2, PHP 8.3+, Composer, Node 22+, gh, Claude Code.
2. Run `laravel new threat-intel` and pick the Livewire starter kit. Then `git init`, and commit.
3. Run `kit/scripts/install-kit.sh threat-intel`, install Laravel Boost, then install the ABAC module and the admin panel, following each `INSTALL.md`.
4. Copy `threat-intel/MASTER.md` to `docs/MASTER.md`, and the `threat-intel/research/` folder to `docs/research/`.
5. Run `gh auth login`, create the Supabase project, and put the API keys (NVD, OTX, abuse.ch, VulnCheck) into `.env` yourself. Never paste keys into chat.
6. Start `claude` in the app folder.

---

## THE MASTER PROMPT (paste once, at the start)

```
You are building the "Threat Intelligence Live Updates" app. docs/MASTER.md is the single source of
intent; CLAUDE.md, the .claude hooks and the kit docs define how we work. Follow them exactly.

Rules for the whole project:
1. Read docs/MASTER.md, CLAUDE.md, docs/research/*.md and the kit docs (WORKFLOW.md, ACCESS-CONTROL.md,
   ADMIN-PANEL.md) before each stage. Do not rely on memory of earlier sessions.
2. Work through the blueprint stages in order: 0 Brief -> 1 Spec -> 2 Design -> 3 Tasks -> 4 Implement
   -> 5 Verify -> 6 Review -> 7 PR -> 8 Release. Produce the stage's file, then STOP and wait for my
   "approved" before the next stage. Never skip a stage or merge two.
3. Every requirement keeps its TI-xx ID from MASTER.md. Everything you build must trace to an ID;
   if something isn't in MASTER.md, ask me instead of adding it.
4. Test first. Every TI ID gets at least one Pest test. Connectors are tested only against recorded
   fixtures in tests/Fixtures/<source>/ (never live calls in tests or CI), including one malformed
   and one oversize payload.
5. Security is non-negotiable: never fetch, resolve or render an IOC as a link; defang and escape all
   feed text; SSRF guard and host allowlist on every outbound request; ABAC check in every Livewire
   action, policy, query scope and broadcast channel; TLP matrix (MASTER.md §6) enforced; API keys
   only via encrypted write-only settings or .env, never read .env yourself.
6. Respect source licences (MASTER.md §3): store licence and attribution per source, block export
   where redistribution is forbidden, refuse non-commercial sources when APP_COMMERCIAL=true, store
   only headline + link + own-words summary for news, enter LinkedIn only as curated link-outs.
7. Ask, don't assume: if a source's URL, limit or terms is marked [K] or [?], write a one-off check
   command for me to run, or ask; never invent an endpoint, field name or package. Install no package
   that MASTER.md or I haven't named; propose it and wait.
8. Evidence over claims: when you say something passes, show the command and its output (counts, not
   full logs). Done means the Definition of Done in MASTER.md §9 is met.
9. Keep CLAUDE.md under 200 lines; add lessons there only when I agree.
9b. Build for growth (MASTER.md §11): core plus modules under app/Modules, extension contracts and
   domain events, Pennant flags per module, additive migrations only. Never hard-wire a feature
   into the core that belongs in a module.
9c. Skills: install or use only skills listed in docs/skills/REGISTER.md (MASTER.md §13); to add one,
   follow prompt E6 and let me run the install command.
10. If you are unsure, or two attempts fail, stop and tell me what you tried and what you need.

Start with Stage 0 now:
- Run php artisan about, vendor/bin/pest, vendor/bin/phpstan analyse, vendor/bin/pint --test and
  report the results.
- Confirm Boost (/mcp), the kit hooks (/hooks), the ABAC module and the admin panel are installed.
- Write docs/BRIEF.md (intent, users, roles, scope and out-of-scope, taken from MASTER.md §1),
  docs/APPLICABILITY.md (which standards apply; PDPA only if personal data) and open
  docs/risk/register.md with the first 10 risks (use MASTER.md §7 and §10).
- Write docs/ROADMAP.md: core phases A-C, then E0 module skeleton, E7 project skills, and the modules
  TVM -> AI -> OSINT -> backlog (MASTER.md §8, §11-§13), each with its ID prefix and status.
- List the open items from MASTER.md §10 as questions for me, each answerable in one word, with
  your recommendation marked.
Then STOP and wait for my approval.
```

**Expect:** four check results, an install checklist, four files, and 4–6 short questions (for example "Will the app be sold? yes / no (recommended: no for v1)").

**Check:** all checks are green and the brief matches what you intend. Answer the questions, then reply "approved".

---

## Stage prompts (each in a fresh session; start every one with: "Read docs/MASTER.md and CLAUDE.md first.")

### S1. Spec
```
Stage 1. Write docs/SPEC.md from MASTER.md §2: every TI-xx criterion in EARS form with its source
(MASTER.md section), the ASVS 5.0 L2 IDs that apply, the ISO 25010 quality targets, and the access rules
(roles, TLP matrix). Add a "Questions" list for anything ambiguous. Do not add requirements that are not
in MASTER.md. STOP for approval.
```
**Check:** every TI ID is present, the wording is testable, and nothing extra has been added.

### S2. Design (plan mode: press Shift+Tab twice)
```
Stage 2, plan mode. Produce docs/DESIGN.md: schema first (migrations as tables with columns, types,
indexes, partitions; MASTER.md §5), the SourceConnector interface and one worked connector (CISA KEV),
the job/queue/Horizon layout, scoring formula, Reverb channel names and their ABAC rules, Filament
resources, and the libraries to use (only those named in MASTER.md §4). Produce docs/THREATS.md (STRIDE +
LINDDUN, including MASTER.md §7) and update docs/risk/register.md. List decisions as ADRs. STOP.
```
**Check:** the schema covers all item tables with TLP and tenant columns; every Reverb channel has an ABAC rule; the threats include feed poisoning, XSS, SSRF, PoC malware and TLP leaks.

### S3. Tasks
```
Stage 3. Write docs/TASKS.md: small tasks (under ~300 changed lines each) in the build order of
MASTER.md §8 (Phase A first). For each task: TI IDs covered, files touched, tests to write first
(names), fixtures needed, and Done checks. STOP.
```

### S4. Implement (one task per session; repeat for each task)
```
Stage 4, task <T-nn> from docs/TASKS.md. Work test-first:
1. Write the failing Pest tests named in the task (and fixtures under tests/Fixtures/<source>/ — ask
   me to run the one-off fetch command to capture a real sample if needed; never invent payload fields).
2. Show the failing run. 3. Implement the minimum to pass. 4. Run pint, phpstan, pest; show counts.
5. Update VERIFY.md lines for the TI IDs covered. 6. Commit with a conventional message.
Stay inside this task. STOP when the Stop-hook gate passes.
```
**Check:** watch the first minute; the tests failed first and then passed; no unrelated files changed.

For a new connector, add this to the prompt:
```
Connector rules: implement SourceConnector; register in config/sources.php with min_interval, host
allowlist, licence (commercial?, redistribution?, attribution text) and Admiralty grade; rate-limit with
RateLimiter; ETag/If-Modified-Since; cursor stored per source; newer-wins upsert; aliases merged;
volume-anomaly check (TI-04); tests for normal, duplicate, older-update, malformed and oversize payloads.
```

### S5. Verify
```
Stage 5. Fill docs/VERIFY.md: for every TI ID, the test(s) proving it and the command output showing
them pass; plus quality targets (p95 query time on 1M seeded rows, Reverb latency) with how measured.
Mark any ID without evidence as FAILED. STOP.
```

### S6. Reviews (fresh session each)
```
Stage 6. Run three reviews into docs/REVIEW.md: (a) spec review: does the code meet each TI ID, nothing
extra; (b) security review against ASVS 5.0 L2, OWASP Top 10:2025 and THREATS.md, with special checks
for defanging/escaping, SSRF, ABAC on channels and Livewire actions, TLP enforcement, licence blocks;
(c) simplifier review. List findings by severity with file:line. Fix only after I approve the list.
```

### S7. PR and CI
```
Stage 7. Open a PR with the repo template; link TI IDs and VERIFY.md. Make the quality and security
jobs green (Semgrep, CodeQL, Gitleaks, OSV, audits, SBOM). Never skip or delete tests. Do not merge.
```

### S8. Release
Use the blueprint's SEC prompts (`kit/docs/PROMPTS.md`, SEC section) for the CycloneDX SBOMs, checksums, VEX, the release checklist and the SECURITY.md / security.txt files.

### GitHub and Supabase set-up
Use prompts G1–G10 and SB1–SB5 from `kit/docs/PROMPTS.md` before Stage 4, adding this line to SB:
```
Also enable pg_trgm and pg_partman; Redis is separate from Supabase (Horizon + Reverb).
```

---

## Continuous enhancement (repeat for every new capability)

### E0. Make the app module-ready (run once, right after Stage 3 of the core)
```
Read docs/MASTER.md §11. Add to DESIGN.md and TASKS.md: the module skeleton (app/Modules/<Name> with
service provider, migrations, routes, Livewire, Filament, policies, ABAC registration, config, tests,
MODULE.md), the extension contracts and domain events of TI-51 with versioning notes, Pennant flags
per module (TI-52), and an architecture test (Pest arch()) that forbids modules from using core
internals except contracts and events. Create a `php artisan make:ti-module <Name>` generator.
STOP for approval.
```

### E1. Add an enhancement or a new module
```
New enhancement: <describe it in plain words, e.g. "Threat and Vulnerability Management module">.
1. Read docs/MASTER.md (§11 rules, §12 backlog) and the existing modules' MODULE.md files.
2. Write docs/modules/<name>/SPEC.md: intent, users, EARS criteria with new IDs in this module's
   prefix (e.g. TV-xx), which core contracts/events it uses, ABAC resources/actions, TLP effects,
   data model, licences of any new source, risks. Ask me questions for anything unclear.
3. STOP for approval. Then continue through Design (plan mode), Tasks, Implement (one task per session,
   test first), Verify, Review, PR exactly as for the core, all behind the module's Pennant flag.
4. Update MASTER.md §12 status, CHANGELOG, risk register, THREATS.md and the SBOM.
Do not change core code unless a new contract or event is needed; if so, propose an ADR first.
```

### E2. Start the Threat and Vulnerability Management module
```
Run E1 for the TVM module using MASTER.md §12 Module 1 (TV-01 to TV-10) as the starting criteria.
Build order: asset inventory -> findings importers (SARIF, CycloneDX/VEX, Trivy/Grype/OSV, Dependabot,
then Nessus/OpenVAS/Qualys) -> dedupe into findings -> contextual score + SSVC -> SLA tiers -> workflow
and risk acceptance -> ticket sync -> threat-informed re-scoring -> VEX/SBOM -> metrics -> evidence packs.
Importers use recorded sample files in tests/Fixtures; ask me for real samples, never invent formats.
```

### E4. Start the AI-based threat intelligence module
```
Run E1 for the AI module using MASTER.md §12 Module 2 (AI-01 to AI-10) and its guardrails. First
deliver: the LlmProvider contract (external API and self-hosted adapters), TLP routing (CLEAR/GREEN may
go external; AMBER/RED self-hosted or none), prompt and response logging, prompt-injection defences
(feed text as quoted data, no tools, schema-validated output), and an evaluation harness with a golden set
in tests/Fixtures/ai/ that runs in CI. Then build AI-02 extraction and AI-01 summaries first, behind the
module flag. Ask me which model provider and self-hosted model to use; do not choose silently.
```

### E5. Start the OSINT module
```
Run E1 for the OSINT module using MASTER.md §12 Module 3 (OS-01 to OS-10) and its legal guardrails.
Before any code: write docs/modules/osint/LEGAL.md (sources and their terms, passive-only rule, scope
and approval, PDPA DPIA, retention) and list items needing legal review. Build OS-01 watchlists,
OS-03 domain/certificate intel and OS-02 surface-web monitoring first. Never add direct crawling,
scanning or interaction with targets; ask me before adding any paid or commercial OSINT source.
```

### E6. Find, vet and add a skill from GitHub
```
Goal: <what the skill should help with, e.g. "writing Sigma rules" or "Supabase migrations">.
1. Read docs/MASTER.md §13 and docs/research/github-skills.md.
2. Propose up to 3 candidate skills (repo, skill, licence, last release/commit, what it runs, network
   calls) and which stage or module of this app each serves. Prefer prompt-only skills.
3. For the one I pick: show me the full SKILL.md and every script/hook/MCP file, list risks against
   SK-01..SK-04, and give the exact pinned install command (tag or commit SHA) for me to run. Do not
   install it yourself.
4. After I install it, add the entry to docs/skills/REGISTER.md and test it on one small task.
If no safe skill fits, draft our own project skill with skill-creator instead (no scripts, no network).
```

### E7. Write the project skills (run once, after E0)
```
Use skill-creator to write the project skills listed in MASTER.md §13 (ti-connector, ti-module,
ti-security, ti-tvm-importer, ti-ai-guardrails) under .claude/skills/. Each: short SKILL.md that points
to MASTER.md sections instead of copying them, no scripts, no network calls, and one worked example.
Test each on a sample task and show the result. Open a PR; do not merge.
```

### E3. Regular improvement cycle (monthly)
```
Review the last month: docs/LESSONS.md, failed fetch runs and source health, open issues labelled
enhancement, dependency and security alerts, sources whose terms or URLs changed, updates to installed skills (review their diffs), user feedback.
Propose at most 5 improvements ranked by value and risk, each as an E1-ready description, and update
MASTER.md §12. Change nothing until I pick.
```

---

## Habits that keep the outcome right
- One stage or one task per session; use `/clear` between them.
- Press Esc to stop and `/rewind` to roll back. After two failed corrections, write a better prompt instead of trying a third.
- Never paste secrets. Keys go in `.env` or the admin settings, and you enter them yourself.
- Before saying "approved", check the stage file against MASTER.md. If what you want has changed, edit MASTER.md first, then re-run that stage.

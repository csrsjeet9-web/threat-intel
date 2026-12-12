# AI-assisted development policy (Claude Code)

Owner: <name>   Approved by: <name>   Last reviewed: <YYYY-MM-DD>   Next review: <+12 months>

A one-page policy for using Claude Code on this project, drawing on ISO/IEC 42001:2023 (AI management),
NIST AI RMF 1.0 and its GenAI profile (AI 600-1), the AI considerations in the NIST SSDF v1.2 draft
(AI as a code producer and as a process participant) and ISO/IEC 27001 A.8.30 (outsourced
development). Wording is ours.

## 1. Approved tools
| Tool | Version / pin | Scope | Notes |
|---|---|---|---|
| Claude Code | <version> | development on developer machines | Plan: <Pro / Max / Team / API> |
| MCP: laravel-boost | composer.lock | project (`.mcp.json`) | local only |
| MCP: supabase (optional) | remote, `read_only=true`, `project_ref=<DEV>` | local scope, dev project only | never production |
| MCP: github (optional) | remote, read-only + lockdown, repo-scoped PAT | local scope | `gh` CLI preferred |
| MCP: 21st (optional) | free plan, search only | local scope | generate tools denied |
| Skills | frontend-design (plugin), ui-ux-pro-max (commit <sha>, sub-skills removed), kit skills | project | review a new skill like a dependency |
| claude-code-action (optional) | pinned SHA | CI, opt-in | least-privilege token, never deploy secrets |

Adding a tool, MCP server or skill: open a PR that adds it here and to docs/security/SUPPLIERS.md.

## 2. What may be sent to the AI provider
- Allowed: source code of this repo, specs, test output, public docs.
- **Never:** secrets (keys, passwords, tokens: refer to variable names), production data or dumps,
  personal data of real people (PDPA: also a cross-border transfer), client confidential material
  not covered by the client agreement.
- Fixtures and seeders use generated data only (ISO/IEC 27001 A.8.33).
- If something forbidden was sent: treat it as an incident (INCIDENT-RESPONSE.md section 7) and rotate secrets.

## 3. Human oversight
- A human approves: every SPEC (`Status: Approved`), every DESIGN, every merge to main.
- Claude cannot merge (`gh pr merge` and MCP merge are denied), cannot push to main (ruleset),
  and cannot read `.env` (deny rules + hook).
- AI-generated code gets the same review, tests and CI as human code. No exceptions for "small" changes.

## 4. Guard rails that must stay on
`.claude/settings.json` permissions, hooks (protect-paths, guard-tests, guard-commands, Stop gate),
CI (`ci.yml`, `security.yml`), repository ruleset. Changing them needs a PR approved by the owner
(CODEOWNERS covers `.claude/` and `.github/`).

## 5. Provenance
- Commits made with Claude keep the `Co-Authored-By: Claude ...` trailer.
- PRs say "AI-assisted: yes/no" (PR template).
- Releases carry SBOMs and, on public repos, build-provenance attestations.

## 6. Risks we track (risk register type `ai`)
Invented APIs or packages (confabulation), insecure suggestions, prompt injection through MCP data
(issue bodies, table rows, web pages), over-broad permissions, licence contamination from generated
or copied UI components, unexpected spend (paid APIs in skills, metered MCP tools).

## 7. Training
Everyone using Claude Code on this project has read: this policy, the kit WORKFLOW.md and PROMPTS.md
general habits. Record: <name, date>.

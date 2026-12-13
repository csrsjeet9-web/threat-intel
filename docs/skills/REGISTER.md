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
| Skill | Source repo | Pinned tag / commit SHA | Licence | Runs (scripts, hooks, MCP, bin) | Network calls | Stage / module it serves | Vetted by, date | Approved by, date | Status |
|---|---|---|---|---|---|---|---|---|---|
| | | | | | | | | | |

Status values: proposed | approved | installed | rejected | removed.

## Rejected
| Skill | Source repo | Reason (SK rule) | Date |
|---|---|---|---|
| | | | |

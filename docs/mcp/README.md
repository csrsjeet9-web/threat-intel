# Optional MCP servers (not installed into .mcp.json)

The project `.mcp.json` holds only Laravel Boost. These two are optional and belong in your
**local** scope (`~/.claude.json`, this machine only), so a project ref or token never lands in git.
Claude Code expands `${VAR}` in `url` and `headers`; set the variables in your shell profile yourself.
Never paste the token or ref into the chat.

## Supabase (read-only, DEV project only)
```bash
export SUPABASE_DEV_PROJECT_REF=<dev project ref>      # in ~/.bashrc; it is not a secret, but keep it local
claude mcp add --scope local --transport http supabase \
  "https://mcp.supabase.com/mcp?project_ref=$SUPABASE_DEV_PROJECT_REF&read_only=true&features=database,docs,debugging"
# then in Claude Code: /mcp -> supabase -> Authenticate (OAuth in the browser; you pick the org)
```
`supabase.mcp.json` is the same config as JSON (`claude mcp add-json --scope local supabase "$(jq -c .mcpServers.supabase supabase.mcp.json)"`).
Never point it at production. `apply_migration`, branching, project and edge-function tools are denied
in `.claude/settings.json` even though `read_only=true` should already stop writes.

## GitHub (optional; the `gh` CLI covers everything the kit needs at lower context cost)
Create a fine-grained PAT limited to this one repository with read-only Contents, Issues, Pull requests,
Actions and security events. Export it as `GITHUB_MCP_PAT` in `~/.bashrc`, then:
```bash
claude mcp add-json --scope local github "$(jq -c .mcpServers.github github.mcp.json)"
```
Read-only + lockdown (lockdown reduces prompt injection from public issue text; it is not a security
boundary). Local builds of github-mcp-server must be >= v1.1.2 (CVE-2026-48529).

## 21st.dev (optional; free plan: search is free, 2 code retrievals per day)
21st.dev components are React/shadcn. In this Livewire app use them only as design references to port
by hand. If you want search from Claude: `npx @21st-dev/cli@1.18.0 init --client claude` (shows what it
would write; add `--write` to merge into `.mcp.json` with `${API_KEY_21ST}`). Generate tools are denied.

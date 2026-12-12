#!/usr/bin/env bash
# PreToolUse hook (matcher: Edit|Write|MultiEdit|NotebookEdit).
# Blocks file-tool edits to paths that must never be changed by the agent:
#   - .env and .env.* (except .env.example)       secrets
#   - vendor/, node_modules/                        dependencies (change via composer/npm)
#   - composer.lock, package-lock.json             only composer/npm may write these
#   - storage/*.key                                 Passport/OAuth keys
#   - database/migrations/* already committed      shipped migrations: add a new one instead
#   - .claude/settings*.json, .claude/hooks/*      the guard rails themselves
# Exit 0 = allow, exit 2 = block (stderr is shown to Claude).
# Bash commands are not inspected here; deny rules in settings.json and the
# sandbox cover the shell. See docs/WORKFLOW.md "What is enforced".
set -u
# shellcheck source=lib.sh
. "$(dirname "$0")/lib.sh"
kit_read_input

file="$(kit_json tool_input.file_path)"
[ -z "$file" ] && file="$(kit_json tool_input.notebook_path)"
[ -z "$file" ] && exit 0

rel="$(kit_relpath "$file")"
root="$(kit_project_dir)"

case "$rel" in
    .env.example|*/.env.example) ;;
    .env|.env.*|*/.env|*/.env.*)
        kit_block "$rel is a secrets file. Do not edit it; tell the user which variable to add (and add it to .env.example)." ;;
    vendor/*|*/vendor/*|node_modules/*)
        kit_block "$rel is a dependency directory. Change dependencies with composer/npm (ask the user first), never by editing vendor files." ;;
    composer.lock|package-lock.json)
        kit_block "$rel is generated. Use composer/npm commands instead of editing it by hand." ;;
    storage/*.key)
        kit_block "$rel is a key file. Do not touch it." ;;
    .claude/settings.json|.claude/settings.local.json|.claude/hooks/*)
        kit_block "$rel is part of the project's guard rails. Only the user edits it. Explain what you would change and why." ;;
    database/migrations/*)
        if [ -f "$root/$rel" ] && git -C "$root" rev-parse --is-inside-work-tree >/dev/null 2>&1 \
            && git -C "$root" ls-files --error-unmatch -- "$rel" >/dev/null 2>&1; then
            kit_block "$rel is a committed migration (it may already have run). Create a new migration with 'php artisan make:migration' instead of editing it."
        fi ;;
esac

exit 0

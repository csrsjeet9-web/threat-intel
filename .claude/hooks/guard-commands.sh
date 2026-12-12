#!/usr/bin/env bash
# PreToolUse hook (matcher: Bash).
# Belt and braces next to the deny rules in settings.json, which match command
# prefixes only. This catches the same commands however they are invoked
# (php artisan, ./vendor/bin/sail artisan, docker compose exec ..., with --env=...):
#   - destructive database commands: migrate:fresh, migrate:refresh, migrate:reset,
#     migrate:rollback, db:wipe. (A real incident pattern: migrate:fresh --env=testing
#     wiped the dev DB because no .env.testing existed.) Tests use RefreshDatabase on the
#     testing database instead; the user runs these by hand when they really mean it.
#   - printing secrets files to the transcript: cat/less/head/tail/grep/... on .env
#     (not .env.example). Copying (cp) is not blocked, so "cp .env.example .env.testing" works.
#   - gh: printing the token, bulk secret upload from a dotenv file, merging PRs, reading
#     gh/supabase credential files.
#   - supabase: db push/diff, migration new/up/repair/squash, db reset --linked (Laravel owns
#     the schema).
#   - shadcn add --overwrite.
# Exit 0 = allow, exit 2 = block.
set -u
# shellcheck source=lib.sh
. "$(dirname "$0")/lib.sh"
kit_read_input

[ "$(kit_json tool_name)" = "Bash" ] || exit 0
cmd="$(kit_json tool_input.command)"
[ -z "$cmd" ] && exit 0

if printf '%s' "$cmd" | grep -Eq '(^|[^A-Za-z0-9_-])(migrate:(fresh|refresh|reset|rollback)|db:wipe)([^A-Za-z0-9_-]|$)'; then
    kit_block "destructive database command blocked (migrate:fresh/refresh/reset/rollback, db:wipe). Tests reset the testing database themselves (RefreshDatabase). If the user wants this, they run it by hand."
fi

if printf '%s' "$cmd" | grep -Eq '(^|[;&|(]|&&|\|\|)[[:space:]]*(sudo[[:space:]]+)?(cat|less|more|head|tail|bat|nl|grep|egrep|rg|awk|sed|strings|xxd|od|base64)([[:space:]][^;&|]*)?[[:space:]]("|'"'"')?(\./)?([^[:space:]]*/)?\.env(\.(local|production|prod|staging|testing|backup|dev))?("|'"'"')?([[:space:]]|$|[;&|])'; then
    kit_block "reading or copying .env from the shell is blocked: it would put secrets into the transcript. Refer to variable NAMES (see .env.example); ask the user to check values themselves."
fi

# GitHub CLI: never print the token, never bulk-upload a dotenv file as secrets, never merge.
# (Deny rules cover the plain prefixes; this catches chained or prefixed forms too.)
if printf '%s' "$cmd" | grep -Eq '(^|[^A-Za-z0-9_-])gh[[:space:]]+auth[[:space:]]+token([^A-Za-z0-9_-]|$)' \
    || printf '%s' "$cmd" | grep -Eq '(^|[^A-Za-z0-9_-])gh[[:space:]]+auth[[:space:]]+status([^;&|]*)[[:space:]](-t|--show-token)([[:space:]]|$)'; then
    kit_block "printing the GitHub token is blocked (gh auth token / --show-token). Use 'gh auth status' to check the login."
fi
if printf '%s' "$cmd" | grep -Eq '(^|[^A-Za-z0-9_-])gh[[:space:]]+secret[[:space:]]+set([^;&|]*)[[:space:]](-f|--env-file)([[:space:]=]|$)'; then
    kit_block "gh secret set -f/--env-file uploads every line of a dotenv file (APP_KEY included). Ask the user to set each secret by name: ! gh secret set NAME --env production"
fi
if printf '%s' "$cmd" | grep -Eq '(^|[^A-Za-z0-9_-])gh[[:space:]]+pr[[:space:]]+merge([^A-Za-z0-9_-]|$)'; then
    kit_block "merging is the human's step (review + green CI). Tell the user the PR is ready instead."
fi
if printf '%s' "$cmd" | grep -Eq '(^|[;&|(]|&&|\|\|)[[:space:]]*(cat|less|more|head|tail|grep|bat|base64|cp)[[:space:]][^;&|]*(\.config/gh/hosts\.yml|\.supabase/access-token)'; then
    kit_block "reading CLI credential files (gh hosts.yml, Supabase access token) is blocked."
fi

# Supabase CLI: Laravel owns the schema (php artisan migrate). No second migration system and
# no remote resets. Local stack commands (start/stop/status/db dump) are handled by permissions.
if printf '%s' "$cmd" | grep -Eq '(^|[^A-Za-z0-9_-])supabase[[:space:]]+(db[[:space:]]+(push|diff)|migration[[:space:]]+(new|up|repair|squash))([^A-Za-z0-9_-]|$)' \
    || printf '%s' "$cmd" | grep -Eq '(^|[^A-Za-z0-9_-])supabase[[:space:]]+db[[:space:]]+reset([^;&|]*)--linked'; then
    kit_block "schema changes go through Laravel migrations (database/migrations, php artisan migrate), never supabase db push/diff/migration or a linked reset."
fi

# shadcn/21st installs must never overwrite existing components.
if printf '%s' "$cmd" | grep -Eq 'shadcn[^;&|]*[[:space:]](--overwrite|-o)([[:space:]]|$)'; then
    kit_block "shadcn add --overwrite would silently replace local components. Install without it and merge by hand."
fi

exit 0

#!/usr/bin/env bash
# Stop hook. Claude cannot finish its turn while the project is red.
# Runs, in order (fast to slow, stops at the first failure):
#   1. pint --test            formatting
#   2. phpstan analyse        static analysis (Larastan) at the level in phpstan.neon
#   3. npm run types:check    only if package.json defines it and node_modules/ exists
#                             (React/TS alternative; the Livewire default has no such script).
#                             Skip with CLAUDE_KIT_GATE_JS=off.
#   4. pest                   the full test suite
# Exit 0 = green, Claude may stop. Exit 2 = red: the failure output goes to
# Claude on stderr and it keeps working. Claude Code stops honouring a Stop
# block after several in a row (see docs), so a stuck loop ends with you.
#
# Skips the run when nothing changed since the last green run (git state hash),
# so chat-only turns stay instant. Can also be run by hand:
#   bash .claude/hooks/stop-quality-gate.sh </dev/null
# Disable for a session with CLAUDE_KIT_GATE=off (settings.local.json "env").
set -u
# shellcheck source=lib.sh
. "$(dirname "$0")/lib.sh"
kit_read_input

[ "${CLAUDE_KIT_GATE:-on}" = "off" ] && exit 0

root="$(kit_project_dir)"
cd "$root" || exit 0

# Not a PHP project (yet): nothing to gate.
[ -f composer.json ] || exit 0
if [ ! -d vendor ]; then
    kit_block "vendor/ is missing, so the quality gate cannot run. Ask the user to run 'composer install'."
fi

state_dir="$root/.kit-state"
mkdir -p "$state_dir" 2>/dev/null || true
stamp_file="$state_dir/last-green"

stamp=""
if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    stamp="$( {
        git rev-parse HEAD 2>/dev/null
        git diff HEAD 2>/dev/null
        git ls-files --others --exclude-standard -z 2>/dev/null | xargs -0 -r sha1sum 2>/dev/null
    } | sha1sum | cut -d' ' -f1)"
    if [ -n "$stamp" ] && [ -f "$stamp_file" ] && [ "$(cat "$stamp_file")" = "$stamp" ]; then
        exit 0
    fi
fi

fail() {
    local step="$1" out="$2"
    {
        echo "claude-kit quality gate: $step FAILED. Fix this before finishing (do not skip or weaken tests or rules)."
        echo "----- last 60 lines -----"
        printf '%s\n' "$out" | tail -n 60
    } >&2
    exit 2
}

if kit_has_bin pint; then
    out="$(kit_bin pint --test 2>&1)" || fail "pint --test (run: vendor/bin/pint)" "$out"
fi

if kit_has_bin phpstan; then
    out="$(kit_bin phpstan analyse --no-progress --error-format=raw --memory-limit="${CLAUDE_KIT_PHPSTAN_MEMORY:-1G}" 2>&1)" || fail "phpstan" "$out"
fi

if [ "${CLAUDE_KIT_GATE_JS:-on}" != "off" ] && [ -f package.json ] && [ -d node_modules ] \
    && grep -q '"types:check"' package.json && command -v npm >/dev/null 2>&1; then
    out="$(npm run --silent types:check 2>&1)" || fail "npm run types:check" "$out"
fi

if kit_has_bin pest; then
    # shellcheck disable=SC2086 # CLAUDE_KIT_PEST_ARGS is a user-supplied arg list
    out="$(kit_bin pest --colors=never ${CLAUDE_KIT_PEST_ARGS:-} 2>&1)" || fail "pest" "$out"
elif kit_has_bin phpunit; then
    out="$(kit_bin phpunit --colors=never 2>&1)" || fail "phpunit" "$out"
fi

[ -n "$stamp" ] && printf '%s' "$stamp" > "$stamp_file"
exit 0

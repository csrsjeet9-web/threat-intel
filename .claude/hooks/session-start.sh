#!/usr/bin/env bash
# SessionStart hook. Whatever this prints on stdout is added to Claude's context
# at the start of a session: versions, git state, the active spec and its open
# tasks, and whether tests are frozen. Never blocks (always exits 0).
set -u
# shellcheck source=lib.sh
. "$(dirname "$0")/lib.sh"
kit_read_input

root="$(kit_project_dir)"
cd "$root" || exit 0

echo "## Project state (from .claude/hooks/session-start.sh)"

if command -v php >/dev/null 2>&1 && [ -z "${CLAUDE_KIT_EXEC:-}" ]; then
    echo "- PHP: $(php -r 'echo PHP_VERSION;' 2>/dev/null)"
fi
if [ -f composer.lock ]; then
    lv="$(grep -A1 '"name": "laravel/framework"' composer.lock 2>/dev/null | grep '"version"' | head -n1 | sed -E 's/.*"version": "([^"]+)".*/\1/')"
    [ -n "$lv" ] && echo "- Laravel framework: $lv"
    pv="$(grep -A1 '"name": "pestphp/pest"' composer.lock 2>/dev/null | grep '"version"' | head -n1 | sed -E 's/.*"version": "([^"]+)".*/\1/')"
    [ -n "$pv" ] && echo "- Pest: $pv"
fi
[ -d vendor ] || echo "- WARNING: vendor/ missing. Ask the user to run composer install before running tests."

if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    echo "- Git branch: $(git branch --show-current 2>/dev/null)"
    changes="$(git status --porcelain 2>/dev/null | wc -l | tr -d ' ')"
    echo "- Uncommitted changes: $changes file(s)"
fi

active=""
if [ -f .kit-state/active-spec ]; then
    active="$(head -n1 .kit-state/active-spec)"
fi
if [ -z "$active" ] && [ -d specs ]; then
    # Newest numbered spec folder, e.g. specs/003-notes
    active="$(find specs -mindepth 1 -maxdepth 1 -type d -name '[0-9]*' 2>/dev/null | sort | tail -n1)"
fi
if [ -n "$active" ] && [ -d "$active" ]; then
    echo "- Active spec: $active"
    if [ -f "$active/TASKS.md" ]; then
        open="$(grep -cE '^[[:space:]]*- \[ \]' "$active/TASKS.md" 2>/dev/null || true)"
        echo "- Open tasks in $active/TASKS.md: ${open:-0}"
        grep -E '^[[:space:]]*- \[ \]' "$active/TASKS.md" 2>/dev/null | head -n 3 | sed 's/^/    /'
    fi
else
    echo "- No active spec. For a feature, start with /spec."
fi

if [ -f .kit-state/tests-frozen ]; then
    echo "- Tests are FROZEN (.kit-state/tests-frozen): implement code to satisfy them; do not edit existing tests."
fi
echo "- Definition of done: docs/definition-of-done.md. The Stop hook runs pint --test, phpstan and pest."
exit 0

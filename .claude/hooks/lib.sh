#!/usr/bin/env bash
# Shared helpers for the kit's Claude Code hooks. Sourced, not executed.
#
# Hook input arrives as JSON on stdin. We parse it with whichever of jq, php or
# python3 is available, so nothing extra has to be installed on your machine.
#
# Environment knobs (set them in .claude/settings.local.json under "env"):
#   CLAUDE_KIT_EXEC   Prefix for running PHP tools in a container, e.g.
#                     "docker compose exec -T laravel.test" (Sail). Empty = run on host.
#   CLAUDE_KIT_GATE   "off" disables the Stop quality gate (for docs-only sessions).
#   CLAUDE_KIT_PEST_ARGS  Extra args for Pest in the Stop gate, e.g. "--parallel".
#   CLAUDE_KIT_PHPSTAN_MEMORY  PHPStan memory limit (default 1G).

KIT_INPUT=""
# Which JSON reader to use: auto (jq, then php, then python3) or force one.
KIT_JSON="${CLAUDE_KIT_JSON:-auto}"

kit_use() {
    case "$KIT_JSON" in
        auto) command -v "$1" >/dev/null 2>&1 ;;
        *) [ "$KIT_JSON" = "$1" ] ;;
    esac
}

kit_read_input() {
    if [ ! -t 0 ]; then
        KIT_INPUT="$(cat)"
    fi
}

# kit_json <dot.path>  -> prints the value at that path in $KIT_INPUT ("" if missing).
# Arrays of objects (MultiEdit "edits") can be read with kit_json_edits_new / _old.
kit_json() {
    local path="$1"
    if kit_use jq; then
        printf '%s' "$KIT_INPUT" | jq -r --arg p "$path" 'try (getpath($p | split(".")) // "") catch "" | if type == "string" then . else tostring end' 2>/dev/null
    elif kit_use php; then
        printf '%s' "$KIT_INPUT" | php -r '
            $d = json_decode(stream_get_contents(STDIN), true);
            foreach (explode(".", $argv[1]) as $k) { if (!is_array($d) || !array_key_exists($k, $d)) { $d = ""; break; } $d = $d[$k]; }
            echo is_scalar($d) ? (is_bool($d) ? ($d ? "true" : "false") : $d) : json_encode($d);' "$path" 2>/dev/null
    elif kit_use python3; then
        printf '%s' "$KIT_INPUT" | python3 -I -c '
import json, sys
d = json.load(sys.stdin)
for k in sys.argv[1].split("."):
    d = d.get(k, "") if isinstance(d, dict) else ""
print(d if isinstance(d, str) else ("true" if d is True else "false" if d is False else json.dumps(d)), end="")' "$path" 2>/dev/null
    else
        echo "claude-kit: need jq, php or python3 to read hook input" >&2
        return 1
    fi
}

# All "new text" a file-edit tool call would write (Write.content, Edit.new_string,
# MultiEdit.edits[].new_string), concatenated.
kit_new_text() {
    local t
    t="$(kit_json tool_input.content)$(kit_json tool_input.new_string)"
    t="$t$(kit_edits_field new_string)"
    printf '%s' "$t"
}

# All "old text" an Edit/MultiEdit replaces.
kit_old_text() {
    printf '%s%s' "$(kit_json tool_input.old_string)" "$(kit_edits_field old_string)"
}

kit_edits_field() {
    local field="$1"
    if kit_use jq; then
        printf '%s' "$KIT_INPUT" | jq -r --arg f "$field" '[.tool_input.edits[]?[$f] // ""] | join("\n")' 2>/dev/null
    elif kit_use php; then
        printf '%s' "$KIT_INPUT" | php -r '
            $d = json_decode(stream_get_contents(STDIN), true);
            $out = [];
            foreach (($d["tool_input"]["edits"] ?? []) as $e) { $out[] = $e[$argv[1]] ?? ""; }
            echo implode("\n", $out);' "$field" 2>/dev/null
    elif kit_use python3; then
        printf '%s' "$KIT_INPUT" | python3 -I -c '
import json, sys
d = json.load(sys.stdin)
print("\n".join(e.get(sys.argv[1], "") for e in d.get("tool_input", {}).get("edits", []) or []), end="")' "$field" 2>/dev/null
    fi
}

# Project root: Claude Code sets CLAUDE_PROJECT_DIR; fall back to the input cwd, then $PWD.
kit_project_dir() {
    if [ -n "${CLAUDE_PROJECT_DIR:-}" ]; then
        printf '%s' "$CLAUDE_PROJECT_DIR"
    else
        local c
        c="$(kit_json cwd)"
        printf '%s' "${c:-$PWD}"
    fi
}

# kit_relpath <path>  -> path relative to the project dir (unchanged if outside it).
# Also converts Windows-style backslashes so patterns below keep working.
kit_relpath() {
    local p="${1//\\//}" root
    root="$(kit_project_dir)"
    root="${root//\\//}"
    root="${root%/}"
    case "$p" in
        "$root"/*) p="${p#"$root"/}" ;;
    esac
    p="${p#./}"
    printf '%s' "$p"
}

# kit_bin <tool> [args...]  -> runs vendor/bin/<tool> on host or via CLAUDE_KIT_EXEC.
kit_bin() {
    local tool="$1"; shift
    if [ -n "${CLAUDE_KIT_EXEC:-}" ]; then
        # shellcheck disable=SC2086 # intentional word splitting of the prefix
        ${CLAUDE_KIT_EXEC} vendor/bin/"$tool" "$@"
    else
        "vendor/bin/$tool" "$@"
    fi
}

kit_has_bin() {
    [ -f "$(kit_project_dir)/vendor/bin/$1" ]
}

# Block with a message Claude will see (exit code 2 = blocking error).
kit_block() {
    printf 'claude-kit: %s\n' "$*" >&2
    exit 2
}

kit_is_test_path() {
    case "$1" in
        tests/*) return 0 ;;
        *) return 1 ;;
    esac
}

# Count test declarations (Pest test()/it(), PHPUnit test methods, #[Test]).
kit_count_tests() {
    printf '%s' "$1" | grep -Eo "(^|[^A-Za-z0-9_>:\$])(test|it)[[:space:]]*\([[:space:]]*['\"]|function[[:space:]]+test[A-Za-z0-9_]*[[:space:]]*\(|#\[Test\]" | wc -l | tr -d ' '
}

# Count markers that skip, disable or focus tests.
kit_count_skips() {
    printf '%s' "$1" | grep -Eo -- "->skip(Locally|OnCi|OnWindows|OnMac|OnLinux|OnPhp)?[[:space:]]*\(|->todo[[:space:]]*\(|->only[[:space:]]*\(|markTestSkipped|markTestIncomplete|#\[(Skip|Group\(['\"]skip)|(^|[^A-Za-z0-9_>])(todo|skip)[[:space:]]*\([[:space:]]*['\"]" | wc -l | tr -d ' '
}

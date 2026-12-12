#!/usr/bin/env bash
# PostToolUse hook (matcher: Edit|Write|MultiEdit).
# Formats the PHP file Claude just changed with Laravel Pint, so style never
# needs a review comment. Non-blocking: if Pint is missing or fails, it says so
# on stderr (exit 1, shown in the transcript) and the session continues.
set -u
# shellcheck source=lib.sh
. "$(dirname "$0")/lib.sh"
kit_read_input

file="$(kit_json tool_input.file_path)"
[ -z "$file" ] && exit 0
rel="$(kit_relpath "$file")"
root="$(kit_project_dir)"

case "$rel" in
    *.php) ;;
    *) exit 0 ;;
esac
case "$rel" in
    vendor/*|storage/*|bootstrap/cache/*) exit 0 ;;
esac
[ -f "$root/$rel" ] || exit 0

cd "$root" || exit 0
if ! kit_has_bin pint; then
    echo "claude-kit: vendor/bin/pint not found; skipping format (run composer install)." >&2
    exit 1
fi

if ! out="$(kit_bin pint --quiet -- "$rel" 2>&1)"; then
    printf 'claude-kit: pint could not format %s:\n%s\n' "$rel" "$out" >&2
    exit 1
fi
exit 0

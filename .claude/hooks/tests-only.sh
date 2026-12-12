#!/usr/bin/env bash
# PreToolUse hook used only by the test-writer subagent (wired in its frontmatter).
# The test writer may create and edit files under tests/ (and database/factories/,
# which tests need). Anything else is blocked, so it cannot "help" by writing
# the implementation.
set -u
# shellcheck source=lib.sh
. "$(dirname "$0")/lib.sh"
kit_read_input

file="$(kit_json tool_input.file_path)"
[ -z "$file" ] && exit 0
rel="$(kit_relpath "$file")"

case "$rel" in
    tests/*|database/factories/*) exit 0 ;;
esac
kit_block "the test-writer may only write under tests/ or database/factories/ (tried $rel). Leave the implementation to the main session."

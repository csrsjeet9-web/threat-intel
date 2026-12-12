#!/usr/bin/env bash
# PreToolUse hook (matcher: Edit|Write|MultiEdit|Bash).
# Keeps the test suite honest:
#   1. Always: blocks edits under tests/ that ADD skip/todo/only markers
#      (->skip(), ->todo(), ->only(), markTestSkipped, markTestIncomplete, #[Skip...]).
#   2. Always: blocks edits that REMOVE test cases from an existing test file
#      (fewer test()/it()/testX() declarations after the change).
#   3. Always: blocks shell commands that delete or move files under tests/.
#   4. While tests are frozen (file .kit-state/tests-frozen exists, created by
#      /implement-task after the failing tests are committed): blocks ANY change to
#      existing files under tests/. New test files may still be created.
# Exit 0 = allow, exit 2 = block.
set -u
# shellcheck source=lib.sh
. "$(dirname "$0")/lib.sh"
kit_read_input

root="$(kit_project_dir)"
tool="$(kit_json tool_name)"
frozen=0
[ -f "$root/.kit-state/tests-frozen" ] && frozen=1

if [ "$tool" = "Bash" ]; then
    cmd="$(kit_json tool_input.command)"
    # Delete/move of anything under tests/ (rm, git rm, mv, unlink, find -delete).
    if printf '%s' "$cmd" | grep -Eq '(^|[;&|(]|&&|\|\|)[[:space:]]*(sudo[[:space:]]+)?(rm|unlink|mv|git[[:space:]]+rm|git[[:space:]]+mv)([[:space:]]+[^;&|]*)?[[:space:]]+(\./)?tests(/|[[:space:]]|$)'; then
        kit_block "deleting or moving tests is not allowed. If a test is wrong or obsolete, stop and explain why to the user; they decide."
    fi
    if printf '%s' "$cmd" | grep -Eq 'find[[:space:]]+(\./)?tests.*-delete'; then
        kit_block "deleting tests is not allowed. Explain to the user instead."
    fi
    if [ "$frozen" -eq 1 ] && printf '%s' "$cmd" | grep -Eq "(sed[[:space:]]+-i|perl[[:space:]]+-p?i|>>?[[:space:]]*(\./)?tests/|tee[[:space:]]+(-a[[:space:]]+)?(\./)?tests/|truncate|git[[:space:]]+(checkout|restore)[[:space:]].*tests/)"; then
        if printf '%s' "$cmd" | grep -Eq 'tests/'; then
            kit_block "tests are frozen while implementing (.kit-state/tests-frozen). Make the code pass the tests; do not change the tests from the shell."
        fi
    fi
    exit 0
fi

file="$(kit_json tool_input.file_path)"
[ -z "$file" ] && exit 0
rel="$(kit_relpath "$file")"
kit_is_test_path "$rel" || exit 0

abs="$root/$rel"

if [ "$frozen" -eq 1 ] && [ -f "$abs" ]; then
    kit_block "tests are frozen while implementing (.kit-state/tests-frozen exists), so $rel cannot be edited. Make the implementation satisfy the test. If you believe the test itself is wrong, stop and tell the user which test and why."
fi

new="$(kit_new_text)"
if [ "$tool" = "Write" ]; then
    if [ -f "$abs" ]; then old="$(cat "$abs")"; else old=""; fi
else
    old="$(kit_old_text)"
fi

new_skips="$(kit_count_skips "$new")"
old_skips="$(kit_count_skips "$old")"
if [ "$new_skips" -gt "$old_skips" ]; then
    kit_block "this edit to $rel adds a skip/todo/only marker. Tests must not be skipped or focused to get green. Fix the code, or ask the user."
fi

new_tests="$(kit_count_tests "$new")"
old_tests="$(kit_count_tests "$old")"
if [ "$new_tests" -lt "$old_tests" ]; then
    kit_block "this edit to $rel removes test cases ($old_tests -> $new_tests). Do not delete tests; if one is obsolete, tell the user and let them remove it."
fi

exit 0

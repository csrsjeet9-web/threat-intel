#!/usr/bin/env bash
# claude-kit docs-lint (CI job "governance" in security.yml; also runnable locally:
#   bash .github/scripts/docs-lint.sh)
# Fails when: a required policy file is missing; security.txt lacks Contact/Expires or has expired;
# DPIA says personal_data: true but still has unfilled placeholders in its inventory.
# Warns (does not fail) about template placeholders that still need filling in.
set -u
fail=0
warn() { echo "::warning::$*"; }
err() { echo "::error::$*"; fail=1; }

for f in SECURITY.md docs/security/VULN-MGMT.md docs/security/INCIDENT-RESPONSE.md \
         docs/ai/AI-USE-POLICY.md docs/risk/RISK-REGISTER.md docs/risk/risk-register.yaml \
         docs/compliance/APPLICABILITY.md public/.well-known/security.txt; do
    [ -f "$f" ] || err "required file missing: $f"
done

st=public/.well-known/security.txt
if [ -f "$st" ]; then
    grep -qE '^Contact: ' "$st" || err "$st has no Contact field (RFC 9116)"
    exp="$(sed -nE 's/^Expires: *([^ ]+).*/\1/p' "$st" | head -1)"
    if [ -z "$exp" ]; then
        err "$st has no Expires field (RFC 9116)"
    else
        now=$(date -u +%s)
        if ! t=$(date -u -d "$exp" +%s 2>/dev/null); then
            err "$st Expires is not a valid date: $exp"
        elif [ "$t" -le "$now" ]; then
            err "$st expired on $exp: renew it (RELEASE-CHECKLIST)"
        elif [ "$t" -gt $((now + 366*86400)) ]; then
            warn "$st Expires ($exp) is more than a year away: RFC 9116 recommends less. Placeholder not replaced?"
        elif [ "$t" -le $((now + 30*86400)) ]; then
            warn "$st expires within 30 days ($exp)"
        fi
    fi
    grep -qE 'OWNER/REPO|your-domain\.example' "$st" && warn "$st still contains example values"
fi

grep -qE 'your-domain\.example|<security@' SECURITY.md 2>/dev/null && warn "SECURITY.md still contains example contact details"

dpia=docs/privacy/DPIA.md
if [ -f "$dpia" ] && grep -qE '^personal_data: *true' "$dpia"; then
    grep -qE '^\| *<' "$dpia" && err "$dpia says personal_data: true but table rows still start with <placeholders>"
    grep -qiE 'Signed off by: *<' "$dpia" && err "$dpia has no sign-off"
fi

[ "$fail" -eq 0 ] && echo "docs-lint: OK"
exit "$fail"

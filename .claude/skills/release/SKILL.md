---
name: release
description: Walk docs/release/RELEASE-CHECKLIST.md for a version - check CI, risk gate, vulnerabilities past SLA, migrations and rollback, security.txt expiry, SBOM and attestation - and prepare (not perform) the tag and GitHub release. Use when the user wants to cut a release.
argument-hint: "<version, e.g. v1.4.0>"
disable-model-invocation: true
---

# /release: ship with evidence

Version: $ARGUMENTS. Checklist: docs/release/RELEASE-CHECKLIST.md (copy it into the PR or release notes).

1. Preconditions, each with the command and its output:
   - `git status` clean, on `main`, up to date (`git log -1 --oneline`).
   - CI green on this commit: `gh run list --branch main --limit 5`.
   - Risk gate: `python3 .github/scripts/risk-gate.py docs/risk/risk-register.yaml`.
   - Docs lint: `bash .github/scripts/docs-lint.sh` (security.txt `Expires` more than 30 days away).
   - Open vulnerabilities: `composer audit --locked --abandoned=report`, `npm audit --audit-level=high`;
     anything past its SLA blocks the release unless the acceptor accepts it in the register.
   - Specs in this release: `Status: Done`, VERIFY.md and REVIEW.md present.
2. Migrations since the last tag: `git diff --name-only <last-tag>..HEAD -- database/migrations`. For each,
   say whether `down()` works or what the forward fix is. Write the rollback plan into the checklist.
3. Run `/sbom <version>` locally and report counts; CI regenerates and attaches them on release.
4. Draft release notes from merged PRs since the last tag (`gh pr list --state merged --base main --search "merged:>=<date>"`).
5. Hand over the commands for the user to run (pushing tags and creating releases ask anyway):
   `git tag -a <version> -m "<version>"`, `git push origin <version>`,
   `gh release create <version> --title "<version>" --notes-file <notes>`.
6. After the release workflow: `gh release view <version>` lists `composer.cdx.json`, `npm.cdx.json` and
   the source archive; if `ENABLE_ATTESTATIONS` is on, `gh attestation verify dist/... -R OWNER/REPO`.
Never deploy and never delete a release or tag.

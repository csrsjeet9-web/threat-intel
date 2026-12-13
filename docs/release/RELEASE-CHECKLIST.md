# Release checklist

Release: <vX.Y.Z>   Date: <YYYY-MM-DD>   Released by: <name>   (`/release` walks this list)

Covers SSDF PS.2/PS.3 and the PW.10 draft practice (reliable updates), 12207 transition, ISO/IEC
27001 A.8.32 change management, SLSA build provenance, and the EU CRA SBOM/support-period points.

## Before tagging
- [ ] `main` is green: `ci` and `security` workflows passed on the release commit (`gh run list --branch main --limit 5`)
- [ ] All specs in this release are `Status: Done`; their VERIFY.md and REVIEW.md exist
- [ ] Risk gate: no open risk at or above appetite without acceptance; no overdue `review_by`
- [ ] No open P0/P1 vulnerabilities past SLA (docs/security/VULN-MGMT.md)
- [ ] Migrations: each is additive or has a tested `down()`, or a written forward-fix plan; large-table changes checked for locking
- [ ] Rollback plan written below and **tried at least once** on staging (previous release + `migrate:rollback --step=N` by a human, or restore)
- [ ] Placeholder contact details replaced with real values (PROMPTS.md G4): `public/.well-known/security.txt` has no `OWNER/REPO` or `your-domain.example` in `Contact`/`Canonical`, and `SECURITY.md` has no `security@your-domain.example`, `your-domain.example` or `<...>` placeholders (`bash .github/scripts/docs-lint.sh` prints no "example values" warning)
- [ ] `public/.well-known/security.txt` `Expires` is more than 30 days away
- [ ] CHANGELOG updated; support-period statement current (SECURITY.md) if the CRA applies
- [ ] Backup taken right before deploy (docs/ops/CONTINUITY.md)

## Build and evidence
- [ ] Tag: `git tag -s vX.Y.Z` (or `-a`), push the tag (you run `git push --tags`)
- [ ] GitHub release created (`gh release create vX.Y.Z --generate-notes`, asks first)
- [ ] `security.yml` ran on the release: SBOMs `sbom/composer.cdx.json` and `sbom/npm.cdx.json` attached as assets
- [ ] SBOM has the 2026 minimum elements: supplier, name, version, unique ID (purl), dependency relationships, author, timestamp, **component hashes, licences, tool name, generation context**
- [ ] Attestation (public repos, if `ENABLE_ATTESTATIONS` is on): `gh attestation verify <file> -R OWNER/REPO` passes
- [ ] VEX documents in `security/vex/` reviewed (still true, review dates not passed)

## Deploy and after
- [ ] `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan config:cache route:cache view:cache event:cache`
- [ ] `php artisan migrate --force` (by the deploy, reviewed)
- [ ] Smoke test mapped to the release's ACs (D1 list); `APP_DEBUG=false` confirmed; headers checked
- [ ] First-hour monitoring done (prompt D2); no new errors

## Rollback plan
<Exact steps and who runs them: redeploy previous tag, migration rollback or forward fix, restore point.>

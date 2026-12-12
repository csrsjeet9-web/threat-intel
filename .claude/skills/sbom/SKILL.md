---
name: sbom
description: Generate CycloneDX SBOMs for Composer and npm (plus optional Syft merged view), run composer/npm audit and OSV-Scanner against them, and draft VEX entries for findings judged not affected. Use before a release, after dependency changes, or when asked for an SBOM or a dependency vulnerability report.
argument-hint: "[version, default: git describe]"
---

# /sbom: what we ship, and what is known to be wrong with it

Version: $ARGUMENTS (default: `git describe --tags --always`).

## Prerequisites (ask before installing anything)
- `cyclonedx/cyclonedx-php-composer` in require-dev. If missing, propose:
  `composer config allow-plugins.cyclonedx/cyclonedx-php-composer true` then
  `composer require --dev cyclonedx/cyclonedx-php-composer:^6.2` (the plugin must be allowed first).
- `composer.json` `name` is the app's own name (not `laravel/laravel` or a starter-kit name), or the SBOM's
  main component is mislabelled. `package.json` has `name` and `version` (`npm pkg set` asks), or
  `npm sbom` fails with EINVALIDPURLTYPE.

## Generate (output in sbom/, which is gitignored; CI attaches release SBOMs)
```bash
mkdir -p sbom
composer CycloneDX:make-sbom --output-format=JSON --spec-version=1.6 --omit=dev \
  --output-reproducible --validate --mc-version="<version>" --output-file=sbom/composer.cdx.json
npx --yes @cyclonedx/cyclonedx-npm@7.0.1 --spec-version 1.6 --output-reproducible \
  --output-format JSON --output-file sbom/npm.cdx.json        # includes build tools on purpose (they shape public/build)
# optional merged view, only if syft is installed; ALWAYS exclude vendor/ and node_modules/
syft scan dir:. --exclude './vendor/**' --exclude './node_modules/**' -o cyclonedx-json=sbom/app.cdx.json
```
Report file sizes and component counts (`jq '.components | length' sbom/*.cdx.json`), and check the
2026 minimum elements are present: component hashes, licences, tool name, timestamp.

## Scan
```bash
composer audit --locked --abandoned=report
npm audit --audit-level=high
osv-scanner scan source -L composer.lock -L package-lock.json      # if installed
grype sbom:sbom/composer.cdx.json --fail-on high                    # if installed
```
Summarise as a table: package, advisory (CVE/GHSA), CVSS, EPSS (FIRST API, if reachable), in KEV?,
reachable in our code?, fixed version, SLA tier from docs/security/VULN-MGMT.md.

## Decide (the user decides; you propose)
- Fix: propose the smallest update command; it asks before running.
- Not affected: draft `security/vex/<CVE>.openvex.json` from the template with a justification and a
  review date, and the matching `osv-scanner.toml` ignore with `reason` and `ignoreUntil`.
- Neither: add a risk-register entry via `/risk-review`.

# Vulnerability management

Owner: <name>   Last reviewed: <YYYY-MM-DD>

How we find, triage, fix and disclose vulnerabilities in our code and dependencies. Modelled on
the handling process of ISO/IEC 30111:2019 and the disclosure process of ISO/IEC 29147:2018 (our
own summary), NIST SSDF RV.1-RV.3, and OWASP ASVS V15.1.1/V15.2.1.

## 1. Intake (where findings come from)
| Source | Runs | Lands in |
|---|---|---|
| Dependabot alerts and security updates | continuous | GitHub Security tab, PRs |
| `composer audit`, `npm audit` | every push/PR (`ci.yml`, `security.yml`) | job log |
| OSV-Scanner on lockfiles | PR, push to main, weekly | Security tab (public) / job log |
| Semgrep (PHP), CodeQL (JS/TS, Actions) | PR, push, weekly | Security tab (public) / job log |
| Gitleaks, GitHub secret scanning + push protection | every push | job log / Security tab |
| Dependency review | every PR | PR check + comment |
| ZAP baseline (optional) | on demand / nightly | job artifact |
| External reports | SECURITY.md (GitHub private vulnerability reporting), `/.well-known/security.txt` | private advisory |
| Reviews | `/security-check`, REVIEW.md | finding IDs |

## 2. Triage (within 2 working days of intake)
For each finding record: affected component and version, CVE/GHSA, **CVSS 4.0** score with its label
(CVSS-B base only, or CVSS-BT with threat metrics), **EPSS** probability (FIRST), whether it is in
**CISA KEV**, and **reachability** (is the vulnerable code used by our app, in production?).
A CVSS base score on its own is a severity, not a risk.

Quick lookups (no auth needed): EPSS `https://api.first.org/data/v1/epss?cve=CVE-YYYY-NNNN`;
KEV `https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json`.

## 3. Remediation SLA (clock starts at intake)
| Tier | Trigger | Fix or mitigate within |
|---|---|---|
| P0 | In CISA KEV, or EPSS >= 0.1 and reachable, or CVSS-BT >= 9.0 on an internet-facing path | 72 hours; assess PDPA/CRA reporting at once (INCIDENT-RESPONSE.md) |
| P1 | CVSS-BT 7.0-8.9, or EPSS >= 0.01 | 14 days |
| P2 | CVSS-BT 4.0-6.9 | 30 days |
| P3 | Below 4.0, or dev-only dependency not shipped | 90 days or next planned upgrade |

This tiering is the kit's policy proposal combining CVSS, EPSS and KEV, not a rule from one standard.
Anything that misses its SLA becomes a risk-register entry with an owner and an expiry date.

## 4. Fix
- A failing test that shows the problem first where possible (B1 prompt), then the fix.
- Dependency fixes: smallest safe bump; `composer update vendor/package --with-dependencies` (asks).
- Record the fix commit and release in the finding.

## 5. Not affected: VEX
If the vulnerable code is not reachable or not shipped, record a VEX statement instead of ignoring
the alert silently: `security/vex/<CVE>.openvex.json` (copy `security/vex/TEMPLATE.openvex.json`),
status `not_affected` with a justification such as `vulnerable_code_not_in_execute_path`.
Tool-specific ignores also need a reason and a review date:
- OSV-Scanner: `osv-scanner.toml` `[[IgnoredVulns]]` with `ignoreUntil` and `reason`.
- Composer: current docs (2.11) use `config.policy.advisories.ignore-id`; the older `config.audit.ignore` is deprecated. Check `composer --version` and use the key your version documents.
- Grype: `--vex security/vex/*.openvex.json`.

## 6. Disclosure (we are the vendor)
1. Acknowledge the reporter within 3 working days (SECURITY.md promise).
2. Work in a GitHub **draft security advisory** (private fork for the fix).
3. Agree a disclosure date with the reporter (default: when the fix is released, at most 90 days).
4. Publish the advisory (request a CVE through GitHub if appropriate), credit the reporter.
5. Root cause into docs/learn/LESSONS.md (SSDF RV.3).

## 7. EU CRA decision tree (only if APPLICABILITY.md says the CRA applies)
- Is the vulnerability **actively exploited** in our product? If yes: early warning to the ENISA
  Single Reporting Platform within **24 h** of becoming aware, notification within **72 h**, final
  report within **14 days** after a fix is available. Inform users about mitigations.
- A **severe incident** affecting the product's security: 24 h / 72 h / final report within one month.
- Keep the SBOM for every supported release (`security.yml` `sbom` job artefacts and release assets).
- Confirm scope and timings with counsel; reporting obligations apply since 2026-09-11.

## 8. Metrics (reviewed at stage 8)
Open findings by tier and age; mean time to remediate against the SLA; number of VEX statements
and their review dates.

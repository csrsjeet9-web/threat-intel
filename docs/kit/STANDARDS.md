# Standards traceability

How each stage of the kit's workflow (docs/WORKFLOW.md) lines up with the standards and frameworks a
client or auditor may ask about. It gives clause numbers and short titles only, described in our own
words. ISO texts are copyrighted: buy them if a contract cites them. The free sources (NIST, OWASP,
CISA, RFCs, WCAG) can be read directly.

Editions as of 2026-11: ISO/IEC/IEEE 12207:2026, 15288:2023, 29148:2018 (edition 3 at DIS),
ISO/IEC 25010:2023, ISO 31000:2018 (revision at DIS), ISO/IEC 27001:2022 + Amd 1:2024, NIST SSDF
v1.1 (SP 800-218; Rev. 1 / v1.2 is a draft), OWASP ASVS 5.0.0, OWASP Top 10:2025, OWASP SAMM v2,
CycloneDX 1.7 (ECMA-424 ed. 2), the 2026 SBOM minimum elements, WCAG 2.2 (= ISO/IEC 40500:2025).

GitHub features, what they cost on private repos and the free fallbacks are covered in
[template/docs/security/SECURITY-FEATURES.md](../template/docs/security/SECURITY-FEATURES.md).

## Legend
- **Evidence**: the file the project keeps (all paths are in the app after `install-kit`).
- **Check**: what enforces it. *hook* = Claude Code hook; *CI* = a job in ci.yml / security.yml;
  *skill* = a slash command that produces the evidence; *human* = nothing automatic, you check it.

## Matrix
| Stage | Standards (clause / practice) | Evidence | Check |
|---|---|---|---|
| **Set-up (once)** | 12207 6.2.1 life-cycle model, 6.2.2 infrastructure; SSDF PO.2, PO.3, PO.5; SAMM Governance; 27001 A.5.8, A.8.4, A.8.25, A.8.31; 42001 AI policy | CLAUDE.md, `.claude/settings.json` + hooks, docs/compliance/APPLICABILITY.md, docs/ai/AI-USE-POLICY.md, docs/security/SUPPLIERS.md, SECURITY.md, public/.well-known/security.txt | hooks (protect-paths, guard-commands); CI `governance` (docs-lint: required files, security.txt Expires/Contact) |
| **0 Brief** | 12207 6.4.1 business analysis; 29148 stakeholder requirements; 31000 cl. 6.3 scope, context, criteria; PDPA data inventory; CRA scope decision | docs/brief.md, docs/risk/RISK-REGISTER.md + risk-register.yaml (seeded), docs/security/THREAT-MODEL.md (system level), docs/privacy/DPIA.md | CI `governance` (risk-gate; docs-lint fails if `personal_data: true` and the DPIA still has placeholders) |
| **1 Spec** | 12207 6.4.2 stakeholder needs, 6.4.3 requirements; 29148 requirement qualities; 25010 quality model; SSDF PW.1.1; SAMM Security Requirements; ASVS 5.0.0 L2; 27001 A.8.26 | specs/NNN/SPEC.md: EARS ACs with `Source:`, ASVS IDs, 25010 quality requirements, data classification | skill `/spec`; spec-reviewer agent; human approval (Status: Approved) |
| **2 Design** | 12207 6.4.4 architecture, 6.4.5 design, 6.3.3 decisions; SSDF PW.1, PW.2; SAMM Threat Assessment, Secure Architecture; 27001 A.8.27; Threat Modeling Manifesto; STRIDE, LINDDUN; 31000 risk assessment | specs/NNN/DESIGN.md, specs/NNN/THREATS.md, docs/adr/, new rows in the risk register | skill `/design` + `/threat-model`; human approval |
| **3 Tasks** | 12207 6.3.1 planning; 29119-2 test planning | specs/NNN/TASKS.md: every AC and every threat mitigation mapped to a task and a test | skill `/tasks` (coverage line) |
| **4 Implement** | 12207 6.4.7 implementation, 6.3.5 configuration management; SSDF PS.1, PW.4-PW.7, PW.9; SAMM Secure Build; 27001 A.8.28, A.8.31, A.8.33; Top 10:2025 A01, A05, A10 | red then green commit per task | Stop hook gate (Pint, PHPStan level 8, Pest incl. arch tests); guard-tests, protect-paths, guard-commands hooks; CI `quality`, `gitleaks`, `semgrep`, `codeql` |
| **5 Verify** | 12207 6.4.9 verification, 6.4.11 validation; 29119-3 completion report; SSDF PW.8; 27001 A.8.29; WCAG 2.2 AA | specs/NNN/VERIFY.md (commands and real output) | `pest --coverage --min=80` in CI; skill `/verify`; Pest browser tests and axe where UI changed |
| **6 Review** | 12207 6.3.8 quality assurance; SSDF PW.2, PW.7; SAMM Architecture Assessment, Security Testing; ASVS L2; Top 10:2025 | specs/NNN/REVIEW.md; accepted risks moved to the register | security-reviewer + spec-reviewer agents; skill `/security-check`; CI `deps-audit`, `osv-scan`, `dependency-review`; optional `zap-baseline` |
| **7 PR, merge, release** | 12207 6.4.10 transition; SSDF PS.2, PS.3; SLSA build provenance; 27001 A.8.32; CRA Annex I (SBOM, secure updates); 2026 SBOM minimum elements | PR template Security section, docs/release/RELEASE-CHECKLIST.md, SBOMs (CycloneDX) attached to the release, security/vex/*.openvex.json | CI `sbom`, `release-assets` (+ attestations if enabled), `workflow-lint` (actionlint + SHA pins), risk-gate; ruleset with required checks (G6); skill `/release`, `/sbom` |
| **Operate** | 12207 6.4.12 operation, 6.4.13 maintenance; SSDF RV.1, RV.2; ISO/IEC 29147, 30111; RFC 9116; CVSS 4.0, EPSS, CISA KEV; 27001 A.5.24-A.5.28, A.5.30, A.8.8; PDPA breach notice; CRA reporting; Cyber Security Act 2024 if applicable | docs/security/VULN-MGMT.md (SLA tiers), docs/security/INCIDENT-RESPONSE.md, docs/privacy/BREACH-REGISTER.md, docs/ops/CONTINUITY.md | weekly scheduled `osv-scan` + `deps-audit`; Dependabot alerts and PRs; skill `/risk-review`; human (restore test, SLA tracking) |
| **Retire** | 12207 6.4.14 disposal; PDPA retention; CRA support period | retention and deletion section in the DPIA and CONTINUITY.md | human |
| **8 Learn** | 12207 6.2.6 knowledge management, 6.3.7 measurement; SSDF RV.3; SAMM Strategy and Metrics; 31000 improvement | docs/learn/LESSONS.md (root cause, then a rule, hook or arch test), yearly docs/compliance/SAMM-ASSESSMENT.md | human; the fix itself is enforced once it becomes a hook, rule or test |

## The risk register through the stages
One register (docs/risk/risk-register.yaml, with the readable RISK-REGISTER.md) is used from start to finish:
seeded at the brief, extended by every THREATS.md, updated by reviews (accepted findings), checked at
release, and reviewed after incidents and on the `review_by` date. `risk-gate.py` fails CI when a risk
scores at or above the appetite (likelihood x impact >= 12) without a current acceptance, when an
acceptance is older than 90 days, or when `review_by` has passed.

## Malaysia
- **PDPA 2010 (amended 2024)**: notify the Commissioner of a breach within 72 hours, and affected
  people within 7 days when significant harm is likely. Keep the breach register for at least 2 years.
  A DPO is needed above the thresholds in the guidelines. Data portability applies. Templates:
  DPIA.md, BREACH-REGISTER.md, INCIDENT-RESPONSE.md.
- **Cyber Security Act 2024 (Act 854)**: applies to national critical information infrastructure
  entities and, through contracts, to their suppliers. Incident timers (immediate notice, details within
  6 hours, full report within 14 days) are in INCIDENT-RESPONSE.md.

## Not automated (be honest with auditors)
- No spec-lint: AC IDs, EARS keywords and ASVS IDs are checked by the spec-reviewer agent and by people, not by CI.
- No taint analysis (Psalm) and no mutation-score gate; `pest --mutate` is optional in VERIFY.md.
- No KEV/EPSS enrichment job; triage uses VULN-MGMT.md by hand.
- No metrics job (finding age, MTTR); record them in SAMM-ASSESSMENT.md yearly.
- A private repo on GitHub Free cannot enforce branch rules (SECURITY-FEATURES.md F13).

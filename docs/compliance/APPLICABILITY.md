# Applicability and tailoring

Owner: <name>   Last reviewed: <YYYY-MM-DD>   Next review: <YYYY-MM-DD, at most 12 months>

This page says which standards this project follows, how deeply, and what we deliberately
leave out. Standards are referenced by clause number and title only; the wording here is ours.
The evidence column points to files in this repository. Full mapping: the kit's `docs/STANDARDS.md`.

## 1. Scope of the system
- Product: <app name>, <what it does, for whom>.
- Components: Laravel 13 app (Livewire starter kit: Blade, Livewire, Alpine, Flux), Postgres on Supabase, GitHub (code, CI),
  <host>, <mail/payment providers>.
- Out of scope for this document: <e.g. the client's own IT, end-user devices>.

## 2. What we claim
| Framework | Depth | Notes |
|---|---|---|
| ISO/IEC/IEEE 12207:2026 | Tailored conformance (outcomes, not every activity) | Section 3 lists the tailoring |
| NIST SP 800-218 SSDF v1.1 | Practices PO, PS, PW, RV as mapped in docs/STANDARDS.md | v1.2 draft items (PO.6, PW.10) adopted early |
| OWASP ASVS 5.0.0 | Level <1 / 2> | Checklist: docs/security/ASVS-L2.md |
| OWASP Top 10:2025 | Used as the review checklist | security-reviewer agent |
| ISO/IEC 27001:2022 Annex A | Development-related controls only (table in section 4); not certified | |
| ISO 31000:2018 / ISO/IEC 27005:2022 | Risk process | docs/risk/RISK-REGISTER.md |
| ISO/IEC 25010:2023 | Quality requirements per spec | SPEC.md section "Quality requirements" |
| WCAG 2.2 AA (ISO/IEC 40500:2025) | UI target | docs/ui/, browser a11y tests |
| Malaysia PDPA 2010 (as amended 2024) | Applies: <yes / no> | docs/privacy/DPIA.md |
| EU Cyber Resilience Act | In scope: <yes / no / to confirm with counsel> | Section 5 |
| OWASP SAMM v2 | Yearly self-assessment | docs/compliance/SAMM-ASSESSMENT.md |

## 3. Tailoring (12207 / 15288 process groups)
| Process | Applied? | How, or why not |
|---|---|---|
| Agreement: acquisition, supply | Partly | Brief + SPEC approval + PR approval; suppliers in docs/security/SUPPLIERS.md |
| Life-cycle model management | Yes | The kit workflow (spec, design, tasks, implement, verify, review, PR, learn) |
| Infrastructure management | Yes | WSL2, CI, hooks, `.claude/settings.json` |
| Portfolio / human resource management | Informal | <Owner decides; training noted in AI-USE-POLICY> |
| Quality management / quality assurance | Yes | Definition of Done, CI, reviewers |
| Knowledge management | Yes | docs/learn/LESSONS.md, CLAUDE.md, ADRs |
| Project planning, assessment and control | Yes | TASKS.md, VERIFY.md, REVIEW.md |
| Decision management | Yes | docs/adr/ |
| Risk management | Yes | docs/risk/RISK-REGISTER.md |
| Configuration management | Yes | git, lockfiles, rulesets, protected migrations |
| Measurement | Light | CI coverage, open findings by age |
| Business/mission analysis, stakeholder and software requirements | Yes | docs/brief.md, user stories, SPEC.md |
| Architecture and design definition | Yes | DESIGN.md, THREATS.md, ADRs |
| Implementation, integration, verification, validation | Yes | Test-first loop, Stop gate, CI, `/verify`, user acceptance |
| Transition | Yes | docs/release/RELEASE-CHECKLIST.md |
| Operation and maintenance | Yes | docs/ops/CONTINUITY.md, Dependabot, VULN-MGMT |
| Disposal | <Yes / later> | Retention and end-of-life in CONTINUITY.md and DPIA.md |

## 4. ISO/IEC 27001:2022 Annex A, development controls
| Control | Applied | Evidence |
|---|---|---|
| 5.8 Information security in project management | Yes | SPEC security section, THREATS.md, register entry per feature |
| 5.19-5.23 Supplier relationships, ICT supply chain, cloud services | Yes | docs/security/SUPPLIERS.md, Dependabot, SBOM |
| 5.24-5.28 Incident management | Yes | docs/security/INCIDENT-RESPONSE.md, docs/privacy/BREACH-REGISTER.md |
| 5.30 ICT readiness for business continuity | Yes | docs/ops/CONTINUITY.md |
| 5.34 Privacy and protection of PII | <Yes / N/A> | docs/privacy/DPIA.md |
| 8.4 Access to source code | Yes | GitHub 2FA, ruleset, CODEOWNERS, Claude deny rules |
| 8.8 Management of technical vulnerabilities | Yes | docs/security/VULN-MGMT.md, security.yml |
| 8.9 Configuration management | Yes | `.env.example`, config/ review |
| 8.15 / 8.16 Logging, monitoring | <Yes / partly> | ASVS V16 items, log channels |
| 8.25 Secure development life cycle | Yes | The kit workflow + this file |
| 8.26 Application security requirements | Yes | SPEC "Security and privacy requirements" (ASVS IDs) |
| 8.27 Secure architecture and engineering principles | Yes | DESIGN.md, THREATS.md, ADRs |
| 8.28 Secure coding | Yes | `.claude/rules/`, arch tests, PHPStan, Semgrep |
| 8.29 Security testing in development and acceptance | Yes | Pest negative tests, `/security-check`, ZAP baseline |
| 8.30 Outsourced development | Yes | AI-assisted development: docs/ai/AI-USE-POLICY.md; contractor PR rules |
| 8.31 Separation of dev, test and production | Yes | `.env.testing`, in-memory SQLite, separate Supabase projects |
| 8.32 Change management | Yes | PR template, CI, ruleset |
| 8.33 Test information | Yes | Factories only; no production PII in tests or prompts |
| 8.34 Protection during audit testing | <Yes / N/A> | Pen tests on staging under written rules of engagement |

## 5. Regulatory scope decisions
- **EU CRA:** is this a product with digital elements placed on the EU market? <no: SaaS only, NIS2 may apply to the client | yes: support period ends <date>; vulnerability handling per VULN-MGMT.md; reporting per INCIDENT-RESPONSE.md>. Confirmed by: <counsel / owner>, <date>.
- **PDPA role:** <data controller | data processor for client X>. DPO required? <yes/no, with the threshold check from DPIA.md>.
- **Cyber Security Act 2024 (Malaysia):** are we an NCII entity or a supplier to one? <no | yes: client's sector code of practice applies; any pen tester must hold a NACSA CSSP licence>.

## 6. Accepted gaps
| Gap | Why accepted | Risk ID | Review by |
|---|---|---|---|
| <e.g. no SLSA Build L3 (no reusable workflow yet)> | <cost> | R-<n> | <date> |

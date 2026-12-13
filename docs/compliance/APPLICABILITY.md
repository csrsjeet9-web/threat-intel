# Applicability and tailoring

Owner: repo owner   Last reviewed: 2026-12-13   Next review: 2027-12-13 (or at the first module release, whichever is first)

This page says which standards this project follows, how deeply, and what we deliberately
leave out. Standards are referenced by clause number and title only; the wording here is ours.
The evidence column points to files in this repository. Full mapping: `docs/kit/STANDARDS.md`.

## 1. Scope of the system
- Product: Threat Intelligence Live Updates. Shows new security threats and vulnerabilities from
  trustworthy sources as they happen, ranked by risk, with alerts when a user's assets are affected
  (docs/BRIEF.md, docs/MASTER.md §1).
- Use: **personal / learning, not sold** (`APP_COMMERCIAL=false`). One owner, single-tenant
  (`ABAC_TENANCY=false`).
- Components: Laravel 13 app (Livewire starter kit: Blade, Livewire, Alpine, Flux), Filament 5 admin,
  Laravel Reverb, SQLite now and Supabase Postgres (`threat-intel-dev`, Singapore) later, GitHub
  (code, CI). Hosting, mail and Redis provider: not chosen yet.
- External data suppliers: the feed sources in MASTER §3, each with its own licence record (TI-41).
- Out of scope for this document: end-user devices; the upstream feed providers' own systems.

## 2. What we claim
| Framework | Depth | Notes |
|---|---|---|
| ISO/IEC/IEEE 12207:2026 | Tailored conformance (outcomes, not every activity) | Section 3 lists the tailoring |
| NIST SP 800-218 SSDF v1.1 | Practices PO, PS, PW, RV as mapped in docs/kit/STANDARDS.md | v1.2 draft items (PO.6, PW.10) adopted early |
| OWASP ASVS 5.0.0 | Level 2 (MASTER §2 "Quality") | Checklist: docs/security/ASVS-L2.md |
| OWASP Top 10:2025 | Used as the review checklist | security-reviewer agent |
| ISO/IEC 27001:2022 Annex A | Development-related controls only (section 4); not certified | |
| ISO 31000:2018 / ISO/IEC 27005:2022 | Risk process | docs/risk/RISK-REGISTER.md, risk-register.yaml |
| ISO/IEC 25010:2023 | Quality requirements per spec | MASTER §2 "Quality"; SPEC.md |
| WCAG 2.2 AA (ISO/IEC 40500:2025) | UI target | docs/ui/, browser a11y tests |
| FIRST TLP 2.0 | Every item labelled; matrix enforced by ABAC | MASTER §6, TI-40 |
| Source licences and terms of use | Licence record per source; attribution; export blocks; non-commercial sources allowed only while `APP_COMMERCIAL=false` | MASTER §3, TI-41, TI-42 |
| ISO/IEC 42001 (AI management), AI-use policy | AI-assisted development now; AI features only with module AI- | docs/ai/AI-USE-POLICY.md |
| Malaysia PDPA 2010 (as amended 2024) | Treated as applying (owner decision, 2026-12-13): personal data is stored (account emails, IPs in audit and decision logs); DPIA lite at stage 2 | docs/privacy/DPIA.md |
| EU Cyber Resilience Act | Not in scope: nothing is placed on the EU market | Section 5 |
| Malaysia Cyber Security Act 2024 | Not in scope: not an NCII entity or supplier to one | Section 5 |
| OWASP SAMM v2 | Yearly self-assessment | docs/compliance/SAMM-ASSESSMENT.md |

## 3. Tailoring (12207 / 15288 process groups)
| Process | Applied? | How, or why not |
|---|---|---|
| Agreement: acquisition, supply | Partly | Brief + SPEC approval + PR approval; feed suppliers in docs/security/SUPPLIERS.md and source licence records |
| Life-cycle model management | Yes | The kit workflow (docs/kit/WORKFLOW.md), stages 0-8 |
| Infrastructure management | Yes | Native Windows + Git Bash hooks, CI, `.claude/settings.json` |
| Portfolio / human resource management | No | Single owner, personal project |
| Quality management / quality assurance | Yes | Definition of Done (MASTER §9, docs/definition-of-done.md), CI, reviewers |
| Knowledge management | Yes | docs/learn/LESSONS.md, CLAUDE.md, ADRs |
| Project planning, assessment and control | Yes | docs/ROADMAP.md, TASKS.md, VERIFY.md, REVIEW.md |
| Decision management | Yes | docs/adr/ |
| Risk management | Yes | docs/risk/RISK-REGISTER.md |
| Configuration management | Yes | git, lockfiles, rulesets, protected migrations, additive-only migrations (TI-54) |
| Measurement | Light | CI coverage, open findings by age, per-source health (TI-43) |
| Business/mission analysis, stakeholder and software requirements | Yes | docs/MASTER.md, docs/BRIEF.md, SPEC.md (TI IDs) |
| Architecture and design definition | Yes | DESIGN.md, THREATS.md, ADRs |
| Implementation, integration, verification, validation | Yes | Test-first loop, Stop gate, CI, `/verify`, owner acceptance |
| Transition | Yes | docs/release/RELEASE-CHECKLIST.md |
| Operation and maintenance | Yes | docs/ops/CONTINUITY.md, Dependabot, VULN-MGMT |
| Disposal | Later | Retention per table (MASTER §4) and end-of-life in CONTINUITY.md |

## 4. ISO/IEC 27001:2022 Annex A, development controls
| Control | Applied | Evidence |
|---|---|---|
| 5.8 Information security in project management | Yes | SPEC security section, THREATS.md, register entry per feature |
| 5.19-5.23 Supplier relationships, ICT supply chain, cloud services | Yes | docs/security/SUPPLIERS.md, source licence records (TI-41), Dependabot, SBOM |
| 5.24-5.28 Incident management | Yes | docs/security/INCIDENT-RESPONSE.md, docs/privacy/BREACH-REGISTER.md |
| 5.30 ICT readiness for business continuity | Yes | docs/ops/CONTINUITY.md |
| 5.34 Privacy and protection of PII | Yes, lite | docs/privacy/DPIA.md (scope to confirm, section 5) |
| 8.4 Access to source code | Yes | GitHub 2FA, ruleset, CODEOWNERS, Claude deny rules |
| 8.8 Management of technical vulnerabilities | Yes | docs/security/VULN-MGMT.md, security.yml |
| 8.9 Configuration management | Yes | `.env.example`, config/ review, settings as data (TI-56) |
| 8.15 / 8.16 Logging, monitoring | Yes | ABAC audit and decision logs, fetch-run health (TI-04, TI-43) |
| 8.25 Secure development life cycle | Yes | The kit workflow + this file |
| 8.26 Application security requirements | Yes | SPEC "Security and privacy requirements" (ASVS IDs), TI-05, TI-22, TI-23, TI-40 |
| 8.27 Secure architecture and engineering principles | Yes | DESIGN.md, THREATS.md, ADRs, module contracts (TI-50, TI-51) |
| 8.28 Secure coding | Yes | `.claude/rules/`, arch tests, PHPStan level 8, Semgrep |
| 8.29 Security testing in development and acceptance | Yes | Pest negative tests, fixture tests incl. malformed and oversize payloads, `/security-check`, ZAP baseline |
| 8.30 Outsourced development | Yes | AI-assisted development: docs/ai/AI-USE-POLICY.md |
| 8.31 Separation of dev, test and production | Yes | In-memory SQLite for tests, separate Supabase dev project; no live feed calls in tests or CI |
| 8.32 Change management | Yes | PR template, CI, ruleset |
| 8.33 Test information | Yes | Factories and recorded fixtures only; no production data in tests or prompts |
| 8.34 Protection during audit testing | N/A | No third-party pen test planned |

## 5. Regulatory scope decisions
- **EU CRA:** no. Personal project, not placed on the EU market. Confirmed by: owner, 2026-12-13.
- **PDPA role:** data controller, treated as applying (owner decision, 2026-12-13). Personal data
  stored: user account emails and password hashes, IP addresses and user IDs in the audit and decision
  logs; ransomware victim and breach records may name people. The Act covers processing in commercial
  transactions and this app is personal and non-commercial, so it may strictly fall outside it; we
  follow it anyway because it costs little and is required the moment anyone else uses the app.
  DPIA lite at stage 2 (`personal_data: true` in docs/privacy/DPIA.md). DPO: not required (far below
  every threshold).
- **Cyber Security Act 2024 (Malaysia):** no. Not an NCII entity or a supplier to one.
- **Malaysian Computer Crimes Act 1997 and Communications and Multimedia Act 1998:** relevant to the
  OSINT module only (MASTER §12, OS- guardrails); reviewed before that module starts.

## 6. Accepted gaps
| Gap | Why accepted | Risk ID | Review by |
|---|---|---|---|
| Free Supabase plan has no automatic backups | Personal project, no budget; weekly dump instead | R-2 | 2027-03-13 |
| 99.5% availability target not measured while the app runs only on the owner's machine | No hosting yet; revisit when deployed | - | At first deployment |
| CLAUDE.md is over the 200-line limit (master prompt rule 9) | Known exception: the extra lines are the block that `boost:install` generates and rewrites; the hand-written part stays short | - | When Boost guidelines are next regenerated |

# Data protection impact assessment (lite), Malaysia PDPA

Owner: repo owner   DPO: not required   Last reviewed: 2026-12-13
personal_data: true   <!-- docs-lint reads this line; if true, sections 1-7 must be filled -->

For the Personal Data Protection Act 2010 as amended by the Personal Data Protection (Amendment)
Act 2024 (in force in stages on 1 Jan, 1 Apr and 1 Jun 2025), plus the Commissioner's guidelines on
breach notification and DPOs (Feb 2025). Terms follow ISO/IEC 29100. This is a working record, not
legal advice. Update it whenever a spec adds or changes personal data.

Scope: SPEC 001 (core release, TI-01 to TI-56), as designed in specs/001-core/DESIGN.md. This is the
DPIA lite agreed at stage 0 (BRIEF §7, APPLICABILITY §5) and required by MASTER §8 item 2. Privacy
threats come from specs/001-core/THREATS.md (001-P1 to 001-P7).

## 1. Our role
- Role: data controller (the owner decides purposes). The app is personal and non-commercial, so the
  PDPA may strictly not apply (it covers commercial transactions); it is followed anyway (APPLICABILITY §5).
- DPO threshold check (any one means a DPO is required): more than 20,000 data subjects **n**;
  more than 10,000 data subjects' sensitive data, incl. financial **n**; regular and systematic
  monitoring **n** (the app monitors threat feeds, not people). DPO: not required.

## 2. Data inventory
| Field | Category | Sensitive? | Source | Purpose | Lawful basis / notice | Retention | Location (system, region) |
|---|---|---|---|---|---|---|---|
| name, email | contact | no | user | login, alerts, admin notices | consent at sign-up; privacy notice | account life + 30 days | Supabase `laravel.users`, Singapore |
| password hash | credential | no (secret) | user | login | contract | account life | Supabase, Singapore |
| 2FA secret, recovery codes, passkeys | credential | no (secret, encrypted) | user | login | contract | account life | Supabase, Singapore |
| feed role, ABAC attributes | account | no | admin | access control | contract | account life | Supabase, Singapore |
| user id and IP in access audit and decision logs | online identifier | no | request | security, audit (ASVS V16) | legitimate interest; privacy notice | indefinite (kit default); reviewed at the first release | Supabase `access_audit_logs`, `access_decision_logs`, Singapore |
| assets and watch rules (vendor, product, CPE, package, domain, IP range) | user content (reveals the user's systems) | no | user | match items, alert the user (TI-31) | consent (user enters them) | until the user deletes them or the account | Supabase `assets`, `watch_rules`, Singapore |
| alert targets (Slack/webhook URL, Telegram chat id) and webhook secrets | contact / secret | no (encrypted) | user | deliver alerts (TI-32) | consent | until deleted or account deletion | Supabase `alert_targets`, Singapore |
| quiet hours, timezone, digest opt-in | preference | no | user | alert timing (TI-32.2, TI-32.5) | consent | account life | Supabase `user_notification_preferences`, Singapore |
| alerts | user content | no | system | show and deliver matches | consent | 365 days after delivery | Supabase `alerts`, Singapore |
| triage reasons, export approvals (with user id) | audit | no | user | team record, audit (TI-33, TI-44.2) | legitimate interest; privacy notice | indefinite (audit) | Supabase `triage_events`, `export_approvals`, Singapore |
| names in ransomware-victim and breach records | third-party data from public feeds | no | public feeds (RansomLook, HIBP catalogue, ransomware.live) | threat intelligence | legitimate interest; data already public | as item tables (indefinite), raw payload 90 days | Supabase `ransomware_victims`, `breaches`, `raw_items`, Singapore |

Sensitive personal data under the PDPA includes health, political opinions, religious beliefs, criminal
records and (since 2025) **biometric data**. None is collected. Passkeys store a public key, not biometrics.
Financial data counts toward the DPO threshold. None is collected.

## 3. Processors and transfers
| Recipient | Role | Data | Country / region | Safeguard | Contract / DPA |
|---|---|---|---|---|---|
| Supabase | processor (database host) | all stored data | Singapore (`threat-intel-dev`) | DPA, encryption at rest, TLS (`DB_SSLMODE=require`), Data API off, private schema | Supabase DPA (to record at the SB prompts) |
| GitHub | processor (code, CI) | no personal data in repo or CI logs | US | policy: fixtures hold no personal data; gitleaks | GitHub terms |
| Anthropic (Claude Code) | AI provider for development | **none by policy** (no production data, no PII in prompts) | US | docs/ai/AI-USE-POLICY.md | Anthropic commercial terms |
| Mail provider | processor | email, name, alert content | not chosen yet (local driver writes to the log) | to record when chosen | to record when chosen |
| Slack, Telegram, user webhooks | recipients the user chooses | alert content (item ids, titles, priority; never TLP:RED) | varies | user's own choice; HTTPS; webhook HMAC | user's own accounts |
| HIBP breach catalogue | data source | none sent (catalogue download only, no lookups) | US / AU | no personal data leaves the app | CC BY 4.0 |
| Have I Been Pwned (if `uncompromised()`) | recipient | first 5 chars of SHA-1 of a password | US / AU | k-anonymity | HIBP terms |

Cross-border transfers: since 1 Apr 2025 the transfer rules rely on the destination having substantially
similar law or equivalent protection (the old whitelist is gone). Supabase is in Singapore (PDPA 2012,
substantially similar). GitHub and Anthropic receive no personal data by policy.

## 4. Security measures (link evidence)
- In transit: TLS everywhere (`DB_SSLMODE=require`, HTTPS-only outbound TI-05.1, WSS for Reverb).
- At rest: Supabase encryption; encrypted casts for alert targets and webhook secrets; API keys
  encrypted and write-only (TI-43.2).
- Access control: ABAC policies and owner checks (ASVS V8; TI-31.1, TI-40.2).
- Logging without PII beyond user id and IP (ASVS V16.2.5); secrets never logged.
- Backups: docs/ops/CONTINUITY.md (R-2). Breach response: docs/security/INCIDENT-RESPONSE.md and
  docs/privacy/BREACH-REGISTER.md.

## 5. Data subject rights
| Right | How we meet it | AC / test |
|---|---|---|
| Access | Profile and settings pages show account data; assets, watch rules, alert targets and alerts are listed on their own pages | TI-31.1 |
| Correction | Profile page (starter kit); users edit their own assets, rules and targets | TI-31.1 |
| Data portability (since 1 Jun 2025) | **Gap**: no per-user export in the core (SPEC Q-20 left it to this DPIA; no AC added). Interim: on request the owner exports the user's rows by hand within 21 days | none yet: to be specced as a later item |
| Withdrawal of consent / deletion | Delete-account page (starter kit) removes the user; assets, rules, targets, preferences and alerts cascade. Audit rows keep the user id (legitimate interest) | starter-kit tests; FK cascades in DESIGN §1.5 |
| Prevent processing for direct marketing | Not applicable: no marketing. Alert channels and the digest are opt-in (TI-32.5) | TI-32.5 |
| Privacy notice | A short notice page listing the data above, purposes, retention and contact: to add with the first user-facing screen | UI track |

## 6. Privacy threats (LINDDUN summary)
From specs/001-core/THREATS.md:
- Linking (001-P1): assets and watch rules reveal a user's stack. Owner-only, never broadcast on
  shared channels, never sent to enrichment.
- Identifying (001-P2): victim and breach records may name people. Only what the public source
  publishes; no enrichment of names.
- Non-repudiation (001-P3): triage and approval history is attributed on purpose; stated in the notice.
- Detecting (001-P4): decision and audit logs show who viewed sensitive items. Only `audit.view` /
  `decisions.view` admins can read them.
- Data disclosure (001-P5): alert targets encrypted; secrets write-only; logs redact them.
- Unawareness (001-P6): privacy notice.
- Non-compliance (001-P7): retention per table below; portability gap recorded above.

## 7. Retention and disposal
| Data | Keep | How |
|---|---|---|
| Accounts | account life + 30 days | delete-account flow; scheduled purge of soft-deleted accounts if added later |
| raw_items | 90 days | drop old monthly partitions (Postgres); `MassPrunable` + daily `model:prune` (SQLite) |
| indicator_sightings | 365 days | as above |
| fetch_runs | 180 days | `MassPrunable` |
| alerts | 365 days after delivery | `MassPrunable` |
| assets, watch rules, alert targets, preferences | until the user deletes them or the account | FK cascade |
| access audit and decision logs | indefinite (kit default, DESIGN §1.8) | reviewed at the first release |
| triage_events, export_approvals | indefinite (audit) | append-only |
| Backups | as CONTINUITY.md (weekly dump, rotated) | off-site, encrypted |

Values follow DESIGN §1.8 and ADR-0010 (proposals until the owner approves them).

## 8. Decision
Residual risk: low to medium (medium only for the missing portability export). Proceed? yes with
conditions: (1) privacy notice before anyone other than the owner uses the app; (2) portability
export specced before a second user is invited; (3) mail provider and Supabase DPA recorded in §3.
Signed off by: pending, repo owner to sign after review. Risks recorded: R-8, R-9, R-15, R-16.

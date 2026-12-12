# Data protection impact assessment (lite), Malaysia PDPA

Owner: <name>   DPO: <name / not required>   Last reviewed: <YYYY-MM-DD>
personal_data: <true | false>   <!-- docs-lint reads this line; if true, sections 1-7 must be filled -->

For the Personal Data Protection Act 2010 as amended by the Personal Data Protection (Amendment)
Act 2024 (in force in stages on 1 Jan, 1 Apr and 1 Jun 2025), plus the Commissioner's guidelines on
breach notification and DPOs (Feb 2025). Terms follow ISO/IEC 29100. This is a working record, not
legal advice. Update it whenever a spec adds or changes personal data.

## 1. Our role
- Role: <data controller (we decide purposes) | data processor for <client>>. Since 1 Apr 2025 processors
  are directly bound by the Security Principle.
- DPO threshold check (any one means a DPO is required): more than 20,000 data subjects <y/n>;
  more than 10,000 data subjects' sensitive data, incl. financial <y/n>; regular and systematic
  monitoring <y/n>. DPO must be reachable in Malaysia and proficient in Malay and English.

## 2. Data inventory
| Field | Category | Sensitive? | Source | Purpose | Lawful basis / notice | Retention | Location (system, region) |
|---|---|---|---|---|---|---|---|
| email | contact | no | user | login, notices | consent at sign-up; privacy notice | account life + 30 days | Supabase `laravel.users`, <region> |
| password hash | credential | no (secret) | user | login | contract | account life | Supabase |
| <IP address in logs> | online identifier | no | request | security | legitimate interest | <30 days> | host logs |

Sensitive personal data under the PDPA includes health, political opinions, religious beliefs, criminal
records and (since 2025) **biometric data**. Financial data counts toward the DPO threshold.

## 3. Processors and transfers
| Recipient | Role | Data | Country / region | Safeguard | Contract / DPA |
|---|---|---|---|---|---|
| Supabase | processor (database host) | all stored data | <region> | DPA, encryption at rest, TLS | <link> |
| GitHub | processor (code, CI) | no personal data in repo or CI logs | US | policy: no PII in fixtures/logs | <link> |
| Anthropic (Claude Code) | AI provider for development | **none by policy** (no production data, no PII in prompts) | US | AI-USE-POLICY.md | <commercial terms link> |
| <Mail provider> | processor | email, name | | | |
| Have I Been Pwned (if `uncompromised()`) | recipient | first 5 chars of SHA-1 of a password | | k-anonymity | |

Cross-border transfers: since 1 Apr 2025 the transfer rules rely on the destination having substantially
similar law or equivalent protection (the old whitelist is gone). Record the basis for each transfer.

## 4. Security measures (link evidence)
Encryption in transit (TLS, `DB_SSLMODE`), at rest (Supabase), access control (policies, ASVS V8),
logging without PII (ASVS V16.2.5), backups (CONTINUITY.md), breach response (INCIDENT-RESPONSE.md).

## 5. Data subject rights
| Right | How we meet it | AC / test |
|---|---|---|
| Access | <account page / export> | |
| Correction | settings page | |
| **Data portability** (since 1 Jun 2025) | per-user export as JSON/CSV | AC-<n> |
| Withdrawal of consent / deletion | delete or anonymise account | AC-<n> |
| Prevent processing for direct marketing | opt-out flag | |

## 6. Privacy threats (LINDDUN summary)
From THREATS.md / THREAT-MODEL.md: <linking, identifying, detecting, data disclosure, unawareness,
non-compliance: one line each with mitigation>.

## 7. Retention and disposal
<Per table: how long, how deleted (`model:prune`, scheduled job), backups' own retention.>

## 8. Decision
Residual risk: <low / medium / high>. Proceed? <yes / yes with conditions / no>.
Signed off by: <name, role, date>. Risks recorded: <R-n>.

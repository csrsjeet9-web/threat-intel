# Incident response

Owner: <name>   Deputy: <name>   Last exercised: <YYYY-MM-DD>

Covers security incidents, personal-data breaches and actively exploited vulnerabilities.
Structure follows the incident-management controls of ISO/IEC 27001:2022 Annex A 5.24-5.28
(planning, assessment, response, learning, evidence), in our own words.

## 1. Roles
| Role | Who | Contact |
|---|---|---|
| Incident lead (decides, communicates) | | |
| Technical lead (contains, fixes) | | |
| DPO / privacy contact | | |
| Client contact (if we are a processor) | | |

## 2. Severity
| Level | Examples | Response |
|---|---|---|
| SEV1 | Personal data exposed; production compromised; secret used by an attacker | Start now, all hands, timers below |
| SEV2 | Vulnerability with a working exploit, no evidence of use; secret leaked but not used | Same day |
| SEV3 | Suspicious activity, failed attack, low-impact bug | Next working day |

## 3. First hour checklist
1. Write down the time you became aware (the regulatory clocks start here).
2. Contain: disable the feature or account, block the IP, put the app in maintenance (`php artisan down --secret=...`).
3. Preserve evidence: copy logs (app, web server, Supabase logs: 1-day retention on the free plan, so export now), note commit SHAs.
4. **Rotate secrets** that may be exposed: `APP_KEY` (keep the old one in `APP_PREVIOUS_KEYS`), DB password
   (Supabase dashboard), API keys, GitHub tokens (`gh auth refresh` / revoke PATs), Supabase keys.
   A secret pasted into a chat, prompt, issue or commit counts as exposed.
5. Open a private record: a GitHub draft security advisory or a private issue. No details in public channels.
6. Decide severity and which timers in section 4 apply.

## 4. Regulatory timers (from awareness; confirm with counsel)
| Regime | Applies when | Deadline |
|---|---|---|
| **PDPA** (Malaysia), breach notification | Personal data breach likely to cause significant harm, or affecting more than 1,000 data subjects | Commissioner within **72 hours** (explain any delay); affected individuals within **7 days** after notifying the Commissioner; log every breach in BREACH-REGISTER.md and keep it **at least 2 years** |
| **EU CRA** (if in scope per APPLICABILITY.md) | Actively exploited vulnerability or severe incident in a product with digital elements | ENISA Single Reporting Platform: early warning **24 h**, notification **72 h**, final report **14 days** after a fix (vulnerability) or **1 month** (incident) |
| **Cyber Security Act 2024** (Malaysia) | We are an NCII entity, or our NCII client's code of practice flows down to us | Notify at once; further details within **6 hours**; full report within **14 days** (or as the client's contract requires) |
| Client contract | We are a processor | <contractual deadline, often 24-48 h> |

## 5. Communication templates
**To the client / Commissioner (facts only):** what happened, when it was discovered, data and
number of people affected (or best estimate), what we have done, what we will do, contact person.
**To affected users:** what happened in plain words, what data, what we are doing, what they should
do (e.g. change password), how to contact us. No speculation, no blame.

## 6. Recovery and closure
- Fix through the normal flow (failing test first), release, verify in production.
- Restore from backup if data was damaged (CONTINUITY.md restore procedure).
- Post-incident review within 10 working days: timeline, root cause, what worked, what to change.
  Write it to docs/learn/LESSONS.md and add or re-score entries in the risk register.

## 7. AI-specific cases
- Claude Code ran a harmful command or changed something it should not: stop the session, `git
  status`/`git reflog`, restore, and turn the gap into a deny rule or hook (stage 8).
- A secret appeared in a prompt or a transcript: rotate it (step 4) and note it in BREACH-REGISTER.md
  only if personal data was involved.

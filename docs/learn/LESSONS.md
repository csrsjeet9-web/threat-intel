# Lessons learned

One row per lesson from stage 8, a review, an incident or a near miss. The point is the
**change made**: a lesson that changes nothing is a diary entry. (SSDF RV.3 root cause,
SSDF v1.2 draft PO.6 continuous improvement, ISO 31000 continual improvement.)

| Date | What happened | Root cause (why, not who) | Change made (rule / hook / deny rule / arch test / template / CI job) | Where (file) | Linked IDs (risk, finding, incident) |
|---|---|---|---|---|---|
| | | | | | |

Rules of thumb:
- Corrected Claude twice for the same thing: add a line to CLAUDE.md Gotchas or `.claude/rules/`.
- A rule that must never be broken: make it a hook, a deny rule or an arch test instead of more text.
- A class of vulnerability found once: add a Semgrep rule, an arch test or an ASVS ID to the spec template.

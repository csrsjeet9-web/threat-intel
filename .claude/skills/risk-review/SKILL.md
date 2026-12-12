---
name: risk-review
description: Review and update the risk register (docs/risk/risk-register.yaml and RISK-REGISTER.md) following the ISO 31000 process - identify new risks from the current stage's artefacts, analyse and evaluate them against the appetite, propose treatment, and check what the CI risk-gate will say. Use at each stage gate, after reviews, after a CVE or incident, and before a release.
argument-hint: "[stage: brief|spec|design|tasks|verify|review|release|operate|learn] [spec folder]"
---

# /risk-review: keep the register true

Stage and scope: $ARGUMENTS (default: infer from `.kit-state/active-spec` and the files present).

1. **Context:** read section 1 of docs/risk/RISK-REGISTER.md (scales, appetite, acceptor). If it still has
   placeholders, ask the user to fill them first (stage 0).
2. **Identify** new risks from what this stage produced:
   - spec: risky out-of-scope items, open questions, personal data (PDPA) without export/delete ACs;
   - design: THREATS.md rows not fully mitigated by an AC;
   - review: REVIEW.md findings not fixed now;
   - release/operate: open vulnerabilities past SLA (VULN-MGMT.md), supplier changes, incidents;
   - AI: anything in docs/ai/AI-USE-POLICY.md section 6 that showed up in this work.
3. **Analyse and evaluate:** likelihood and impact 1-5, score = L x I, compare with the appetite.
4. **Treatment:** propose avoid / reduce (name the task, AC or control) / transfer / accept. Acceptance
   needs the named acceptor and an `accepted_until` date; you never accept a risk yourself.
5. **Monitor:** re-score existing entries whose treatment landed (tests passed: lower `residual`);
   close entries that no longer apply; flag `review_by` dates within 14 days.
6. Show the proposed YAML diff and the summary-table diff and wait for approval. Then edit both files.
7. Run the gate locally and show the output:
   `python3 .github/scripts/risk-gate.py docs/risk/risk-register.yaml` (needs PyYAML; if missing say so).

---
name: threat-model
description: Write or update specs/NNN-slug/THREATS.md for a feature (four questions, Mermaid data flow, STRIDE and LINDDUN tables, every mitigation tied to an AC, ASVS ID or risk-register entry). Use in plan mode right after the DB schema of /design is approved, for any feature with new tables, roles, personal data, money, uploads, webhooks or external calls. Also updates the system model docs/security/THREAT-MODEL.md when asked.
argument-hint: "<spec folder, e.g. specs/003-invoices> | system"
disable-model-invocation: true
---

# /threat-model: what can go wrong, and what we do about it

Target: $ARGUMENTS (a spec folder; `system` for docs/security/THREAT-MODEL.md; empty = `.kit-state/active-spec`).
Do not write application code. Plan mode is fine: show the content and let the user approve the write.

1. Read SPEC.md (ACs, Permissions, Data, ASVS section), the approved schema in DESIGN.md, and
   docs/security/THREAT-MODEL.md (system model). Read the routes, policies and Livewire components the
   feature touches.
2. **What are we working on?** Two or three sentences and a small Mermaid flowchart: actors, Livewire
   components / controllers, policies, tables, external services, and any new trust boundary.
3. **What can go wrong?** One STRIDE row per credible threat per element or flow. Always consider, for
   this stack: IDOR on every `{id}` and every Livewire public property holding an ID (needs `#[Locked]`
   + authorization in each action); mass assignment; missing authorization in a Livewire action;
   webhook spoofing/replay; upload abuse; SSRF; secrets in logs; failure paths that fail open
   (Top 10:2025 A10). Add LINDDUN rows when personal data is stored. Score likelihood and impact 1-5.
   Skip threats with no realistic path; say why in one line if the user might expect them.
4. **What are we going to do about it?** Every threat gets one of:
   - an acceptance criterion in SPEC.md (propose the exact EARS text, `Source: NNN-Tn`),
   - an ASVS 5.0 ID added to SPEC.md's security table (IDs from docs/security/ASVS-L2.md only; never invent IDs),
   - a risk-register entry (docs/risk/risk-register.yaml + the summary table) with owner and review date
     when it is not fully mitigated. Use `/risk-review` conventions.
5. Write THREATS.md from `specs/_template/THREATS.md`. Leave section 4 ("Did we do a good enough job?")
   for the stage 6 security review.
6. Show the user: the threat table, the proposed new ACs and ASVS IDs, the new risk entries. Wait for
   approval before editing SPEC.md (an approved spec changes only with the user's OK).

For `system`: same four questions for the whole app (actors, assets, trust boundaries including the AI
provider and CI), written to docs/security/THREAT-MODEL.md.

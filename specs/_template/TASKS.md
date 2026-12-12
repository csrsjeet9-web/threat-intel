# TASKS NNN: <Feature name>

Spec: ./SPEC.md   Design: ./DESIGN.md
Rules: one task = one vertical slice = one prompt = tests first = one commit. Keep the gate green after each task.
Every task lists the acceptance tests that must exist and pass before it is done. `/clear` between tasks.

- [ ] **T1 <short name>** - ACs: AC-1, AC-2
  - Acceptance tests (write first): tests/Feature/XTest.php: `it('... (AC-1)')`, `it('... (AC-2)')`, plus edge cases: guest, other user, invalid input
  - Files: <migration, model, factory, controller, route>
  - Check by hand: <optional>
- [ ] **T2 <short name>** - ACs: AC-3 (depends on T1)
  - Acceptance tests (write first): ...
  - Files: ...

Coverage: AC-1 T1, AC-2 T1, AC-3 T2
Threats: NNN-T1 T1, NNN-T2 T2   <!-- every THREATS.md mitigation -->
Risks: <R-n Tn, or none>   <!-- treatments from docs/risk/risk-register.yaml -->

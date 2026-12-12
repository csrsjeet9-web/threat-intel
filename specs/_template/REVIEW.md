# REVIEW NNN: <Feature name>

Spec: ./SPEC.md   Branch: <branch>   Base: main   Date: <YYYY-MM-DD>

## 1. Spec review (@agent-spec-reviewer)
Verdict: <READY | NOT READY>
| AC | Verdict | Gap |
|---|---|---|
| AC-1 | MET | |

## 2. Security review (/security-check)
Verdict: <PASS | FAIL>   OWASP Top 10:2025 passes completed: authz, inputs, secrets, tests, hardening.
| ID | Severity | CVSS 4.0 (B or BT) | ASVS / Top 10 | File:line | Status | Fix commit or risk ID |
|---|---|---|---|---|---|---|
| S-1 | High | | V8.2.2 / A01 | | fixed | <sha> |

ASVS IDs from SPEC verified: <V8.2.2 met, V2.2.1 met, ...>
Dependency results: composer audit <...>, npm audit <...>, OSV <...>.

## 3. Threats verified (THREATS.md question 4)
| Threat | Mitigation proven by | OK |
|---|---|---|
| NNN-T1 | `it('forbids other users (AC-6)')` | yes |

## 4. Simplifier pass
<What was simplified; gate exit code after it.>

## 5. Accepted risks (copied to docs/risk/risk-register.yaml)
| Risk ID | Finding | Accepted by | Until |
|---|---|---|---|
| | | | |

Reviewer(s): <names / agents>   Human sign-off: <name, date>

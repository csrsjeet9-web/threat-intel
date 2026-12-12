## What and why
Spec: specs/NNN-slug/SPEC.md   Closes: #
AI-assisted: <yes (Claude Code) / no>

## Acceptance criteria -> tests
| AC | Test |
|---|---|
| AC-1 | tests/Feature/... `it('... (AC-1)')` |

## Security
- Threats addressed (THREATS.md IDs): <NNN-T1, NNN-T2 / none: no full-flow change>
- ASVS 5.0 IDs verified: <V8.2.2, V2.2.1 / none>
- Risks accepted (register IDs, with acceptor): <R-n by name / none>
- SBOM / VEX changed: <dependencies added, removed or bumped: yes/no; VEX statements added: yes/no>
- Personal data added or changed (DPIA updated): <yes/no>

## Definition of done
- [ ] Pint, PHPStan, Pest green locally (`composer qa`); `npm run build` passes (and `npm run types:check` on the React alternative) if the UI changed
- [ ] Every AC has a test; negative/authorization cases covered
- [ ] `composer audit` and `npm audit` clean (or advisories triaged per docs/security/VULN-MGMT.md)
- [ ] spec-reviewer READY, security-reviewer no open High/Medium (specs/NNN-slug/REVIEW.md)
- [ ] VERIFY.md filled with real command output
- [ ] UI changes: browser a11y tests green; screenshots light/dark/mobile attached
- [ ] Docs / ADR updated; risk register touched if anything was found or accepted

## Risks and rollout notes
<migrations, config, env vars to add (names only), feature flags, rollback>

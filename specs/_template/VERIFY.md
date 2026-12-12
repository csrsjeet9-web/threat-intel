# VERIFY NNN: <Feature name>

Spec: ./SPEC.md   Date: <YYYY-MM-DD>   Commit: <sha>   By: <Claude session / name>

Test completion report (a light version of an ISO/IEC/IEEE 29119-3 completion report).
`/verify` fills this in. Paste the **command and its real output** (trimmed), never a summary.

## 1. Gate and suite
| Check | Command | Result (key output line) |
|---|---|---|
| Quality gate | `bash .claude/hooks/stop-quality-gate.sh </dev/null; echo $?` | |
| Tests | `vendor/bin/pest` | <N passed, M assertions> |
| Coverage | `vendor/bin/pest --coverage --min=80` | <% or "no coverage driver"> |
| Mutation (optional) | `vendor/bin/pest --mutate --covered-only --parallel` (changed classes) | <score> |
| Types (front end, React alternative only) | `npm run types:check` | <n/a on Livewire> |
| Build | `npm run build` | <bundle size of main entry> |

## 2. Acceptance criteria
| AC | Test(s) | Result |
|---|---|---|
| AC-1 | `tests/Feature/...` `it('... (AC-1)')` | pass |

## 3. Security and dependencies
| Check | Command | Result |
|---|---|---|
| PHP advisories | `composer audit --locked --abandoned=report` | |
| JS advisories | `npm audit --audit-level=high` | |
| Routes and middleware | `php artisan route:list --path=<path> -v` | <auth on every route?> |
| ASVS IDs from SPEC | (listed in SPEC) | <each: test that proves it> |
| Threat mitigations | THREATS.md section 3 | <each: test or risk ID> |

## 4. UI (if the feature has UI)
| Check | Command / method | Result |
|---|---|---|
| Browser smoke + a11y | `vendor/bin/pest tests/Browser` (pest-plugin-browser, Playwright) | |
| WCAG 2.2 AA incl. target size | `npx playwright test tests/e2e/a11y.spec.ts` | <target-size in passes/violations?> |
| Screenshots light/dark/mobile | paths | |
| Keyboard-only walk-through | manual | |

## 5. Exercised for real
<What was clicked or called, by whom, and what was seen: log lines, mail in the catcher, rows in the DB.>

## 6. Deviations and not verified
- <anything not run, and why>

# MODULE: {{Name}}

<!-- Template for every module (TI-50, DESIGN 001 §13, ADR-0013). `php artisan make:ti-module {{Name}}`
     copies this file to app/Modules/{{Name}}/MODULE.md and fills {{Name}}, {{name}} and {{PREFIX}}.
     Keep every heading; write "none" where a section does not apply. -->

## Summary
- Key: `{{name}}`
- ID prefix: `{{PREFIX}}-` (TI-55); spec: `docs/modules/{{name}}/SPEC.md`
- Pennant flag: `module-{{name}}` (default off, TI-52)
- Owner: <name>
- Status: <Draft | Built | Enabled in production>

## Contracts implemented (TI-51)
| Contract | Version built against | Class |
|---|---|---|
| <e.g. Importer> | <1.0> | <App\Modules\{{Name}}\...> |

## Events
| Event | Version | Listens / emits | Class |
|---|---|---|---|
| <e.g. ItemRescored> | <1.0> | <listens> | <listener class> |

## ABAC resources and actions (TI-53)
| Resource type (morph alias) | Actions | Policies (`Policies/abac.php`) |
|---|---|---|
| <alias> | <view, ...> | <policy keys; default deny for anything not listed> |

## Routes, menus, jobs and channels (TI-52)
| Kind | Name | Notes |
|---|---|---|
| Route | <{{name}}.index> | behind `module:{{name}}` |
| Menu | <label> | |
| Job / schedule | <class, queue, frequency> | dropped when the flag is off for its scope |
| Channel | <private channel name> | ABAC check in the callback |

## Migrations (TI-54)
Additive only; they run whatever the flag (ADR-0013). Destructive changes use expand-and-contract.
| Migration | Tables / columns |
|---|---|
| <file> | <tables> |

## Config and settings (TI-56)
| Key | Default | Where it is changed |
|---|---|---|
| `{{name}}.<key>` | <value> | <config / admin settings> |

## Tests
`tests/Modules/{{Name}}/` - list the test files and the IDs they cover.

## VERIFY lines
Each `{{PREFIX}}-xx` ID has a line in `docs/modules/{{name}}/VERIFY.md`.

## CHANGELOG
Each release of this module adds an entry under `CHANGELOG.md` naming `{{Name}}` and its IDs (TI-55).

## Threats and risks
New THREATS.md rows and risk-register entries for this module (MASTER §11: each release updates both).

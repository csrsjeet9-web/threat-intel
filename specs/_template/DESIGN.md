# DESIGN NNN: <Feature name>

Spec: ./SPEC.md   Status: Draft   <!-- Draft -> Approved -->

## DB schema (review this first: everything downstream depends on it)
| Table | Column | Type | Null | Index / FK | Notes |
|---|---|---|---|---|---|
| <notes> | <user_id> | <foreignId> | no | FK users, cascade | owner |

## Approach
<A few sentences. Which existing code it follows (file paths).>

Rejected alternatives:
- <option> - <one-line reason>

## Changes by layer
| Layer | File | Change |
|---|---|---|
| Migration | database/migrations/<ts>_create_x_table.php | new table x (cols, indexes, FKs, down()) |
| Model | app/Models/X.php | fillable allowlist, casts, relations |
| Factory | database/factories/XFactory.php | |
| Policy | app/Policies/XPolicy.php | view/update/delete: owner only |
| Form Request | app/Http/Requests/StoreXRequest.php | rules from SPEC "Validation" |
| Controller | app/Http/Controllers/XController.php | |
| Routes | routes/web.php | `auth` middleware, names |
| Views / Resources | | |

## Authorization
| AC | Enforced by |
|---|---|
| AC-2 | XPolicy::update via Gate::authorize in XController::update |

## Data and migration notes
<Backfill? Large table? Locking? Rollback plan.>

## Test plan (every AC appears)
| AC | Test file | Test name(s) |
|---|---|---|
| AC-1 | tests/Feature/XTest.php | it('... (AC-1)') |

## Threats (full-flow features)
See ./THREATS.md (`/threat-model`). Where each mitigation lives:
| Threat | Mitigation in code | Test |
|---|---|---|
| NNN-T1 | XPolicy::view; `#[Locked] public int $noteId` in the Livewire component | `it('forbids other users (AC-6)')` |

## Risks and open questions
- <risk> - <mitigation>

## ADRs
- <docs/adr/NNNN-title.md, if a decision needed recording>

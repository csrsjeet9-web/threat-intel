# ADR 0013: Module structure, flag gating and the module boundary

Date: 2026-12-13   Status: Accepted

## Context
MASTER §11 (TI-50 to TI-56) makes the app a core plus modules, and MASTER §8.6 runs E0 (make the app
module-ready) right after stage 3. The approved TASKS.md built TI-50 to TI-54 in T01-T03, but DESIGN.md
said nothing about where a module's parts live, how a disabled module registers nothing, how it
registers with ABAC and the policy simulator, which core classes it may use, or how contracts are
versioned. Three points could not be met literally and needed an owner decision (2026-12-13):
- TI-50 lists "tests" among the things inside `app/Modules/<Name>/`;
- TI-52 allows a flag per tenant, but Laravel registers routes at boot, before the user or tenant is known;
- TI-52 says nothing about a disabled module's tables.

## Decision
DESIGN.md §13 is the design. In short:
1. **Layout:** `app/Modules/<Name>/` holds the service provider (extends
   `App\Core\Modules\ModuleServiceProvider`), `MODULE.md`, `config/`, `database/migrations/`,
   `routes/`, `Livewire/`, `Filament/` and `Policies/abac.php`. Modules are listed in
   `config/modules.php`. **Tests live in `tests/Modules/<Name>/`** (owner decision Q1), because the
   Pest/phpunit suites, `autoload-dev` and the test-writer hook all work on `tests/`.
2. **Flag gating** (owner decision Q2): one Pennant flag per module, declared in
   `config('admin-panel.features')`, default off. **Off globally** = no routes, menus, Filament
   resources, Livewire components, schedule entries or channels are registered, and queued module jobs
   are dropped. **On globally but off for a tenant or user** = routes stay registered but the
   `module:<name>` middleware answers 404, menus are hidden, jobs are dropped and channel callbacks deny.
3. **Migrations always run** (owner decision Q3), whatever the flag, so switching a module on needs no
   deploy (TI-56). They stay additive only (TI-54); the T03 guard also scans module migrations.
4. **ABAC:** the provider merges `Policies/abac.php` and registers morph aliases, so the kit simulator
   lists the module's resource types. Default deny; core deny policies win.
5. **Boundary:** a Pest `arch()` rule allows modules only the core contracts, events, the module base
   provider, the value objects in contract signatures, the kit's public ABAC API and `App\Models\User`.
   It also runs over the test-only dummy module, so it is never vacuous.
6. **Versioning:** contracts and events declare `VERSION = 'MAJOR.MINOR'`. Additive = MINOR. Breaking =
   MAJOR, needs an ADR, and the old version stays `@deprecated` for one release.
7. **Generator:** `php artisan make:ti-module <Name>` creates the skeleton; its MODULE.md comes from
   `docs/modules/_template/MODULE.md`, the only template.

## Consequences
- New capabilities (TVM first) start with `make:ti-module` and one line in `config/modules.php`; no core
  file is edited.
- With a tenant-level "off", a module's URLs exist but answer 404; TI-52's "adds no routes" holds
  literally only for a global "off". Tests cover both states (T02).
- A disabled module's tables exist in every environment.
- `tests/Modules/<Name>/` is part of the default suite, so CI runs module tests with the core (TI-55).
- Contract changes cost an ADR and a deprecation release; modules record the versions they use in
  MODULE.md.

## Alternatives considered
- Tests inside `app/Modules/<Name>/tests` (TI-50 literally) - needs extra suites and autoload paths, and
  the test-writer hook would refuse the writes.
- Re-registering routes per request for per-tenant flags - not possible with cached routes; a 404
  middleware gives the same user-visible result.
- Running a module's migrations only when it is enabled - enabling would then need a deploy step and
  could fail half-way on a live system.
- A strict "contracts and events only" arch rule - would forbid the value objects the contracts
  themselves use (`Cursor`, `RawBatch`, `Licence`, records).

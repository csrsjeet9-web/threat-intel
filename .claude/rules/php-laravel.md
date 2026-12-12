---
paths:
  - "app/**/*.php"
  - "routes/**/*.php"
  - "config/**/*.php"
---

# PHP and Laravel code rules

- Search for an existing implementation of the same kind of thing first and follow it. Do not add a second pattern.
- Typed parameters, return types and properties everywhere. PHPDoc only for generics and array shapes (`array<int, Note>`, `array{id: int}`).
- Validation lives in Form Requests. Controllers pass `$request->validated()` to models, never `$request->all()`.
- Authorization lives in Policies. Every controller action that touches a user-owned record authorizes it (`Gate::authorize`, `$this->authorize`, `can:` middleware or `FormRequest::authorize`).
- Mass assignment: models declare an allowlist (`#[Fillable([...])]` on Laravel 13, or `$fillable`). Never `#[Unguarded]`, `$guarded = []` or `Model::unguard()`.
- `env()` only inside `config/*.php`. Elsewhere use `config('x.y')`.
- No raw SQL with interpolated values. Use the query builder or bindings (`whereRaw('x = ?', [$v])`).
- Eager-load relationships you loop over (`with()`), to avoid N+1 queries.
- No `dd()`, `dump()`, `ray()` or `var_dump()` left in code.

---
paths:
  - "resources/views/**"
---

# Blade views

- Output with `{{ }}` (escaped). `{!! !!}` only for HTML you sanitised yourself, with a comment saying where it was sanitised.
- Every form that posts has `@csrf`; PUT/PATCH/DELETE forms add `@method(...)`.
- Show validation errors with `@error`. Keep logic out of views: compute in the controller, view model or component.

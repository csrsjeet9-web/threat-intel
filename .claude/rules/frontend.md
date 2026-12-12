---
paths:
  - "resources/views/**"
  - "resources/js/**"
  - "resources/css/**"
  - "app/Livewire/**"
  - "app/View/**"
---

# Front end: Livewire 4 + Blade + Alpine + Flux, Tailwind 4, Motion (vanilla)

Design source of truth: `docs/ui/DESIGN-SYSTEM.md`; tokens live in `resources/css/app.css` (`@theme`).

- **Tokens only.** Colours, radius, spacing, fonts come from the CSS variables / Tailwind theme in
  `resources/css/app.css`. Never hard-code hex/rgb/oklch values in components or views.
- **Components first.** Reuse Flux (free) components (`<flux:button>`, `<flux:input>` ...) and existing
  Blade components in `resources/views/components` before writing new markup. Flux Pro components are
  paid: do not use them unless the user says the project has a licence.
- **Livewire security.** Every public property can be changed by the browser: mark IDs and anything the
  user must not change with `#[Locked]`; authorize inside every action (`$this->authorize(...)` /
  `Gate::authorize`), not only in `mount()`; validate with `$this->validate()` or Form objects before
  saving; never bind a whole Eloquent model's attributes to inputs without an allowlist.
- **Escaping.** `{{ }}` only; `{!! !!}` only for HTML sanitised on the server, with a comment saying where.
  In Alpine, use `x-text`, not `x-html`, for user data.
- **Motion** (`motion` npm package, vanilla API): `import { animate, inView } from "motion"` in
  `resources/js/`, called from Alpine (`x-init`, `x-intersect`) or Livewire hooks. Animate only
  `transform` and `opacity`. Durations 150-250 ms for feedback, at most 400 ms for an entrance, one
  entrance per page. No gsap or second animation library.
- **Reduced motion, twice.** CSS: a `@media (prefers-reduced-motion: reduce)` block that turns off
  transitions/animations. JS: check `window.matchMedia('(prefers-reduced-motion: reduce)').matches`
  before calling `animate()` (the kit's `resources/js/motion.js` helper does this). Nothing loops for more
  than 5 s without a pause control.
- **Accessibility.** Real `<button>`/`<a>`, visible focus ring, an accessible name on every control,
  targets at least 24x24 CSS px, labels tied to inputs, errors announced (`aria-live` or Flux error slots).
  WCAG 2.2 AA is the target; browser tests check it (`tests/Browser`).
- **Third-party UI.** 21st.dev and shadcn components are React: use them only as *design references* and
  port them to Blade/Livewire/Alpine yourself. Record the source and licence in
  `docs/ui/THIRD-PARTY-COMPONENTS.md` before committing. Never run `shadcn add` in this app.
- `wire:navigate` pages: re-run Motion setup on `livewire:navigated`, not only `DOMContentLoaded`.

# UI NNN: <Page or feature>

Spec: ./SPEC.md   Status: Draft   Design system: docs/ui/DESIGN-SYSTEM.md   Prompt: UI-P3

## Purpose
<What the user comes here to do.>

## Layout
| Width | Layout |
|---|---|
| 375 px | |
| 768 px | |
| 1280 px | |

## States
Empty, loading, error, success, no permission (403), not found. Copy for each:

## Components (from docs/ui/COMPONENTS.md)
<Blade / flux: components and the Livewire component that owns the page (app/Livewire/...).>

## Livewire behaviour
<Public properties (which are `#[Locked]`), actions and the policy each one checks, `wire:loading` targets, `wire:navigate` links.>

## Motion
<Which elements (`data-motion="enter"` / `$motion`), which motion tokens, behaviour with prefers-reduced-motion and after `wire:navigate`.>

## Acceptance criteria (EARS, each proved by a Pest browser test or the Playwright a11y spec)
- **UI-1** WHEN a keyboard-only user <does the main task> THE SYSTEM SHALL allow completing it with visible focus at every step.
- **UI-2** THE SYSTEM SHALL keep focused elements visible, never hidden behind sticky headers (WCAG 2.4.11).
- **UI-3** THE SYSTEM SHALL give every pointer target at least 24x24 CSS px (WCAG 2.5.8).
- **UI-4** WHEN the viewport is 375 px wide THE SYSTEM SHALL show no horizontal scroll.
- **UI-5** THE SYSTEM SHALL load the page with no console errors and no axe violations at level 2 in light, dark and mobile.
- **UI-6** WHILE the OS requests reduced motion THE SYSTEM SHALL not animate position or scale.

# Design system (stage U1)

Status: Draft   Source of truth for tokens: `resources/css/app.css` (Tailwind 4 `@theme` block, plus
the dark variant the starter kit uses). This file explains the choices; components use the tokens
(Tailwind utilities generated from them), never raw colours. Flux reads `--color-accent`,
`--color-accent-content` and `--color-accent-foreground`, and its zinc scale for neutrals.
Prompt: UI-P1. Skills: ui-ux-pro-max (data, `--stack laravel`), frontend-design (direction).

## Direction
<One paragraph: the chosen aesthetic and what was rejected.>

## Colour tokens (`@theme` in resources/css/app.css)
| Token | Light (OKLCH) | Dark (OKLCH) | Use |
|---|---|---|---|
| --color-accent | | | Flux primary actions, links |
| --color-accent-content | | | accent text on neutral backgrounds |
| --color-accent-foreground | | | text on accent backgrounds |
| --color-zinc-50 .. 950 (or chosen neutral) | | | backgrounds, borders, body text |
| --color-red-500 (danger) | | | destructive actions, errors |

## Contrast (must pass before approval)
| Pair | Light ratio | Dark ratio | Needed |
|---|---|---|---|
| body text on page background | | | 4.5:1 |
| accent-foreground on accent | | | 4.5:1 |
| muted text on page background | | | 4.5:1 |
| border / input vs background (UI components) | | | 3:1 |

## Typography
Families (max 2, self-hosted or Bunny Fonts): <...>. Set `--font-sans` in `@theme`.
Scale: <xs .. 4xl with rem values>. Line heights: <...>.

## Spacing, radius, elevation
Spacing: Tailwind default scale. Radius: `--radius-*` <values>. Shadows: <levels>.

## Focus and interaction
Visible focus ring on every interactive element (2px, offset 2px, accent colour). Targets at least
24x24 CSS px (WCAG 2.5.8). Loading states with `wire:loading` / `data-loading`, never layout jumps.

## Motion tokens (vanilla Motion, `resources/js/motion.js`)
| Token | Value | Use |
|---|---|---|
| duration.fast | 0.15 s | hover/press feedback (CSS transitions are fine here) |
| duration.base | 0.25 s | menus, dialogs |
| duration.entrance | 0.4 s max | one page entrance (`data-motion="enter"` or `x-init="$motion.enter($el)"`) |
| ease.standard | [0.2, 0, 0, 1] | default |

Rules: animate only `transform` and `opacity`; reduced motion is honoured twice: the CSS block below
and `prefersReducedMotion()` in motion.js (which skips the animation and leaves the end state).
Re-run setup after `livewire:navigated` (motion.js does). No loops over 5 s without a pause control
(WCAG 2.2.2); no gsap or second animation library.

```css
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: 0.01ms !important; animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important; scroll-behavior: auto !important;
  }
}
```

## Do / don't
- Do: <...>
- Don't: <generic purple gradients, Inter-everywhere, decorative motion, Flux Pro components>

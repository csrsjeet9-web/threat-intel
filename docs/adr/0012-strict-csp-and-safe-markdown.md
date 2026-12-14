# ADR 0012: Strict Content-Security-Policy and Markdown without raw HTML

Date: 2026-12-13   Status: Accepted (owner, 2026-12-13; stage 3 answer Q-S3-6, specs/001-core/TASKS.md)

## Context
R-5 (stored XSS from feed text) lists a strict CSP and "Markdown with HTML disabled" among its
treatments, but neither was in SPEC or DESIGN. Escaped output (TI-23.2) is the first defence; a CSP is
the second, so a missed escape does not run script. Curated summaries (TI-45) are written by analysts
and may be shown as Markdown.

## Decision
1. **CSP.** One middleware on the web and admin panel routes sets a per-request nonce with
   `Vite::useCspNonce()` and sends a `Content-Security-Policy` header. Scripts: `script-src 'self'
   'nonce-…'`, no `'unsafe-inline'` and no `'unsafe-eval'` for scripts. Livewire runs in CSP-safe mode
   (`config/livewire.php` `csp_safe => true`, Livewire 4 docs); Filament and Livewire pick up the
   same nonce through `Vite` (Filament 5 docs); Horizon gets `Horizon::cspNonce()` when installed.
   Also `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`, `form-action 'self'`, and
   `connect-src` that allows the Reverb WSS origin. Styles use the nonce for `<style>` elements;
   whether Flux or Filament need `style-src-attr 'unsafe-inline'` for `style=""` attributes is checked
   in the browser during the task and recorded in DESIGN. No package: a small middleware.
2. **Markdown.** Only where Markdown is rendered (curated summaries), through one helper that calls
   `Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false])` and allows only
   `http`/`https` link targets, with `rel="noopener noreferrer nofollow"`. Feed text is never rendered
   as Markdown: it stays escaped plain text (TI-23.2).

## Consequences
Inline `<script>` and inline event handlers stop working unless they carry the nonce; Alpine
expressions must be CSP-safe (no `eval`). Every page task checks the browser console for CSP
violations. Tests assert the header and its nonce on a Livewire page and a Filament page.

## Alternatives considered
- `spatie/laravel-csp` - a package for a few lines of middleware; not named in MASTER.
- CSP with `'unsafe-inline'` scripts - would not stop injected inline script, the case R-5 is about.
- HTML Purifier after Markdown - not needed when raw HTML is escaped and links are restricted.

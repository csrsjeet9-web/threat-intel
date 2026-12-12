// claude-kit Motion helper for Blade/Livewire/Alpine (vanilla `motion` package, MIT).
// Install first (asks): npm install motion@14.14.0
// Then add one line to resources/js/app.js:   import './motion';
// Use in Blade:   <section data-motion="enter"> ... </section>
//          or:    <div x-data x-init="$motion.enter($el)"> ... </div>
// Rules (docs/ui/DESIGN-SYSTEM.md, .claude/rules/frontend.md): transform + opacity only,
// <= 400 ms, one entrance per page, nothing when the user prefers reduced motion.
import { animate, inView } from 'motion';

const query = window.matchMedia('(prefers-reduced-motion: reduce)');

export const prefersReducedMotion = () => query.matches;

export const tokens = {
    fast: 0.15,
    base: 0.25,
    entrance: 0.4,
    ease: [0.2, 0, 0, 1],
};

export function enter(el, options = {}) {
    if (!el || prefersReducedMotion()) {
        return null;
    }

    return animate(
        el,
        { opacity: [0, 1], transform: ['translateY(8px)', 'translateY(0)'] },
        { duration: tokens.entrance, ease: tokens.ease, ...options },
    );
}

export function setupMotion(root = document) {
    if (prefersReducedMotion()) {
        return;
    }

    root.querySelectorAll('[data-motion="enter"]:not([data-motion-done])').forEach((el) => {
        el.setAttribute('data-motion-done', '');
        inView(el, () => {
            enter(el);
        }, { amount: 0.2 });
    });
}

// Alpine ships with Livewire 4: expose $motion.enter($el) and $motion.reduced.
document.addEventListener('alpine:init', () => {
    window.Alpine.magic('motion', () => ({ enter, reduced: prefersReducedMotion(), tokens }));
});

// First load and every wire:navigate page change.
document.addEventListener('DOMContentLoaded', () => setupMotion());
document.addEventListener('livewire:navigated', () => setupMotion());

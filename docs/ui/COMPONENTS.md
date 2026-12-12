# Component inventory (stage U2)

Prompt: UI-P2. Default stack: Blade + Livewire + Alpine + **Flux free components**.
Preference order:
1. existing Blade components in `resources/views/components` (and the starter kit's `flux:` usage);
2. Flux free components (`<flux:button>`, `<flux:input>`, `<flux:modal>` ...). Flux Pro is paid: not used;
3. a custom Blade component (anonymous component + Alpine for behaviour);
4. a design **ported** from 21st.dev or a shadcn registry. These are React/JSX: they are never installed
   (`npx shadcn add` / `npx @21st-dev/cli` do not apply to Blade). Read the reference, then rewrite it as
   a Blade component with Tailwind classes and Alpine, using our tokens. 21st.dev retrievals are metered
   (2 free per day). Log the source in docs/ui/THIRD-PARTY-COMPONENTS.md.

Admin screens: Filament (separate module), not this inventory.

| Component | Source (Blade / flux / custom / ported) | States (default/hover/focus/disabled/loading/error/empty) | Keyboard | ARIA notes | Motion |
|---|---|---|---|---|---|
| Button | `flux:button` | all (`wire:loading` for loading) | Enter/Space | native button | none |
| | | | | | |

Third-party designs must be logged in docs/ui/THIRD-PARTY-COMPONENTS.md before the ported code is committed.

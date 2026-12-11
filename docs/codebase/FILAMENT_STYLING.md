# Filament styling

Filament panel pages load only Filament's compiled stylesheet. They do not load the app's Vite CSS (`resources/css/app.css`), even though the frontend pages do. A utility class that exists in the Tailwind source therefore has no effect on a Filament page unless Filament's compiled CSS also contains it.

## Rules

- Use utilities present in `public/css/filament/filament/app.css`, such as `flex`, `gap-2`, `gap-4`, `px-6`, `py-8`, `mt-2`, `h-full` and `max-w-sm`.
- Avoid `space-y-*`, `p-8`, `min-h-96`, `backdrop-blur-xs`, `sm:p-4.5` and arbitrary color utilities such as `bg-[#0b141a]` or `dark:text-[#e9edef]`. They are absent from the panel stylesheet and silently produce no spacing or color.
- `bg-gray-50` is declared with `!important` in the compiled CSS and overrides a `dark:bg-*` variant. Use `bg-white dark:bg-gray-900` for cards that need both themes.
- For a component palette that Filament does not provide, declare a scoped `<style>` block inside that component's Blade partial and write plain CSS with `.dark` rules. Keep the selectors prefixed for that component, for example `.wa-preview-*` or `.tpl-*`. The Broadcast preview and template picker use this pattern.
- Do not enable `viteTheme('resources/css/app.css')` on a Filament panel to work around a missing utility. It changes the base styling of every page in that panel. A scoped style fixes the one component that needs it.
- For a control that must match a neighbouring card's height, add a page-scoped rule under the relevant breakpoint. Avoid global height rules.

## Verification

`tests/Unit/FilamentScopedStyleTest.php` checks that the Broadcast preview and picker keep their scoped dark rules, do not reintroduce the absent utilities, and that the admin panel does not enable a global Vite theme. `playwright-tests/broadcast-dark-mode.spec.ts` renders the Broadcast page in dark mode and asserts the preview text meets WCAG AA contrast. The Playwright workflow supplies `PW_BASE_URL`, `PW_ADMIN_EMAIL`, `PW_ADMIN_PASSWORD` and `PW_TENANT_SLUG` from secrets; the test skips when they are absent.

See [ADR-0023](../../adr/adr-0023-broadcast-composer-and-send-flow.md) for the decision that introduced the scoped pattern.

# Filament styling

Filament panel pages load only Filament's compiled stylesheet. They do not load the app's Vite CSS (`resources/css/app.css`), even though the frontend pages do. A utility class that exists in the Tailwind source therefore has no effect on a Filament page unless Filament's compiled CSS also contains it.

## Rules

- Use utilities present in `public/css/filament/filament/app.css`, such as `flex`, `gap-2`, `gap-4`, `px-6`, `py-8`, `mt-2`, `h-full` and `max-w-sm`.
- Avoid `space-y-*`, `p-8`, `min-h-96`, `backdrop-blur-xs`, `sm:p-4.5` and arbitrary color utilities such as `bg-[#0b141a]` or `dark:text-[#e9edef]`. They are absent from the panel stylesheet and silently produce no spacing or color.
- `bg-gray-50` is declared with `!important` in the compiled CSS and overrides a `dark:bg-*` variant. Use `bg-white dark:bg-gray-900` for cards that need both themes.
- For a component palette that Filament does not provide, declare a scoped `<style>` block inside that component's Blade partial and write plain CSS with `.dark` rules. Keep the selectors prefixed for that component, for example `.wa-preview-*` (WhatsApp preview) or `.tpl-*` (template picker). The Broadcast preview and template picker use this pattern.
- For a Filament page view, keep `<x-filament-panels::page>` (or `page.simple`) as the single root element and place scoped `<style>` blocks inside it. A top-level `<style>` before the page component becomes the Livewire root, so header actions and the page render outside the Livewire component even though the page still returns HTTP 200. `whatsapp-dashboard.blade.php` follows this placement; `tests/Unit/FilamentScopedStyleTest.php` guards every Filament page view.
- Do not enable `viteTheme('resources/css/app.css')` on a Filament panel to work around a missing utility. It changes the base styling of every page in that panel. A scoped style fixes the one component that needs it.
- For a control that must match a neighbouring card's height, add a page-scoped rule under the relevant breakpoint. Avoid global height rules.
- Colour accents and semantic tones come from the panel palette. Reference Filament's runtime tokens — `rgba(var(--primary-600), 1)`, `--success-*`, `--danger-*` — so each panel's chosen colours apply; neutral surfaces and text may stay literal (`#f8fafc`, `#111827`). Do not hardcode a brand accent such as `#0f766e`. `filament/tenant/pages/whatsapp-dashboard.blade.php` is the reference implementation. `tests/Unit/FilamentScopedStyleTest.php` guards the Broadcast series partials against a hardcoded teal accent.

## Form partials and layout

Resource create/edit forms can render bespoke partials with `Filament\Forms\Components\View::make('filament.admin.resources.<resource>.<partial>')`. `View` renders the view directly; `Placeholder` wraps the output in a field wrapper with a label row. Pass dynamic data through `->viewData(...)`; closures receive Filament form dependencies such as `Get` and the current `$record`.

Admin resource partials use the scoped palette pattern. The WhatsApp template form partials live in `resources/views/filament/admin/resources/whatsapp-template-resource/` and use the `.wa-tpl-*` (WhatsApp template) palette.

- **Responsive spans:** give `columnSpan()` a breakpoint map; per-breakpoint closures must return a scalar. A closure passed directly to `columnSpan()` is evaluated as the `default` value, so returning an array from it throws `Array to string conversion` in `grid/column.blade.php`.

  ```php
  Grid::make(['default' => 1, 'xl' => 12])->schema([
      Textarea::make('body')->columnSpan([
          'default' => 1,
          'xl' => fn (Get $get): int => filled($get('body')) ? 7 : 12,
      ]),
  ]);
  ```

- **Row styling:** `Grid::extraAttributes()` applies to the `<div>` that `grid.blade.php` renders inside the column wrapper Filament adds around each grid item. Adjacent-sibling selectors between rows do not match; style each row's `.wa-tpl-var-row` wrapper directly.
- **Shared stylesheet partials:** do not add a stylesheet-only `View` as its own schema component; it consumes a grid row and leaves an extra gap. `@include` the style partial from an always-rendered content partial instead (the reference implementation includes `form-styles.blade.php` from `variable-guide.blade.php`).

## Verification

After editing any Filament packaging or page Blade file in the dev container, run the OPcache reset described in `docs/codebase/TESTING.md`; changes stay invisible until it runs.

`tests/Unit/FilamentScopedStyleTest.php` checks that the Broadcast preview and picker keep their scoped dark rules, that every `broadcast-*.blade.php` partial avoids the absent utilities, that the Broadcast series partials draw their accent from the panel primary palette rather than a hardcoded teal, that the admin panel does not enable a global Vite theme, and that every Filament page view starts with its single `<x-filament-panels::page>` Livewire root. `scripts/check-filament-styling.php` enforces the banned-utility rule on added lines under `app/Filament` and `resources/views/filament` (and on explicit paths); it runs in `composer check` and CI, and `tests/Feature/Guardrails/FilamentStylingCheckTest.php` covers its CLI contract. `playwright-tests/broadcast-dark-mode.spec.ts` renders the Broadcast page in dark mode and asserts the preview text meets WCAG AA contrast. The Playwright workflow supplies `PW_BASE_URL`, `PW_ADMIN_EMAIL`, `PW_ADMIN_PASSWORD` and `PW_TENANT_SLUG` from secrets; the test skips when they are absent.

See [ADR-0023](../../adr/adr-0023-broadcast-composer-and-send-flow.md) for the decision that introduced the scoped pattern.

# Homepage Light Redesign Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the dark marketing homepage with a lime-on-ivory landing page: Image-1-style auto-sliding arced hero, a second "Live Ops Command" hero, an auto-cycling feature showcase, a parallax proof band, and an Image-2-style draggable before/after comparison — without changing Livewire behaviour.

**Architecture:** Tokens and motion primitives live in `resources/css/app.css` (`@theme` + custom classes). The layout shell supplies the light ground and a script stack; the Livewire blade owns all sections and Alpine-driven interaction. No PHP behaviour changes.

**Tech Stack:** Laravel 12, Livewire, Blade, Tailwind v4, Alpine (via Flux), Material Symbols Outlined.

**Spec:** `docs/superpowers/specs/2026-12-21-homepage-light-redesign-design.md` and `.impeccable/surfaces/vewire-frontend-home-controller-blade-php-0b610df5.md`

## Global Constraints
- No invented metrics/testimonials; reuse existing copy verbatim (`PRODUCT.md` flags current numbers as unverified).
- Preserve anchor ids `#home`, `#features`, `#solutions`, `#pricing`, `#faq`, `#contact`, `#crm-integration`, `#user-management`, `#attendance-tracking`, `#multi-location`.
- Preserve all Livewire wires: `startFreeTrial`, `selectPlan()`, `requestDemo`, `requestCallback`, `resetCallback`, `$this->plans`, `$this->enterprisePlans`, toast, FAQ JSON-LD, SEO meta.
- Reduced-motion must disable continuous animation and leave content visible.
- No commit / merge / push. Last verification step = PageScanSmokeTest in the app container.

## Review Focus
- Callback form: validation errors, rate-limit message, success state, loading state still render on light ground — verify by reading the blade markup after rewrite.
- Pricing: featured plan vs free vs enterprise CTA labels and `wire:target` loading states unchanged — grep the rewritten blade.
- Anchors/SEO: every nav/footer hash target still exists; JSON-LD and `@push('meta')` intact — grep after rewrite.
- Compare slider: keyboard-draggable and auto-scrub pauses on interaction; reduced motion holds a static split — inspect markup/CSS.
- Mobile: arced hero rail, dashboard plate, and pricing featured card do not overflow at 390px — rendered screenshot check.

---

### Task 1: Light token system and motion primitives

**Files:** Modify `resources/css/app.css`

**Interfaces:**
- Produces: light semantic tokens (`--color-surface*`, `--color-on-surface*`, `--color-primary*`, `--color-outline*`, `--font-headline`, `--font-body`) consumed by every frontend Blade; primitives `.paper-card`, `.reveal`, `.parallax-layer`, `.feature-rail`, `.compare-slider`, `.live-dot`, `.ink-selection`.
- Consumes: nothing.

- [ ] **Step 1: Replace the active `@theme` block (lines 439–529)**
  Set ivory/paper/ink/lime/forest/coral palette from the spec, hairline outline, Bricolage Grotesque display + Figtree body (per the approved spec, which wins over earlier draft font names), keep existing animation tokens. Do not touch the earlier amber/success/danger Filament palette block.

- [ ] **Step 2: Replace dark custom classes**
  `.glass-card` → paper surface with hairline border and offset soft shadow; `.feature-card` → paper; `.noise-overlay` → low-opacity ink grain; `.kinetic-gradient` → lime/forest wash; `.kinetic-pulse-hover` → forest-tinted ring. No blur used as decoration.

- [ ] **Step 3: Add motion primitives**
  `@keyframes rail-slide`, `marquee`, `sheen`, `live-pulse`; `.reveal` + `--reveal-delay` (opacity/translate, `prefers-reduced-motion` override already present at lines 426–437 — extend the selector list); `.parallax-layer` transform-ready; `.compare-slider` handle/input styling; focus-visible ring, `::selection`, caret-color, scrollbar, and `font-variant-numeric: tabular-nums` for data.

- [ ] **Step 4: Verify CSS**
  Run: `npm run build`
  Expected: build succeeds with no Tailwind warnings about unknown utilities.

### Task 2: Layout shell adaptation

**Files:** Modify `resources/views/frontend/layouts/app_new.blade.php`, `navbar.blade.php`, `footer.blade.php`

**Interfaces:**
- Consumes: tokens from Task 1.
- Produces: `@stack('scripts')` mount point before `@fluxScripts`; light nav/footer; no hardcoded `border-white/*` or dark glow.

- [ ] **Step 1: app_new.blade.php**
  Replace dark ambient orbs with lime/forest wash at low opacity; remove `noise-overlay` full-page darkness (keep faint grain); add `@stack('scripts')` before `@fluxScripts`; keep fonts link (add Space Grotesk if absent) and all SEO/JSON-LD blocks verbatim.

- [ ] **Step 2: navbar/footer**
  Keep semantic tokens; replace hardcoded `border-white/5` and any `text-white` with `text-on-surface`; nav stays sticky with ivory paper background and hairline shadow on scroll. Preserve every route and hash href.

- [ ] **Step 3: Verify**
  Run: `npm run build`
  Expected: success.

### Task 3: Rewrite home-controller.blade.php sections 1–6

**Files:** Modify `resources/views/livewire/frontend/home-controller.blade.php`

**Interfaces:**
- Consumes: tokens/primitives from Task 1, script stack from Task 2, `$this->plans`, `$this->enterprisePlans`, `callback*` properties and methods from `HomeController.php`.
- Produces: sections with ids `home`, `features`, `solutions` and the live wiring.

- [ ] **Step 1: Hero 1 — arced feature rail**
  Centred Space Grotesk headline + subline + two CTAs (`startFreeTrial`, `requestDemo`/tour modal); below, a continuous arced rail of paper tickets with feature names/icons, auto-sliding via `.feature-rail`, paused on hover, reduced-motion static. No eyebrow pill, no gradient text, no stat row.

- [ ] **Step 2: Capability marquee + "Live Ops Command" hero**
  Thin marquee strip; second hero with live dashboard plate (live counter, capacity, check-in/WhatsApp activity rows) and an auto-rotating "Live suggestions / next best action" panel. Use Material Symbols, not emoji.

- [ ] **Step 3: Auto-cycling feature showcase + parallax proof band**
  Feature tabs advance every 4.5s without clicks (pause on hover/focus, dots optional); wide proof band uses `.parallax-layer` with rAF-throttled scroll in a pushed script; copy reuses existing text.

- [ ] **Step 4: Before/after comparison + member journey + calculator**
  Replace the old-way/flux toggle with a draggable Image-2-style comparison (range input, keyboard accessible, slow auto-scrub that pauses on interaction); keep the 4-step autoplay pipeline and revenue calculator values/logic intact.

- [ ] **Step 5: Verify markup**
  Run: `grep` for all Livewire wires and anchor ids from Global Constraints.
  Expected: all present.

### Task 4: Rewrite remaining sections and finish

**Files:** Modify `home-controller.blade.php` (core features, pricing, FAQ, contact, final CTA), then `resources/css/app.css` if render fixes needed.

- [ ] **Step 1: Core features**
  Replace the six equal icon cards with an asymmetric bento: one wide primary panel plus smaller utility panels; same feature copy, Material Symbols only, paper surfaces.

- [ ] **Step 2: Pricing / FAQ / contact / CTA**
  Light paper plan cards; featured plan uses forest plate with lime text; FAQ search/filter/accordion and callback form unchanged in behaviour, light states for error/loading/success; final CTA forest band. Preserve `@push('meta')` FAQ JSON-LD exactly.

- [ ] **Step 3: Build + lint**
  Run: `npm run build` then `vendor/bin/pint --dirty --format agent` (no PHP expected).
  Expected: both clean.

- [ ] **Step 4: Refresh dev + page scan (last verification)**
  Run: `bash scripts/opcache-reset.sh` then `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php`
  Expected: green; no page returns 500.

- [ ] **Step 5: Render review**
  Capture desktop (1440) and mobile (390) screenshots, check contrast/overflow/animation states, run `impeccable detect --json` once on changed targets, fix mechanical findings, then run the impeccable finish review and documenter (DESIGN.md + `.impeccable/design.json`).

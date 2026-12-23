# Landing Sections Refresh Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Upgrade the homepage hero to an Image-1-style hanging garland slider, remove the Image-2 dashboard hero, keep the Image-3 bento verbatim, and add the 8-feature grid, Why choose us, and Boost revenue & efficiency sections.

**Architecture:** All visual primitives (dot grid, garland string/clip, arc transform variables) live in `resources/css/app.css`; section markup and the rAF arc-layout script live in `resources/views/livewire/frontend/home-controller.blade.php`. `DESIGN.md` records the updated section inventory. No PHP behaviour changes.

**Tech Stack:** Laravel 12, Livewire, Blade, Tailwind v4 `@theme`, Alpine (via Flux), Material Symbols Outlined.

**Spec:** `docs/superpowers/specs/2026-12-23-landing-sections-refresh-design.md` (and the approved `2026-12-21-homepage-light-redesign-design.md` / `DESIGN.md` that remain binding).

## Global Constraints
- Keep `DESIGN.md` tokens and named rules: lime on ivory, flat tints, **no gradients**, no dark sections, 22–28px radii, Material Symbols only, tabular numerals.
- Preserve anchor ids `#home`, `#features`, `#solutions`, `#pricing`, `#faq`, `#contact`, `#crm-integration`, `#user-management`, `#attendance-tracking`, `#multi-location`, `#analytics`.
- Preserve all Livewire wires (`startFreeTrial`, `selectPlan`, `requestCallback`, `resetCallback`), `@push('meta')` FAQ JSON-LD, and the Image-3 bento markup verbatim.
- No invented metrics, testimonials, star ratings or support-time guarantees; churn copy framed as AI-assisted churn-risk signals per `PRODUCT.md`.
- Reduced motion disables continuous slider motion and keeps all content visible.
- No commit / merge / push. Last verification step = `PageScanSmokeTest.php` in the app container.

## Review Focus
- **Garland string alignment:** at 1440px and 390px, card clips sit on the sagging SVG string rather than floating above/below it; `--arc-y` and `--arc-rot` are written from the same parabola as the SVG path. Test: rendered desktop + mobile screenshot review.
- **Slider continuity and gaps:** the duplicated track covers the full viewport width at 1920px; no blank gap appears during the `-50%` loop. Test: desktop screenshot + CSS width check.
- **Motion accessibility:** pause-on-hover/focus, visible pause button, and `prefers-reduced-motion: reduce` stops translation and arc motion while leaving every card visible. Test: markup/CSS inspection + reduced-motion emulated screenshot.
- **Removal completeness:** no leftover dashboard hero DOM, "Next best action" autoplay interval, or marquee orphaning. Test: `assertDontSee` in the focused feature test.
- **No invented claims:** feature cards carry no ratings, percentages or fake performance deltas. Test: copy grep for `%`, `/5`, `Reviews`, `K` in the new sections.

---

### Task 1: Garland CSS primitives and dot-grid ground

**Files:**
- Modify: `resources/css/app.css` (near the motion grammar, lines 612–730)

**Interfaces:**
- Consumes: `@theme` tokens (`--color-primary`, `--color-primary-container`, `--color-outline`, `--color-on-surface`).
- Produces: `.dot-grid`, `.garland`, `.garland__string`, `.garland__track`, `.garland-card`, `.garland-card__clip`, `.garland-card__arc`, `.garland-pause`; extends the existing `@media (prefers-reduced-motion: reduce)` selector list at lines 419–437.

- [ ] **Step 1: Add dot-grid background** using an inline SVG data-URI circle pattern (8% ink opacity on a 20×20 tile) on `.dot-grid`. Do not use `radial-gradient` (no-gradient rule). Apply `.dot-grid` alongside `.lime-wash` on the hero.
- [ ] **Step 2: Add garland primitives** — `.garland` (relative, overflow visible, height ~330px desktop / ~270px mobile), `.garland__string` (absolute full-width SVG path, pointer-events none, stroke `--color-primary` at 2px), `.garland__track` (flex, `w-max`, `animation: rail-slide 46s linear infinite`, paused on `.garland:hover`, `.garland:focus-within`, and `[data-paused="true"]`), `.garland-card` (230px mobile / 264px desktop, white, 22px radius, hairline, soft forest shadow, uses `transform: translate3d(0, var(--arc-y, 0px), 0) rotate(var(--arc-rot, 0deg))`), `.garland-card__clip` (lime 14×18px rounded clip at top centre with a small ink hole), and `.garland-card__arc` (the moving inner wrapper carrying the card transform; keep the clip positioned relative to the card top so it tracks the curve).
- [ ] **Step 3: Extend the reduced-motion override** to include `.garland__track` and `.garland-card__arc`, so continuous motion stops and `transform: none` keeps cards visible.
- [ ] **Step 4: Verify CSS** — `npm run build`, expected: succeeds with no unknown-utility warnings.

### Task 2: Garland hero markup + arc positioning + remove dashboard hero

**Files:**
- Modify: `resources/views/livewire/frontend/home-controller.blade.php` (hero lines 38–83; delete dashboard hero lines 98–294; `@push('scripts')` lines 999–1037)
- Test: `tests/Feature/Frontend/HomeControllerTest.php` (add one focused test to `home_page_renders_successfully` or a new `home_page_refresh_sections_render` test)

**Interfaces:**
- Consumes: CSS primitives from Task 1; existing `$railFeatures` extended to 8 entries (add `Expense & Budget` and `AI Churn Signals`) with icon, title, sub and a short capability tag (no ratings).
- Produces: hero `#home` with `.garland` slider, capability marquee directly followed by `#features`.

- [ ] **Step 1: Write the failing test** in `tests/Feature/Frontend/HomeControllerTest.php`: assert `route('home')` sees `class="garland"`, `garland__string`, `Why choose FluxFitness`, `Boost revenue & efficiency`, `Expense & budget management`, `AI churn prediction & reporting`, and all six boost bullets; and does **not** see `See the whole gym.` or `app.fluxfitness.in/owner/dashboard`.
- [ ] **Step 2: Run it to verify it fails** — `docker-compose exec -T app composer test:focus -- tests/Feature/Frontend/HomeControllerTest.php --filter=home_page_refresh_sections_render`. Expected: FAIL on missing garland/new sections and unexpected dashboard hero.
- [ ] **Step 3: Replace hero rail with garland** — keep h1, subcopy and both CTAs verbatim; render a static SVG quadratic string (`viewBox="0 0 1440 120" preserveAspectRatio="none"`, `M 0 8 Q 720 208 1440 8` so the curve's sag `A ≈ 100px` matches the JS parabola), a `.garland__track` with two identical runs of two cycles of the 8 `$railFeatures` (32 cards, no viewport gap), each `.garland-card` with a top-centre lime clip, large icon tile, title, subtitle and lime capability tag; add a visible `Pause slider` / `Resume slider` button toggling `data-paused` on `.garland`.
- [ ] **Step 4: Delete the second hero** (lines 98–294) completely, including its `.paper-card` "Next best action" `setInterval` and dashboard plate.
- [ ] **Step 5: Add the rAF arc script** in `@push('scripts')`: when `reduce` is false, batch-read each `.garland-card` centre x relative to viewport centre, compute `u = clamp((x - cx) / (width / 2), -1.15, 1.15)`, write `--arc-y = (1 - u*u) * A` (A = 96 desktop, 64 below 640px) and `--arc-rot = u * 11deg` in one rAF loop gated by an IntersectionObserver on `.garland`. On reduced motion, skip the loop and let CSS static styles apply.
- [ ] **Step 6: Run the focused test** — same command as Step 2. Expected: PASS.

### Task 3: Add the three new sections after the Image-3 bento

**Files:**
- Modify: `resources/views/livewire/frontend/home-controller.blade.php` (insert between lines 389 and 391; extend `@php` data array at lines 4–36)

**Interfaces:**
- Consumes: `@theme` tokens, `.paper-card`, `.reveal`, Material Symbols.
- Produces: `#extra-features` (8 cards), `#why-choose-us`, `#boost-revenue` sections placed in that order immediately before `#solutions`; Image-3 bento untouched.

- [ ] **Step 1: Add `$extraFeatures` array** with exactly eight entries in the user's order: role-based access control, expense & budget management, membership plans, invoicing & payments, multi-branch, member management & health tracking, analytics, AI churn prediction & reporting. Copy is short, outcome-led and free of invented numbers; churn entry says "AI-assisted churn-risk signals" to match `PRODUCT.md`.
- [ ] **Step 2: Add `#extra-features`** — headline "Everything your gym runs on." + 8 `.paper-card` cards in `grid sm:grid-cols-2 lg:grid-cols-4 gap-4`, each with a lime-wash icon chip, title, one-line body. Use `reveal` with staggered `--reveal-delay`.
- [ ] **Step 3: Add `#why-choose-us`** — headline "Why gym owners choose FluxFitness." + four reason blocks grounded in existing verified copy (one shared member record; renewals handled on WhatsApp instead of phone chasing; built for Indian gyms with UPI, GST and biometric gates; owner-level branch and staff control), in a 12-column split with a simple ruled list or cards.
- [ ] **Step 4: Add `#boost-revenue`** — headline verbatim "Boost revenue & efficiency with smart gym management system" (typo-corrected from the request), subtitle, and a `grid sm:grid-cols-2 lg:grid-cols-3` of six paper cards with the exact six requested benefits: Everything in one place; Better control over staff & trainers; Happier, more engaged members; Ready to grow when you are; Support that actually helps; Clear view of your revenue. Keep support wording honest (no guaranteed response times).
- [ ] **Step 5: Verify anchors and wires** — grep the blade for all anchor ids and Livewire wires from Global Constraints; expected: all present; grep new sections for `/5`, `Reviews`, `%` (excluding legitimate CSS width percentages); expected: none in copy.

### Task 4: Design docs and full verification

**Files:**
- Modify: `DESIGN.md` (hero signature, section inventory, motion grammar)
- Modify: `tests/Feature/Frontend/HomeControllerTest.php` (if the focused test needs extra assertions)

**Interfaces:**
- Consumes: final markup from Tasks 2–3.
- Produces: updated `DESIGN.md` consistent with the shipped page.

- [ ] **Step 1: Update `DESIGN.md`** — replace the "Arced Feature Rail" signature with "Hanging Garland Hero Slider" (dotted ground, sagging string, lime clips, U-arc parabola, pause control, reduced-motion static), remove "Live Ops Command" and the rotating-tip autoplay mention, add the new section inventory and the 8-feature / Why choose us / Boost revenue sections.
- [ ] **Step 2: Build + lint** — `npm run build` and `vendor/bin/pint --dirty --format agent`; expected: both clean.
- [ ] **Step 3: Focused tests** — `docker-compose exec -T app composer test:focus -- tests/Feature/Frontend/HomeControllerTest.php`; expected: green.
- [ ] **Step 4: Refresh dev** — `bash scripts/opcache-reset.sh`; expected: container ready.
- [ ] **Step 5: Visual check** — render desktop (1440) and mobile (390) screenshots and verify garland string/clip alignment, no overflow, reduced-motion static state.
- [ ] **Step 6: Last verification step** — `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php`; expected: green, no page returns HTTP 500.

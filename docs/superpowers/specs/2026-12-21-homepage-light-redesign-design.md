# Homepage light-theme redesign — design (approved 2026-12-21)

## Intent
Replace the dark "kinetic electric lime" marketing homepage with a light, brand-preserving
landing page for FluxFitness. The visitor is an Indian gym owner who wants to see, without
clicking, how the product stops membership-revenue leakage and runs daily operations.

## Goals
- Light theme across the whole page, keeping the electric-lime brand accent.
- Hero 1: an arced, continuously auto-sliding rail of feature/solution cards (image 1 reference).
- Hero 2 (suggested and approved): "Live Ops Command" — dashboard at work with an
  auto-rotating *live suggestions / next best action* panel.
- Image 2 reference: a draggable before/after comparison for "Manual register vs FluxFitness".
- Parallax on the section where it suits (the wide proof band).
- One motion grammar: scroll reveals, autoplay carousels/tabs, live counters, reduced-motion safe.
- Full redesign: color system, typography, spacing, components.

## Non-goals / anti-goals
- No invented metrics or testimonials. `PRODUCT.md` flags existing numbers as unverified
  placeholder copy; preserve the existing copy verbatim and flag the risk at handoff.
- No change to Livewire behaviour, routes, plan data, callback validation/rate limiting,
  FAQ JSON-LD, or SEO meta.
- No commit / merge / push (explicit user choice).

## Constraints
- Laravel 12 / Livewire Volt-style component + Blade, Tailwind v4 `@theme`, Alpine via Flux.
- Semantic tokens in `resources/css/app.css` are shared by navbar/footer via the layout.
- Preserve anchor ids used by nav/footer: `#home`, `#features`, `#solutions`, `#pricing`,
  `#faq`, `#contact`, `#crm-integration`, `#user-management`, `#attendance-tracking`,
  `#multi-location`.
- PageScanSmokeTest must pass after the last page-rendering change (AGENTS.md).

## Approaches considered
- **A — Lime on ivory (chosen):** warm ivory ground, dark olive ink, electric-lime accent,
  forest-dark plates for contrast. Keeps brand recognition; lowest risk.
- **B — Teal/emerald:** calmer but drops the established lime identity.
- **C — Indigo/violet:** category-default SaaS look; rejected as forgettable.

## Design (the chosen build)
- **Palette:** ivory `#FBFAF6`, paper `#FFFFFF`, ink `#161A12`, muted ink `#5C6354`,
  lime `#C7F035`, forest `#16351F`, coral `#F26A4B` (old-way only), hairline `#E3E6DA`.
  Committed accent: lime owns CTAs, active states and key rules on a warm neutral field.
- **Type:** Bricolage Grotesque display (headings, numbers), Figtree body/UI,
  Figtree uppercase tracked labels. No serif, no gradient text.
- **Components:** 20–28px radii, 1px hairline borders, soft forest-tinted shadows,
  pill nav, paper cards, forest plates with lime text for the pricing feature and final CTA.
- **Sections:** (1) hero arced auto-sliding feature rail, (2) capability marquee,
  (3) Live Ops Command hero with live-suggestions panel, (4) auto-cycling feature
  showcase (no clicks needed to explore), (5) parallax proof band, (6) draggable
  manual-vs-Flux before/after slider + member-journey pipeline + revenue calculator,
  (7) six feature cards, (8) pricing, (9) FAQ, (10) contact hub, (11) final CTA, footer.
- **Motion:** one rAF-driven IntersectionObserver reveal with staggered `--reveal-delay`;
  continuous rail marquee; 4.5s autoplay for tabs/journey; slowly auto-scrubbing
  comparison slider that pauses on pointer/keyboard interaction; rAF parallax layer.
  `prefers-reduced-motion` disables all continuous motion and leaves content visible.

## Left to the builder
- Exact copy reuse from the current blade; no new factual claims.
- Implement in `app.css`, `home-controller.blade.php`, `app_new.blade.php`, and minimal
  light-theme fixes in `navbar.blade.php` / `footer.blade.php`.

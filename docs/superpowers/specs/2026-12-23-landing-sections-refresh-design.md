# Landing page sections refresh — design (2026-12-23)

## Intent
Refresh the approved lime-on-ivory FluxFitness homepage (`resources/views/livewire/frontend/home-controller.blade.php`)
after visual review against three references: upgrade the hero slider to a hanging curved garland,
remove the second dashboard hero, keep the three-module live bento verbatim, and add four new
sections covering the full feature set, differentiation and outcome benefits.

## Goals
1. **Hero garland slider (Image 1 style):** keep the existing approved headline, subcopy and
   CTAs; replace the flat tilted ticket rail with a curved U-shaped hanging garland: dotted
   paper-grain ground, a thin sagging lime/forest string behind the cards, small lime clips
   pinned to each card's top edge, and feature tickets tilted/offset along the arc. Cards
   carry a brand-style icon chip, module name, short capability line and a small feature tag
   in place of star ratings (no invented reviews or metrics). Continuous auto-slide with a
   seamless duplicated track, pauses on hover/focus, static and complete under reduced motion,
   plus visible previous/next buttons as the keyboard equivalent.
2. **Remove second hero:** delete the entire "See the whole gym. Live." dashboard section
   (app window, sidebar, KPI/chart/check-in mock and rotating "Next best action" panel).
   The capability marquee directly precedes the Image-3 bento.
3. **Keep Image 3 bento as-is:** "Every moving part, handled." with its three simultaneous
   modules (WhatsApp dues, biometric gate, Meta lead CRM) stays untouched in copy, layout
   and widgets.
4. **New dedicated feature grid (8 items):** role-based access control, expense & budget
   management, membership plans, invoicing & payments, multi-branch, member management &
   health tracking, analytics, and AI churn prediction & reporting. Eight paper cards in a
   responsive 4/2/1 grid with Material Symbols icons, concise outcome-led copy, and no fake
   percentages or performance claims. Churn copy is framed honestly as AI-assisted
   churn-risk signals consistent with `PRODUCT.md` ("heuristic churn-risk indicators").
5. **Why choose us:** a distinct section explaining the operational reasons to pick
   FluxFitness (one member record, automation over manual chasing, Indian gym workflows,
   branch-ready permissions and data control), grounded in existing verified copy only.
6. **"Boost revenue & efficiency with smart gym management system" section:** exact six
   visitor-specified benefits in clean English — Everything in one place; Better control
   over staff & trainers; Happier, more engaged members; Ready to grow when you are; Support
   that actually helps; Clear view of your revenue. Six benefits as a clean paper-card
   grid with an outcome headline.

## Section order (final)
1. Hero — garland slider (`#home`)
2. Capability marquee
3. Live module bento (`#features`, Image 3 — unchanged)
4. New 8-feature grid
5. Why choose us
6. Boost revenue & efficiency (6 benefits)
7. Solutions — comparison, member journey, revenue calculator (`#solutions`)
8. Core capability directory (`#core-features`, anchors `#crm-integration`,
   `#attendance-tracking`, `#billing`, `#user-management`, `#multi-location`, `#analytics`)
9. Pricing (`#pricing`)
10. FAQ (`#faq`)
11. Contact (`#contact`)
12. Final CTA + footer

## Constraints
- Keep `DESIGN.md` tokens and named rules: lime on ivory, flat tints, no gradients, no dark
  sections, 22–28px radii, Material Symbols only, tabular numerals.
- Preserve all anchor ids, Livewire wires (`startFreeTrial`, `selectPlan`, `requestCallback`,
  `resetCallback`), FAQ JSON-LD and `@push('meta')`.
- No invented metrics, testimonials, ratings or support-time guarantees; reuse existing
  verified copy and the established sample-cast data discipline.
- Reduced motion disables continuous slider motion and keeps all content visible.
- Verification: `npm run build`, focused page checks, `vendor/bin/pint --dirty --format agent`,
  `bash scripts/opcache-reset.sh`, and `PageScanSmokeTest.php` as the last verification step.

## Approaches considered
- **A — Garland arc with duplicated continuous track + prev/next controls (chosen):** matches
  Image 1's hung-card silhouette while keeping our approved hero copy and accessibility rules.
- **B — Static garland only:** closest to the still image but loses the "slider" the user asked for.
- **C — Copy Image 1 verbatim with star ratings:** rejected; conflicts with the approved spec
  and no-invented-metrics rule (user also chose A).

## Left to the builder
- Exact CSS for the sagging string, clips, dot grid and U-arc offsets in `resources/css/app.css`.
- Copy for the 8 feature cards and why-choose-us points, grounded in `PRODUCT.md`.
- Update `DESIGN.md` hero signature and section inventory to match the final page.
- No commit / merge / push.

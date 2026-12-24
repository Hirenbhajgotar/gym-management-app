---
name: FluxFitness
description: Lime on ivory — a warm, light gym-operations surface with deep forest ink, one electric-lime accent and soft paper cards.
colors:
  ivory: "#fbfaf6"
  paper: "#ffffff"
  lime-wash: "#eef6d2"
  ink: "#161a12"
  muted-ink: "#5c6354"
  lime: "#c7f035"
  lime-dim: "#afd926"
  forest: "#16351f"
  forest-dim: "#2c5233"
  coral-old-way: "#7a3a24"
  hairline: "#e3e6da"
  hairline-soft: "#edf0e6"
  surface-tint: "#f4f6ed"
typography:
  display:
    fontFamily: "Bricolage Grotesque, Arial Black, sans-serif"
    fontSize: "clamp(2.75rem, 6vw, 5.75rem)"
    fontWeight: 800
    lineHeight: 0.95
    letterSpacing: "-0.05em"
  headline:
    fontFamily: "Bricolage Grotesque, Arial Black, sans-serif"
    fontSize: "clamp(1.875rem, 4vw, 3rem)"
    fontWeight: 800
    lineHeight: 1.02
    letterSpacing: "-0.04em"
  subhead:
    fontFamily: "Bricolage Grotesque, Arial Black, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 700
    lineHeight: 1.2
    letterSpacing: "-0.02em"
  body:
    fontFamily: "Figtree, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.6
  label:
    fontFamily: "Figtree, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 700
    letterSpacing: "0.14em"
  icon:
    fontFamily: "Material Symbols Outlined"
rounded:
  ticket: "22px"
  card: "24px"
  plate: "28px"
  pill: "9999px"
spacing:
  xs: "8px"
  sm: "12px"
  md: "16px"
  lg: "24px"
  section: "64px–96px"
components:
  button-primary:
    backgroundColor: "{colors.forest}"
    textColor: "#ffffff"
    typography: "Bricolage Grotesque 700 0.875rem"
    rounded: "{rounded.pill}"
    padding: "14px 24px"
  button-lime:
    backgroundColor: "{colors.lime}"
    textColor: "{colors.ink}"
    typography: "Bricolage Grotesque 700 0.875rem"
    rounded: "{rounded.pill}"
    padding: "16px 32px"
  button-outline:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    border: "1px solid {colors.hairline}"
    rounded: "{rounded.pill}"
    padding: "16px 28px"
  card-paper:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    border: "1px solid {colors.hairline}"
    rounded: "{rounded.card}"
    padding: "24px 32px"
  plate-forest:
    backgroundColor: "{colors.forest}"
    textColor: "{colors.ivory}"
    rounded: "{rounded.plate}"
    padding: "20px 32px"
  ticket-feature:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    border: "1px solid {colors.hairline}"
    rounded: "{rounded.ticket}"
    padding: "20px 24px"
  input:
    backgroundColor: "{colors.paper}"
    textColor: "{colors.ink}"
    border: "1px solid {colors.hairline}"
    rounded: "16px"
    padding: "12px 16px"
---

# Design System: FluxFitness

## Overview

**Creative North Star: "Lime on Ivory"**

A warm, light marketing surface for Indian gym owners: ivory paper ground, forest-green ink,
soft white cards with hairline borders, and a single electric-lime accent that marks CTAs,
active states and live signals. Contrast moments are deep-forest plates with lime text —
never a dark theme. The page demonstrates the product live: a hanging garland hero slider,
one detailed feature section (a sample-day live-module bento followed by an eight-capability
ruled ledger), a why-choose-us and outcome benefits pair, a scroll-driven member journey and
a draggable manual-vs-Flux comparison — nothing is hidden behind a click to discover the
product.

**Key Characteristics:**
- Light ground (`#FBFAF6` ivory / `#FFFFFF` paper) everywhere; no dark theme, no gradients.
- Bricolage Grotesque display headings (tight, heavy), Figtree body and uppercase tracked labels.
- Rounded language: pill buttons and nav, 22–28px cards/plates, 1px hairline borders.
- Soft forest-tinted shadows for lift; forest plates for contrast; manual tints only for the "manual/old way" side and error states.
- One motion grammar: scroll reveals, hanging garland hero slider, capability marquee and per-card journey parallax — all reduced-motion safe.

## Colors

Warm neutrals with a committed lime accent and forest contrast.

### Primary
- **Lime** (`#c7f035`, container token `--color-primary-container`): CTAs on forest/ivory, active markers, progress fills, live dots, icon chips. Hover deepens to **Lime Dim** (`#afd926`).
- **Forest** (`#16351f`, `--color-primary`): primary buttons, active tab fills, active rail items, the "with FluxFitness" side, the comparison handle, the dashboard sidebar and closing CTA.
- **Ink** (`#161a12`): default type on light surfaces; text on lime.

### Neutral
- **Ivory** (`#fbfaf6`): page ground and alternate section bands.
- **Paper** (`#ffffff`): cards, tickets, inputs.
- **Lime Wash** (`#eef6d2`): flat tint behind the hero, the journey scene panels and the gate callout inside the feature section (not a gradient).
- **Muted Ink** (`#5c6354`): secondary copy, placeholders, captions.
- **Hairline** (`#e3e6da`) / **Hairline Soft** (`#edf0e6`): 1px borders, dividers, tracks.
- **Surface Tint** (`#f4f6ed`): inset wells, chips, inactive tabs.
- **Manual / old-way** (`#fcefe7` paper, `#7a3a24` ink, `#ddb6a4` hairline): reserved for the manual-register side of the comparison and error states.

### Named Rules
**The Light Ground Rule.** The page is light from top to bottom. Forest plates are accents inside it; never flip a whole section or the page to dark.

**The No-Gradient Rule.** No gradients anywhere — neither backgrounds nor text. Depth comes from flat tints, forest plates, hairlines and soft shadows.

## Typography

**Display / Headlines:** Bricolage Grotesque (fallback Arial Black, sans-serif)
**Body / Labels:** Figtree (fallback system sans-serif), labels uppercase with 0.14em tracking
**Mono:** system monospace for dashboard telemetry and tab numerals
**Icon:** Material Symbols Outlined at one consistent weight

**Character:** Bricolage Grotesque's slightly condensed, punchy letterforms give the page editorial confidence; Figtree keeps dense operational copy and forms easy to read.

### Hierarchy
- **Display** (800, `clamp(2.75rem, 6vw, 5.75rem)`, 0.95, -0.05em): hero headline only.
- **Headline** (800, `clamp(1.875rem, 4vw, 3rem)`, 1.02, -0.04em): section titles.
- **Subhead** (700, `1.25rem`, 1.2): card and ticket titles.
- **Body** (400, `1rem`, 1.6, 60–75ch): paragraphs and product copy.
- **Label** (700, `0.75rem`, 0.14em, uppercase): metadata, chips, tabs, dashboard labels.
- **Product-mock micro scale** (`9px` / `10px` / `11px` / `13px` / `14px`): only inside the dashboard and chat/UI vignettes, where dense product telemetry needs compact type. Never used for marketing body copy, headings or interactive form fields.

## Layout

Max-width 7xl (`80rem`) container with `px-4 sm:px-6`; fixed pill navbar with `scroll-margin-top: 5.5rem` on anchor sections. The hero is a centred headline over a full-bleed dotted lime-wash ground with a hanging garland slider below it; the feature section is a 12-column sample-day live-module bento on white ground followed by an eight-capability ruled ledger, a why-choose-us plate and a six-card outcome grid; comparison, revenue calculator and pricing use two-column splays; the core capability directory pairs one paper card with a ruled list; everything collapses to one column at 390px with zero horizontal overflow. Sections use `py-16 sm:py-24` alternating ivory and white grounds.

## Elevation & Depth

Soft, layered and forest-tinted. Paper cards and feature tickets carry a 1px hairline border plus a diffuse shadow (`0 12px 34px -24px rgba(22, 53, 31, 0.32)`) that deepens slightly on hover. The forest plate is flat. Parallax decor floats inside the member journey's scene panels on their own layers.

### Named Rules
**The Forest Plate Rule.** Deep-forest plates (with ivory/lime text) are reserved for the featured pricing card and the closing CTA; forest also anchors active navigation fills.

## Shapes

Pills (`9999px`) for buttons, nav links, chips and tags; 22px for feature tickets; 24px for paper cards; 28px for forest plates; 16px for inputs and small inset rows; full circles for icon chips, live dots and the comparison handle. Borders are 1px hairlines except 2px focus/dashed accents.

## Components

### Buttons
- **Shape:** pill, Bricolage Grotesque bold label.
- **Lime:** lime fill, ink text (`16px 32px`), hover lime-dim; used for the hero's primary trial CTA and the navbar trial pill.
- **Forest:** forest fill, white text, hover forest-dim; used inside white sections.
- **Outline:** white fill, hairline border, ink text; hover border turns forest.
- **Underline link:** plain text with arrow icon, no pill container.

### Paper Cards & Feature Tickets
- **Corner Style:** 22–24px radius.
- **Background:** white on ivory; 1px hairline border.
- **Hover / Active:** border turns forest or lime, shadow deepens.
- **Internal Padding:** 20–32px.

### Forest Plates
- **Background:** `#16351f`, ivory text, lime highlights, `white/15` inset borders, 28px radius.
- **Use:** featured plan and final CTA.

### Inputs
- **Style:** white field, 1px hairline border, 16px radius.
- **Focus:** forest outline ring with 3px offset.
- **Error:** danger token message below the field.

### Navigation
Fixed rounded white pill bar floating over the page with a hairline border and soft shadow; forest wordmark, pill links, and a lime pill "Start free trial" CTA. Collapses to a clean mobile dropdown under `sm`.

### Signature: Hanging Garland Hero Slider
Full-bleed dotted lime-wash ground with a thin sagging cubic festoon string (`M 0 8 C 768 8, 768 108, 1152 108 C 1536 108, 1536 8, 2304 8`, rounded joins between cycles). Each cycle of eight white feature tickets owns its string, so static `--arc-y` / `--arc-rot` offsets computed from the same curve keep lime clips on the wire while a pure-compositor 46s CSS `rail-slide` translates the duplicated track — zero per-frame JavaScript or layout reads. Titles, capability lines and a lime star descriptor echo the reference without invented star ratings. Two identical halves wrap seamlessly at `-50%`; hover pauses the animation, and reduced motion holds a static aligned arc.

### Signature: Capability & Outcome Grids
Three adjacent sections use deliberately different structures so the page never reads as one repeated card grid. `#extra-features` lives inside the single `#features` section as its second half: all eight core capabilities (RBAC, expense & budget, membership plans, invoicing & payments, multi-branch, member management & health tracking, analytics, AI churn prediction & reporting) in a two-column ruled ledger — icon, title, body and a concrete "tune" detail line per row on white ground, no card containers. `#why-choose-us` sets four numbered reasons in one ruled editorial paper plate on a lime-wash band, with forest numerals underlined in lime. `#boost-revenue` uses six outcome cards on white ground with a 2px lime top rule, separated from `#solutions`' ivory ground. All copy is grounded in verified `FEATURES.md` / `PRODUCT.md` capabilities without invented metrics or support guarantees.

### Signature: Feature Showcase — One Sample Tuesday (single detailed section)
The single `#features` section ("Your gym is already running before you reach the desk.") replaces the former bento-plus-capability-grid pair. Its header frames one illustrative sample Tuesday at IronCore Fitness with the demo cast (Aditya taps an Instagram ad at 6:39, his trial QR opens Turnstile #1 at 6:42, Pooja renews from WhatsApp at 10:32) and carries an explicit "not a customer story" note. Below, time-stamped modules present all three core flows at once in an asymmetric 12-column bento on white ground: a wide Instagram-lead-CRM card (7 cols, 06:41 AM) with detailed bullets and a Meta pipeline widget; a tall biometric-gate card (5 cols, two rows, 06:42 AM) with bullets, a lime-wash 6:45 AM gate callout, floor-density bar and gate log; a wide WhatsApp-dues card (7 cols, 10:30 AM) with bullets and a three-step reminder → UPI → GST receipt thread. Below the bento, `#extra-features` continues the same section as a two-column ruled ledger of the eight remaining capabilities, each with a concrete mechanics line. Nothing is hidden, tabbed, sticky or auto-cycled; on mobile the bento stacks in a single column and the ledger in one ruled column.

### Signature: Scroll Journey (Member journey)
The four-step member journey is a scroll-driven layout, never an auto-slider. A sticky left rail lists steps `01–04` and highlights the card that sits in the viewport centre (IntersectionObserver); below `lg` a compact sticky step bar replaces the rail. Cards stack in the right column so nothing is hidden behind a click; rail buttons act as jump shortcuts. Each card is a two-column split: a tinted scene panel (lime wash or surface tint) with flat decorative shapes moving at different `--parallax-depth` factors and a floating mock-UI card, and a text column with number chip, headline, body and check-list bullets. The active card gets a forest border and deeper shadow (`.scroll-card.is-active`).

### Signature: Manual vs Flux Comparison
A split-pane comparison with two static, always-readable labels above it (`By hand` / `With FluxFitness`) and a draggable centre grip (invisible full-area range input, keyboard accessible, clamped 28–72%). The left pane is the warm paper manual register (`#FCEFE7`, coral-toned copy and muted icons); the right pane is clean white with forest/lime checks. Both panes list the same four moments in matching rows so the split stays aligned, and nothing moves until the visitor drags. Below `sm` both sides render stacked. There is no auto-scrub.

### Signature: Sample Data Discipline
All product previews — dashboard KPIs, chat threads, gate logs and calculator outputs — use one consistent demo cast (Aditya Sharma, Pooja Nair) and one fee (₹1,999), carry an explicit "sample" label, and avoid invented performance deltas, fake GSTINs, fake discount offers or unverified support guarantees. The calculator shows only transparent arithmetic on visitor-set inputs.

## Motion Grammar

- **Reveal:** IntersectionObserver adds `.is-visible`; content is visible by default and only hidden once `html.js` confirms JS is running. Stagger via `--reveal-delay`.
- **Autoplay:** hanging garland hero slider (46s compositor-only CSS loop, hover pause), capability marquee (34s linear) — no clicks needed to explore. The feature bento, new grids, journey and comparison never autoplay.
- **Scroll-driven:** the journey's sticky rail tracks the card at the viewport centre via IntersectionObserver; rail buttons scroll that card to centre. The feature bento is static content revealed once on scroll.
- **Parallax:** one `requestAnimationFrame` scroll handler writes per-card `--journey-progress` on `[data-journey-card]`, which `.journey-parallax` layers multiply by their `--parallax-depth`.
- **Reduced motion:** `prefers-reduced-motion: reduce` disables all continuous animations, reveals, parallax and auto-rotation while leaving every section visible.

## Do's and Don'ts

### Do:
- **Do** use Material Symbols Outlined at one consistent weight; never emoji as icons.
- **Do** keep numerals tabular in dashboards, prices and the revenue calculator.
- **Do** theme selection, focus rings, caret, scrollbars and underline offset from the lime/forest palette.
- **Do** keep the page light and flat-tinted; use forest plates intentionally for contrast.
- **Do** disable continuous motion and keep content visible under `prefers-reduced-motion`.

### Don't:
- **Don't** use gradients (backgrounds, text or buttons), dark sections or dark theme toggles on the marketing page.
- **Don't** use heavy borders, square corners or serif newspaper type — this world is rounded and soft.
- **Don't** invent metrics, testimonials, case studies, discounts or support-time guarantees; PRODUCT.md flags existing numbers as unverified placeholder copy.
- **Don't** use manual tints outside the "old manual way" comparison side and error states.
- **Don't** add uppercase eyebrow/kicker labels above headings, `FEATURE 0n` counters, same-size icon-heading-text card grids, decorative `→` arrows on non-interactive cards, or repeated `bolt` / `Verified` / `live-dot` decorations.
- **Don't** ship fake affordances that collect nothing (client-only "Was this helpful?" buttons, empty video modals) or unverified status badges ("active now", "Online") on static previews.

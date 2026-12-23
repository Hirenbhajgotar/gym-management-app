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
never a dark theme. The page demonstrates the product live: an arced auto-sliding feature
rail in the hero, a realistic "Live Ops Command" dashboard with rotating next-best-action
suggestions, a static live-module bento, a scroll-driven member journey and a draggable
manual-vs-Flux comparison — nothing is hidden behind a click to discover the product.

**Key Characteristics:**
- Light ground (`#FBFAF6` ivory / `#FFFFFF` paper) everywhere; no dark theme, no gradients.
- Bricolage Grotesque display headings (tight, heavy), Figtree body and uppercase tracked labels.
- Rounded language: pill buttons and nav, 22–28px cards/plates, 1px hairline borders.
- Soft forest-tinted shadows for lift; forest plates for contrast; manual tints only for the "manual/old way" side and error states.
- One motion grammar: scroll reveals, two ambient marquees, rotating next-action tip and per-card journey parallax — all reduced-motion safe.

## Colors

Warm neutrals with a committed lime accent and forest contrast.

### Primary
- **Lime** (`#c7f035`, container token `--color-primary-container`): CTAs on forest/ivory, active markers, progress fills, live dots, icon chips. Hover deepens to **Lime Dim** (`#afd926`).
- **Forest** (`#16351f`, `--color-primary`): primary buttons, active tab fills, active rail items, the "with FluxFitness" side, the comparison handle, the dashboard sidebar and closing CTA.
- **Ink** (`#161a12`): default type on light surfaces; text on lime.

### Neutral
- **Ivory** (`#fbfaf6`): page ground and alternate section bands.
- **Paper** (`#ffffff`): cards, tickets, inputs.
- **Lime Wash** (`#eef6d2`): flat tint behind the hero and the feature-module band (not a gradient).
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

Max-width 7xl (`80rem`) container with `px-4 sm:px-6`; fixed pill navbar with `scroll-margin-top: 5.5rem` on anchor sections. The hero is a centred headline with a full-bleed arced feature rail below it; the second hero splits copy and a light app-window dashboard mock on a 12-column grid; the feature showcase is a 12-column live-module bento on a lime-wash band; comparison, revenue calculator and pricing use two-column splays; the core capability directory pairs one paper card with a ruled list; everything collapses to one column at 390px with zero horizontal overflow. Sections use `py-16 sm:py-24` alternating ivory and white grounds.

## Elevation & Depth

Soft, layered and forest-tinted. Paper cards and feature tickets carry a 1px hairline border plus a diffuse shadow (`0 12px 34px -24px rgba(22, 53, 31, 0.32)`) that deepens slightly on hover. The forest plate is flat. Parallax decor floats inside the member journey's scene panels on their own layers.

### Named Rules
**The Forest Plate Rule.** Deep-forest plates (with ivory/lime text) are reserved for the featured pricing card and the closing CTA. Inside the product dashboard mock, forest anchors the app sidebar while the workspace stays light.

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
- **Use:** featured plan, final CTA, and the product dashboard mock's sidebar.

### Inputs
- **Style:** white field, 1px hairline border, 16px radius.
- **Focus:** forest outline ring with 3px offset.
- **Error:** danger token message below the field.

### Navigation
Fixed rounded white pill bar floating over the page with a hairline border and soft shadow; forest wordmark, pill links, and a lime pill "Start free trial" CTA. Collapses to a clean mobile dropdown under `sm`.

### Signature: Arced Feature Rail
Full-bleed, continuously auto-sliding marquee of six white feature tickets, each tilted (−4°, 0°, +4°) and vertically offset to form a gentle fan under the hero. Duplicated for a seamless 46s loop; pauses on hover/focus; static and complete under reduced motion.

### Signature: Live Ops Command
A realistic light product dashboard mock framed as an app window: browser chrome with the `app.fluxfitness.in/owner/dashboard` address and traffic dots, a forest sidebar (brand mark, Dashboard/Members/Payments/Attendance/Leads/Reports with a lime active item, branch footer), and a `surface-container-low` workspace. The workspace stacks a top bar (branch title, date chip, live pill), three KPI cards (monthly collection, floor density with bar, renewals due), a flat six-bar collections chart beside a live check-ins feed (granted rows, trial QR row, red gate-locked row, device status), and a recent-payments list beside queued due reminders. All flat colour, no gradients; tiny type (8.5–10px) for dashboard density. The accompanying white "Live suggestions" card rotates its next-best-action tip every 4.2s without clicks.

### Signature: Live Module Bento (Feature showcase)
The feature section ("Every moving part, handled.") sits on a flat lime-wash band and presents all three modules at once in an asymmetric 12-column bento — deliberately different from the journey below. A wide WhatsApp-dues card (7 cols) pairs outcome-first copy and chips with a chat-thread widget; a tall biometric-attendance card (5 cols, two rows) pairs copy with a live floor-density bar and gate rows; a wide Instagram-lead-CRM card (7 cols) pairs copy with a lead-pipeline widget. Nothing is hidden, tabbed, sticky or auto-cycled; on mobile the cards stack in a single column. Copy is framed as daily outcomes ("Dues collected without the phone calls", "The door only opens for active members", "Every ad click gets a reply") rather than repeating the journey's member-story steps.

### Signature: Scroll Journey (Member journey)
The four-step member journey is a scroll-driven layout, never an auto-slider. A sticky left rail lists steps `01–04` and highlights the card that sits in the viewport centre (IntersectionObserver); below `lg` a compact sticky step bar replaces the rail. Cards stack in the right column so nothing is hidden behind a click; rail buttons act as jump shortcuts. Each card is a two-column split: a tinted scene panel (lime wash or surface tint) with flat decorative shapes moving at different `--parallax-depth` factors and a floating mock-UI card, and a text column with number chip, headline, body and check-list bullets. The active card gets a forest border and deeper shadow (`.scroll-card.is-active`).

### Signature: Manual vs Flux Comparison
A split-pane comparison with two static, always-readable labels above it (`By hand` / `With FluxFitness`) and a draggable centre grip (invisible full-area range input, keyboard accessible, clamped 28–72%). The left pane is the warm paper manual register (`#FCEFE7`, coral-toned copy and muted icons); the right pane is clean white with forest/lime checks. Both panes list the same four moments in matching rows so the split stays aligned, and nothing moves until the visitor drags. Below `sm` both sides render stacked. There is no auto-scrub.

### Signature: Sample Data Discipline
All product previews — dashboard KPIs, chat threads, gate logs and calculator outputs — use one consistent demo cast (Aditya Sharma, Pooja Nair) and one fee (₹1,999), carry an explicit "sample" label, and avoid invented performance deltas, fake GSTINs, fake discount offers or unverified support guarantees. The calculator shows only transparent arithmetic on visitor-set inputs.

## Motion Grammar

- **Reveal:** IntersectionObserver adds `.is-visible`; content is visible by default and only hidden once `html.js` confirms JS is running. Stagger via `--reveal-delay`.
- **Autoplay:** hero feature rail (46s linear), capability marquee (34s linear) and live suggestions (4.2s) — no clicks needed to explore. The feature bento, journey and comparison never autoplay.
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

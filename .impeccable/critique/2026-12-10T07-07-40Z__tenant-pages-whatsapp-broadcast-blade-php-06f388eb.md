---
target: WhatsApp Broadcast page
total_score: 22
max_score: 40
na_heuristics: 
p0_count: 0
p1_count: 3
target_identity: "file:C:\\xampp\\htdocs\\projects\\gym-app\\resources\\views\\filament\\tenant\\pages\\whatsapp-broadcast.blade.php"
target_fingerprint: "sha256:12c09925490f15f3585a78b26233aa18bb1c68700817f4184ad00966c3657f76"
target_path: "C:\\xampp\\htdocs\\projects\\gym-app\\resources\\views\\filament\\tenant\\pages\\whatsapp-broadcast.blade.php"
timestamp: 2026-12-10T07-07-40Z
slug: tenant-pages-whatsapp-broadcast-blade-php-06f388eb
---
Method: dual-agent (A: general subagent · B: general subagent). Both worked from the updated source and the four current screenshots. A judged the enabled Send and confirmation from source because the captures are the empty state; B ran the detector (0 findings, regex-only) and verified the render/source.

## Design Health Score

| # | Heuristic | Score | Key Issue |
|---|-----------|-------|-----------|
| 1 | Visibility of System Status | 3 | Live count, cost, quota, preview and selected card are visible; but Send state ignores quota and credit sufficiency, so status shown does not match status enforced. Count changes are not in an `aria-live` region. |
| 2 | Match System / Real World | 3 | Preview is excellent, INR is right. "Audience Mode", "Broadcast Dispatch", "Required Credits" and the stacked quota/cooldown block are system words. |
| 3 | User Control and Freedom | 2 | Switching Audience Mode silently discards every hand-picked member and exclusion (`switchMode()`); Clear Filters also wipes exclusions. No undo or warning. |
| 4 | Consistency and Standards | 2 | Apply Filters is redundant with auto-apply; gray Clear/Apply carry identical weight; amber is both primary and warning hue. |
| 5 | Error Prevention | 2 | Template + recipients are gated, but quota, cooldown and wallet balance are not; the orchestrator refuses after the user confirms. |
| 6 | Recognition Rather Than Recall | 2 | Audience is four selects and a number; no chips, no applied-audience line; eligibility silently requires consent + phone. |
| 7 | Flexibility and Efficiency | 2 | No saved segments, repeat-last, duplicate, or template sorting; the weekly task is rebuilt from zero. |
| 8 | Aesthetic and Minimalist Design | 3 | Clean density at 1440; the rail is five stacked cards, one template leaves a half-grid hole, green and amber accents compete. |
| 9 | Error Recovery | 2 | Blocked guidance is specific; filter errors are keyed to the radio; post-confirm failures surface a raw toast with no next step. |
| 10 | Help and Documentation | 1 | Nothing explains credits vs wallet, 1 credit = 1 message, why 187 of 240, filter OR/AND semantics, or the price basis. |
| **Total** | | **22/40** | **Acceptable (20–27)** |

The surface is polished and coherent. The leaks are trust and control at the spend moment, not styling.

## Design Specificity Verdict

**LLM assessment:** Recognizably a WhatsApp tool, and specific where it matters most: the rail preview is a real chat surface (wallpaper, bubble, ticks, timestamp, variable-mapping chips), not a generic message textarea. Gym specificity stops at vocabulary — "Membership Plan", "Trainer", "Active (Membership Valid)" is schema, not intent. The Indian context is carried almost entirely by the ₹ symbol and a config-fixed USD→INR rate.

**Deterministic scan:** 0 findings across the nine Blade targets (exit 0 on the batch, per-file, and directory cross-check). Blades are scanned in regex mode; DOM rules that matter here (`text-overflow`, `low-contrast`, `nested-cards`, `content-hidden-at-rest`, `first-viewport-column-overflow`, `clipped-overflow-container`) did not run. This is not a clean bill of health. A throwaway probe outside the repo fired `overused-font`, so the scan is live; no suppressions are configured.

**Visual overlays:** Not injected. Evidence is the four current screenshots plus source. Sticky behaviour and the template-grid scrollbar are source-only; no modal screenshot exists.

## Overall Impression

The score moved **16 → 22**. The P0 card and the layout are fixed; the page reads as a finished tool. The remaining leak is the spend moment: Send can be gold while quota or credits will refuse it, billing speaks two units, and after sending the page blanks with no landing place. Fix the gate and the landing before another visual pass.

## What's Working

1. **The rail preview is the design.** Resolved-body bubble, wallpaper, ticks, timestamp, and `{key} → label → source → value` chips make variables auditable instead of abstract.
2. **The confirmation shares the rail's data.** `getBroadcastConfirmationData()` reads the same `targetCount`, `getBillingSummary()` and `getScheduleSummary()`, so the modal cannot contradict the page. The dynamic submit label is a good touch.
3. **Blocked send is explained, not just disabled.** Lock icon, gray treatment, plain-language reason, `role="status"` + `aria-live="polite"`.

## Priority Issues

### [P1] Send is enabled while the system will refuse

- **What:** `isSendBlocked()` checks only `blank(template_id) || targetCount === 0`. The rail shows quota 2/2 and, for app-billed gyms, a wallet that may be below `Required Credits`; `BroadcastOrchestrator` enforces quota, cooldown and credits later — after the user confirms.
- **Why it matters:** The user completes the ritual and is told "Daily broadcast limit reached" after confirming an irreversible send, while the page displayed the exact number that forbade it. This is the most trust-damaging pattern on a spend page.
- **Fix:** Extend `isSendBlocked()` to include quota `remaining <= 0`, an active cooldown, and insufficient credits; extend `getSendBlockedGuidance()` with the specific recovery and time. Surface the gate in the rail next to the quota card.
- **Suggested command:** `/impeccable harden`

### [P1] Billing speaks two units and never says what this send costs

- **What:** Self-managed gyms get `Expected Cost ≈ ₹X`; app-billed gyms get `Required Credits: 24` and `Wallet (60 credits): ₹1,200`. Before a template is selected the self-managed estimate falls back to the utility rate, so the number can jump ~5× when a marketing template is chosen.
- **Why it matters:** At the spend moment the owner does arithmetic and watches the price jump with no explanation. First load says `≈ ₹0.00`, the most prominent financial element starts at zero.
- **Fix:** One sentence per billing mode: "This send uses 24 of your 60 credits (₹480). 36 credits left." For self-managed show the rate ("24 × ₹0.90 marketing") and qualify the estimate until a template is selected. Replace the ₹0.00 first load with "Pick an audience to see cost".
- **Suggested command:** `/impeccable polish`

### [P1] The spend has no landing place

- **What:** `sendBroadcast()` fires a toast and calls `initializeForm()`. The page wipes to empty. There is no "View broadcast" action and no broadcast history page.
- **Why it matters:** A gym owner who just spent credits on 187 messages gets "Broadcast Started!" and a blank form; the next question (did everyone get it, who failed, what did it cost?) has no answer within reach.
- **Fix:** Add success-notification actions ("View broadcast", "Send another"), render a post-send summary card in place of the form, and add a broadcast record list under WhatsApp. Do not reset the audience.
- **Suggested command:** `/impeccable shape`

### [P2] Filters auto-apply, and Apply Filters is a lie

- **What:** Every filter change calls `updatedFilters()` → `applyFilters()`; the same method is also wired to a gray Apply Filters button. `applyFilters()` throws while the user is still composing (last filter cleared, or a single filter matches nobody), keyed to the Audience Mode radio.
- **Why it matters:** Half-composed queries raise errors, clearing a select raises an error, and the button performs no action the user has not already performed. The user learns that the errors and the button are noise.
- **Fix:** Choose one model. Preferably apply on change, remove the Apply button, never validate while composing (warn inline in the summary), and key the message to a filter-group container. Delete `filtersApplied`.
- **Suggested command:** `/impeccable distill`

### [P2] The audience has no identity, and exclusions are invisible

- **What:** Four multi-selects, OR within a field and AND across fields, silently narrowed by marketing consent + phone. No chips, no applied-audience line, no explanation of the 240→187 gap. The modal shows Recipients and "Excluded: 0" but no terms.
- **Why it matters:** The recipient count determines spend and is the one number the user cannot verify; "Excluded: 0" hides the upstream consent exclusion.
- **Fix:** Add an applied-audience chip row with per-filter removal and a line: "187 of 240 members. 53 excluded by consent or missing phone." Carry the chips into the confirmation modal with a "View recipients" link.
- **Suggested command:** `/impeccable shape`

## Persona Red Flags

**Alex (daily operator).** Nothing compounds: no saved segment, repeat-last, duplicate, or template sorting, and `initializeForm()` erases the audience after every send. Week two starts at the same four empty selects.

**Riley (phone-only).** At 390 the page runs ~2,600px and Send sits at the very bottom, below Schedule, the summary, quota and preview. There is no sticky commit bar on mobile, and the preview she should check is far above the button.

**Sam (keyboard/screen reader).** The auto-apply count changes in a plain `<span>` with no live region; removing the last filter produces an error attached to the Audience Mode radio; the template grid scroll container has no `tabindex`, so keyboard users cannot scroll it past one screenful.

**Casey (cost-skeptical owner).** First load says `≈ ₹0.00`; a template click can change it to `≈ ₹21.60` with no per-message rate. "≈" plus two decimals implies precision the fixed ₹90/USD estimate cannot deliver, and `Required Credits` vs `Wallet ₹1,200` does not tell them what gets spent.

## Minor Observations

- Sticky rail can swallow Send: `max-height: calc(100vh - 6rem); overflow-y: auto` with the Variables section visible can put Send below an internal scroll. Pin Send to the rail's bottom.
- Template grid leaves a hole: `md:grid-cols-2` with one template shows a single card beside a blank half-card.
- `filtersApplied` is written five times and read by zero views; remove it or surface it.
- Blocked guidance uses an error triangle for a non-error; a checklist/info glyph would not read as an error at load.
- Sandbox hides the action but leaves the guidance paragraph under nothing.
- Confirmation modal: "Excluded: 0 recipient(s)" always renders; the billing line is the only row without a bold label; "Schedule: Send now" repeats the amber warning; "Confirm Broadcast Dispatch" is ops jargon.
- Recipients modal at zero renders both the "No recipients yet" card and the "Excluded (0)" panel.
- Color token drift: three views carry their own `<style>` block with hardcoded hexes; the picker emerald is not the panel `success` green.
- Dark-mode focus: `focus-visible:ring-2 ring-offset-2` on template cards has no explicit offset color, so the offset ring can be white in dark mode.
- `order_verification` registry names appear as card titles when `display_name` is empty.
- The ₹90/USD rate is unlabeled as the estimate basis.
- B: `x-cloak` is inert on this page (the app CSS bundle is not loaded on Filament panels), so cards paint before Alpine filters them.
- B: `broadcast-confirmation.blade.php` branches on the display string `'Not scheduled yet'`; renaming the copy silently degrades the "choose a date" state.
- B: at 1024–1279 the rail is ~280–312px and `min-w-max` stats may wrap, potentially leaving a lone divider at a line edge; no capture exists in that band.
- B: pluralization uses "recipient(s)" while the rest of the codebase pluralizes properly.
- B: the template count is server-rendered `count($cards)` while search tracks `visibleCount`, so a non-match still reads "1 template available".
- B: `<h4>` inside `<button>` enters heading navigation as the card title.
- B: the 1440 rail ends ~470px before the main column; sticky mitigates it only while scrolling.
- The 768/390 right-edge flush may be a capture/scrollbar artifact rather than real overflow.

## Questions to Consider

1. If the product allows two broadcasts per day, why is the page shaped like a composer for a rare blast rather than a weekly rhythm? Where is last week's send?
2. Why is the audience expressed as database columns instead of "dues pending", "expiring in 7 days", "we miss you"?
3. Who is the 187th recipient? If the answer requires closing the confirmation modal, what exactly did the confirmation confirm?
4. Why does the owner type `{1}` and `{2}` when the same query that builds the audience already knows the member's name, plan and expiry date?
5. Is "credit" a unit a gym owner can hold in their head, or an internal abstraction that leaked onto the most expensive button in the app?
6. If the disabled Send is gray when blocked and gold when enabled, what does the page communicate when the button is gold but the quota card says zero?

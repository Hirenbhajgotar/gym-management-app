---
target: WhatsApp Broadcast page
total_score: 16
max_score: 40
na_heuristics: 
p0_count: 1
p1_count: 3
target_identity: "file:C:\\xampp\\htdocs\\projects\\gym-app\\resources\\views\\filament\\tenant\\pages\\whatsapp-broadcast.blade.php"
target_fingerprint: "sha256:b527fbd68bbb1d346cbc38e9c2888fdb83db88e6585b5b013c5ce4471027a1e8"
target_path: "C:\\xampp\\htdocs\\projects\\gym-app\\resources\\views\\filament\\tenant\\pages\\whatsapp-broadcast.blade.php"
timestamp: 2026-12-09T16-45-54Z
slug: tenant-pages-whatsapp-broadcast-blade-php-06f388eb
---
Method: dual-agent (A: general subagent · B: general subagent). A was rerun after its first attempt hung on a Playwright call; the second run completed from source + captured screenshots.

## Design Health Score

| # | Heuristic | Score | Key Issue |
|---|-----------|-------|-----------|
| 1 | Visibility of System Status | 1 | The two numbers that gate the send — Total Recipients and cost — render as nothing on desktop at ≥640px. The page's entire status display is blank. |
| 2 | Match System / Real World | 2 | Gym-native filter labels, but "Audience Mode / Audience filter", "Required Credits", "Today's quota: 2/2 remaining" and `$` pricing don't map to how an Indian owner thinks about "who am I messaging and what will it cost". |
| 3 | User Control and Freedom | 2 | Clear Filters, exclude/restore and mode switch are good, but a filter change silently wipes exclusions, there is no undo after send, and there is no "all members" path. |
| 4 | Consistency and Standards | 2 | Two amber primary buttons on one page for very different stakes; filters auto-apply on change *and* have an Apply button; three units (quota / credits / $); three accent systems. |
| 5 | Error Prevention | 1 | A disabled Send that looks enabled and saturated; "Send Now" is the default with no cost-per-message surfaced; filter changes destroy exclusions without warning. |
| 6 | Recognition Rather Than Recall | 2 | Nothing summarizes *which* filters are applied; you must re-read four multi-selects. Exclusions live only behind a modal. The template preview is the exception. |
| 7 | Flexibility and Efficiency | 2 | No saved segments, no "repeat last broadcast", no duplicate, no bulk import. Search on the template picker is the only shortcut. |
| 8 | Aesthetic and Minimalist Design | 1 | ~840px of dead white space in the right column, a 240px mostly-empty green block, a 240px mostly-empty "View recipients" box, sections nested inside sections. |
| 9 | Error Recovery | 2 | Copy is plain but keyed to the wrong field (`data.filters.plans` renders under Membership Plan for errors about "no filters" or "no members"). The restore-excluded flow is well built. |
| 10 | Help and Documentation | 1 | Quota, credits and cost are never explained; no wallet balance, no per-message rate, no link from "Required Credits" to Purchase Credits. |
| **Total** | | **16/40** | **Poor (12–19)** |

Good bones, broken presentation. Most points are lost to one CSS bug, one layout decision and a missing audience-state model — not to the underlying safety design, which is above average.

## Design Specificity Verdict

**LLM assessment:** Partially authored, not category-interchangeable — but only in patches. The WhatsApp preview (wallpaper, bubble, blue ticks, variable-mapping chips), the gym vocabulary (Membership Plan, Trainer, Active/Inactive) and the quota/credit mechanics are clearly for *this* product; a generic bulk-SMS tool would not have a trainer filter or a daily quota. But the surrounding chrome is Filament form-soup: four empty selects, an unlabeled schedule radio, a floating stat card. And the economics are Twilio-shaped, not owner-shaped (USD "Expected Cost", "Required Credits" and "quota" all measuring the same scarcity in three units). A gym owner sending "Diwali timings" at 9pm is not visible in the design anywhere.

**Deterministic scan:** 0 findings across all six Blade targets (exit 0 on each; a probe file with `font-family: Inter` + gradient text returned exit 2, proving the scan is live, and no suppressions are configured). Critical caveat: `.blade.php` is scanned in regex mode, so Filament-generated DOM and computed layout are invisible to it. "0 findings" means no static slop patterns in the authored Blade, not that the rendered surface is clean — the P0 below is a runtime CSS-cascade bug the detector structurally cannot see.

**Visual overlays:** Not injected. The overlay flow was skipped after the first assessment attempt hung on a live Playwright/Livewire interaction; browser evidence instead comes from three captured screenshots plus exact DOM geometry (card 241×198; stats text 59–251px below the card's bottom edge; icon tile stretched to 164px).

## Overall Impression

The page opens well — clear title, a useful one-line purpose, and a WhatsApp-shaped preview that immediately signals "this does the thing I bought". Then the first viewport undercuts it: a green card with an icon and no text, and a giant empty bordered box where the audience should be, both reading as "this page is broken". On a screen where the user is about to spend money, that is the wrong first impression. The single biggest opportunity is to turn the orphaned summary row into the page's persistent, legible source of truth — recipients, cost, quota and preview — co-located with the send action.

## What's Working

1. **The template preview is genuinely authored.** A WhatsApp-shaped bubble on a wallpaper, blue double ticks, a live timestamp, and variable-mapping chips showing `{key}` → source → resolved value. This is the product promise ("WhatsApp-first") rendered as an artifact instead of a dropdown label. It is the single best thing on the page.
2. **The state model is safer than the UI suggests.** `getRecipientQuery()` is the single source of truth for count, table and dispatch; exclusions persist across filter changes; `BroadcastMemberQuery` owns eligibility so the summary and the send cannot drift. Most products at this stage let the confirmation modal and the table disagree.
3. **Real intent in the small copy and semantics.** "Approved templates only. Variables resolve in the preview before sending." is specific and useful. Template cards use `aria-pressed`, the search has an `sr-only` label, the disabled send carries a reason, and the restore-exclusion control has `focus-visible` rings and a loading state. Someone cared.

## Priority Issues

### [P0] The recipient count and cost are invisible on desktop

- **What:** `whatsapp-broadcast.blade.php` applies `height: 100%` to `.wa-recipient-grid .fi-fo-field-wrp`, its inner `div`s, `.fi-fo-placeholder` and `.fi-btn` at `min-width: 640px`. The `SummaryStatCard` icon block (`shrink-0`, now full height) consumes the row, and the stats wrapper wraps onto an overflowed line outside the card. On the live page the card is 241×198; the "Total Recipients" label sits 59px below the card's bottom edge, the "0" value 75px below, and "Expected Cost / $0.00" 235–251px below — all painted outside the card and largely covered by the next section. Mobile (<640px) renders the card correctly, proving the rule is the cause.
- **Why it matters:** Total Recipients and cost are the two facts a user must verify before spending money. The page's primary status display is blank at the only width where it is arranged as a two-column dashboard. It also reads as a rendering bug and poisons trust in the confirmation modal that reuses the same figure.
- **Fix:** Delete the height-forcing rules. Stretch only the "View recipients" button (`items-stretch` on the grid, `h-full` on the button) and give the stat card its own `min-h` with two stacked labeled values ("Recipients 148", "Cost ₹…") instead of one bar-separated string.
- **Suggested command:** `/impeccable polish`

### [P1] The Split leaves ~840px of dead space and inverts the hierarchy

- **What:** The right column (Broadcast Quota + Template Preview) ends at roughly y=610 while the left column runs to roughly y=1450. Two oversized empty containers dominate the fold: the 240px green card and the 240px "View recipients" box. The form is nested `Section → Section → Grid` inside a card, so borders stack three deep.
- **Why it matters:** An Operate surface is judged on scanability; this composition says "unfinished admin page". It also puts preview and quota — the two things you check *after* picking a template and *before* sending — hundreds of pixels away from the Send button.
- **Fix:** Kill the Split. One column for input, max-width ~760px, with a sticky right rail (or a summary block directly above Send) containing recipients, cost, quota and the template preview. That single change also fixes the orphaned summary row.
- **Suggested command:** `/impeccable shape`

### [P1] The disabled Send looks enabled, and two amber primaries compete

- **What:** `sendBroadcastAction()` is a `color('primary')` button with `disabled(...)`; Filament renders it at ~70% opacity on an amber fill. White on amber-600 is a 3.19:1 contrast ratio, and opacity pushes it lower — but it still reads as the loudest object on the page. Simultaneously "Apply Filters" carries the same amber fill, so the page has two primary CTAs with wildly different stakes. The guidance line uses `text-primary-600` (amber ~3.19:1 on white); it is the *only* explanation and it fails AA.
- **Why it matters:** On a money-spending surface, "the send button won't work and I don't know why" is the worst failure mode. The opposite failure is a user who thinks it is enabled, clicks, and gets nothing. The reason text is also the least legible text on the page.
- **Fix:** Disabled = neutral gray outline + lock icon + the reason as adjacent body text (gray-600/700, ≥4.5:1), not a hover tooltip (unreachable while disabled). Demote Apply Filters to a secondary/gray button, or remove it. When the page is ready to send, amber should be the only saturated thing on screen.
- **Suggested command:** `/impeccable harden`

### [P1] There is no representation of the applied audience

- **What:** `applyFilters()` throws `Audience Filtering required: Please select at least one filter before applying.` when nothing is selected — so "everyone" is not a legal audience. After applying, there is no chip row and no "Applied: Active members · Plan: Gold" line, and the count is (see P0) invisible. `updatedFilters()` auto-applies on every change *and* the Apply Filters button exists. `clearFilters()` silently drops all exclusions.
- **Why it matters:** The user's core question is "who is this going to, exactly?" — the design answers it with four selects they have to re-read. Requiring a filter to reach everyone is backwards: the most common broadcast ("we're closed tomorrow") is to every member.
- **Fix:** Make "All members (1,248)" a first-class audience option. Show an applied-filter chip row with per-filter counts and a running total. Pick one behavior — live-apply or Apply button — and delete the other. Warn before a filter change clears N exclusions.
- **Suggested command:** `/impeccable distill`

### [P2] Units, currency and safety are unexplained at the confirmation

- **What:** Three scarcity models coexist: "Today's quota: 2/2 remaining", "Required Credits: N", "Expected Cost: $0.00". Billing mode silently determines which you see (`getBillingSummary()`). The modal description is a single dense sentence ending in "Excluded: 0 recipient(s)" with no wallet balance, no per-message rate and no irreversibility warning.
- **Why it matters:** The user cannot answer "can I afford this, and can I take it back?" at the moment they commit. USD on an Indian owner's screen is a specificity miss; "0/2 quota" with no explanation is a support ticket.
- **Fix:** Show wallet balance next to cost, one unit per billing mode, `₹` where the account is INR. Replace the sentence with a three-row summary (audience / cost / when) plus "This will send immediately and cannot be undone."
- **Suggested command:** `/impeccable clarify`

## Persona Red Flags

**Sam (accessibility).** The schedule radios are `Radio::make('schedule_type')->label('')`, so "Send Now / Schedule for Later" renders with no accessible group name and a screen reader announces two unexplained options at the bottom of the template card. The blocked-send guidance is amber-600 on white (3.19:1) and is the only explanation for a disabled control. White-on-amber primary buttons fail AA at 3.19:1. If Alpine is slow or fails, every template card sits under `x-cloak`, so the picker renders as an empty section. Errors about "no filters selected" render under the **Membership Plan** select because they are keyed to `data.filters.plans` — the wrong anchor for a screen-reader user navigating by field.

**Jordan (first-timer).** Reads "Today's quota: 2/2 remaining" and has no idea whether that means two messages or two broadcasts. Selects a plan, hits Apply Filters, then looks for a number and finds a green rectangle with a person icon in it — assumes the page is broken and may abandon. Clicks the very prominent orange Send Broadcast, nothing happens, and the amber line tells them to add a recipient even though they *just* tried to add an audience. Never discovers that the four selects apply automatically.

**Casey (mobile).** At 390px the page is a single ~10-screen column: filters → Apply → summary → View recipients → template picker → preview → schedule → Send at the very bottom. The count card and the Send button are separated by multiple viewport heights, so the last thing Casey sees before committing is a number they scrolled past long ago. "View recipients" becomes a full-width finger-width button wedged between two unrelated blocks. Template body text collapses to one or two characters per line at the narrow column.

## Minor Observations

- "1 template available" is server-rendered from `count($cards)`, while the component computes `visibleCount` only for the empty state — search for something absent and the header still claims templates are available while the "No templates match your search" panel shows below.
- Template card body is styled with a border + white background, so the message text "Order Id: #123" reads like an input field rather than a message preview.
- "Manage Templates" is a green (`success`) link that also carries a JS `onclick` duplicating `openUrlInNewTab()` — the color introduces a third accent and the handler is redundant.
- `x-cloak` on every card means the picker is blank during any Alpine initialization delay, with no skeleton.
- Template card titles use `truncate`; `Str::limit($body, 140)` is applied but the "0 variables" line is the only metadata shown alongside it.
- The preview wallpaper falls back to a remote GitHub-hosted image URL — an external network request on a page that should work offline.
- In dark mode the summary card still renders as a light surface with a pale icon strip, standing out against the dark canvas; the block reads as a light-mode leftover.
- `clearFilters()` and `switchMode()` both hard-reset `excludedMemberIds`; there is no confirmation and no count shown before it happens.
- The send confirmation is a `requiresConfirmation()` modal whose `modalDescription` is a pipe-joined single line — hard to scan and easy to misread at exactly the moment precision matters.

## Questions to Consider

1. Why must the owner construct an audience from four SQL-shaped filters *before* the page tells them how many people that is — instead of showing "All members (1,248)" and letting them narrow down?
2. If the two numbers that matter are recipients and cost, why is the recipient block the only element on the page erased by a CSS rule, and why is cost a fragment of a modal sentence rather than a persistent, legible figure?
3. What is "Apply Filters" for, when every select already re-queries on change? Two mechanisms for one job is how users learn not to trust either.
4. Why does a page that spends prepaid credits show no wallet balance, no per-message rate and no irreversibility warning — but does show a decorative WhatsApp wallpaper?
5. If a gym owner's most frequent broadcast is "closed tomorrow, tell everyone", why is "everyone" an invalid audience that throws a validation error?
6. What happens at quota 0? The page can render "0/2 remaining" in red with no path forward, no countdown copy beyond a minute string, and no link to Purchase Credits — is that state designed, or just possible?

---
title: "ADR-0023: Broadcast Composer State, Send Gating and Scoped Styling"
status: "Accepted"
date: "2026-12-10"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "whatsapp", "broadcast", "filament", "billing", "css"]
supersedes: ""
superseded_by: ""
---

# ADR-0023: Broadcast Composer State, Send Gating and Scoped Styling

## Status

**Accepted**

Recorded after implementation of spec [#411](https://github.com/Hirenbhajgotar/gym-management-app/issues/411). This ADR supersedes no earlier ADR. It records no schema, migration or column change.

## Context

The broadcast page showed its recipient count, cost and quota in separate areas, so an operator had to compare figures from different parts of the page before sending. The Send control only checked that a template and a recipient existed. It did not reflect the gym's daily broadcast quota, the one hour cooldown between sends, or whether the wallet could pay for the audience. A confirmation step showed a single line of text and did not restate the audience, exclusions, schedule or billing.

Billing has two shapes. An app billed gym spends message credits from a prepaid wallet. A self managed gym pays Meta directly, so a credit figure is misleading and an INR estimate is more useful.

The page also had a visual defect. Filament panel pages load only Filament's compiled CSS, not the app's Vite theme, so arbitrary Tailwind color utilities and several spacing utilities in the custom Blade partials never reached the browser. Template preview text became unreadable in dark mode, and the template picker lost its selected state. Enabling the app Vite theme globally moved every Filament page away from its expected styling, so that route was rejected.

## Decision

- **DEC-001**: Keep one summary rail for audience, cost and quota. `getSummaryStats()`, `getBillingSummary()` and `getBroadcastConfirmationData()` in `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` read the same recipient, template and schedule state, so the rail and the confirmation modal cannot show different figures.
- **DEC-002**: Make the two audience modes mutually exclusive. `Audience filter` applies plan, trainer, validity and payment rules. `Selected members` takes several named members. A mode switch clears the other mode's values, exclusions and validation errors. One recipient query drives the count, the modal table and the dispatch list, and a member removed from the audience stays excluded until restored or the audience is reset.
- **DEC-003**: Gate the Send control on template, recipients, quota, cooldown and credits. `isSendBlocked()` is the single check for the button, its icon and its guidance text. An app billed send is blocked when the wallet cannot cover the audience; a self managed send is not blocked by wallet credits. `getSendBlockedGuidance()` names the condition that is currently blocking the send.
- **DEC-004**: Present cost per billing mode. App billed gyms see required credits plus the INR wallet balance, and the confirmation sentence states credits used and credits left. Self managed gyms see an approximate INR cost, the per message rate for the template category and the configured USD to INR rate. One `formatInr()` helper renders every money value.
- **DEC-005**: Confirm before dispatch and summarise after it. The confirmation modal lists recipients, exclusions, template, schedule and billing, with an explicit warning for immediate sends and a prompt to set a time for unscheduled ones. After dispatch the page keeps the broadcast id and shows sent, failed and credit counts from that broadcast. `sendAnother()` clears only the summary and keeps the composer selections.
- **DEC-006**: Style the preview and picker with component scoped CSS. `resources/views/forms/components/template-preview.blade.php` and `resources/views/forms/components/template-picker.blade.php` declare their WhatsApp palette in a small `<style>` block with `.dark` rules. No panel wide theme is enabled, so no other Filament page changes.
- **DEC-007**: Use utilities that exist in Filament's compiled stylesheet for page layout, such as `flex`, `gap`, `px-6` and `py-8`. Avoid `space-y-*` and `p-8`, which are absent there and silently produce no spacing. The View recipients button uses a page scoped height rule at the `sm` breakpoint so it matches the summary card without affecting mobile stacking.

## Consequences

### Positive

- **POS-001**: The summary rail and the confirmation modal cannot disagree about recipients or cost, because both read the same state.
- **POS-002**: An operator can see why sending is blocked instead of guessing whether quota, cooldown, template or credits caused it.
- **POS-003**: App billed and self managed gyms each see a cost figure that matches how they pay.
- **POS-004**: Dark mode preview text, badges, selected cards and empty states now have readable contrast without changing any other panel page.
- **POS-005**: Empty states and cards have consistent spacing at the widths the page ships at.

### Negative

- **NEG-001**: The scoped styles duplicate the WhatsApp palette in two partials. A future palette change must update both files.
- **NEG-002**: The billing split adds two presentation branches to the summary and confirmation paths.
- **NEG-003**: The summary rail takes horizontal space beside the form. It stacks on narrow screens, so the figures move below the controls there.
- **NEG-004**: The scoped height rule depends on Filament's generated wrapper classes. A Filament upgrade that renames those classes would need the rule updated.

## Alternatives Considered

### Enable the app Vite theme on the admin panel

- **ALT-001**: **Description**: Register `resources/css/app.css` as the panel theme so all custom Tailwind utilities work.
- **ALT-002**: **Rejection Reason**: It replaced the base styling of every Filament page in the panel. The benefit to two components did not justify a global change.

### Keep arbitrary Tailwind values without loading the theme

- **ALT-003**: **Description**: Leave the color utilities in the partials and rely on Filament's stylesheet to provide them.
- **ALT-004**: **Rejection Reason**: Those rules are never generated for the browser, which is why preview text lost contrast in dark mode.

### Show one credit figure for every gym

- **ALT-005**: **Description**: Report required credits for self managed gyms as well.
- **ALT-006**: **Rejection Reason**: Self managed gyms pay Meta directly, so a credit figure does not describe what they will spend.

## Implementation Notes

- **IMP-001**: `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` owns the form state, the recipient query, `isSendBlocked()`, `getSendBlockedGuidance()`, `getSummaryStats()`, `getBillingSummary()`, `getBroadcastConfirmationData()`, `sendBroadcast()` and `sendAnother()`.
- **IMP-002**: Gating reads `BroadcastRateLimiter::canSend()`, its cooldown result and `WhatsAppMessageCredit::canSendMessage()`. Billing mode comes from `WhatsAppAccount::selfManageBillingMode()`.
- **IMP-003**: The page views are `broadcast-send-action.blade.php`, `broadcast-confirmation.blade.php`, `broadcast-sent-summary.blade.php`, `broadcast-quota.blade.php`, `broadcast-recipients.blade.php`, `broadcast-no-templates.blade.php` and `broadcast-view-recipients.blade.php` under `resources/views/filament/tenant/pages/`.
- **IMP-004**: Recipient filtering and the `member_ids` payload live in `app/Services/WhatsApp/BroadcastMemberQuery.php`.
- **IMP-005**: This decision introduces no database change. The broadcast and usage log fields are documented in `docs/whatsapp/database/whatsapp-broadcasts-fields.md` and `docs/whatsapp/database/whatsapp-usage-logs-fields.md`.

## References

- **REF-001**: [ADR-0022: WhatsApp Usage-Log Ledger and Shared Delivery-Status Ingestion](adr-0022-whatsapp-usage-ledger-and-delivery-status-ingestion.md), the delivery ledger that supplies sent and failed counts after dispatch.
- **REF-002**: [ADR-006: WhatsApp Broadcast Architecture](../whatsapp/architecture/ADR-006-whatsapp-broadcast-architecture.md), the chunked broadcast dispatch this page triggers.
- **REF-003**: `GLOSSARY.md`, the audience mode, audience filter, recipient and delivery status vocabulary used here.
- **REF-004**: `docs/whatsapp/feature/whatsapp-overview.md`, the feature level description of the Broadcast page.

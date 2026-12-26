---
feature: WhatsApp Filament Resources
status: active
last_updated: 2026-12-26
related_docs:
  - whatsapp-overview.md
  - whatsapp-usage-logs-fields.md
  - whatsapp-credit-transactions-fields.md
  - whatsapp-accounts-fields.md
  - whatsapp-packages-fields.md
  - whatsapp-templates-fields.md
---

# WhatsApp Filament Resources & Setup Wizard

## Overview

The WhatsApp feature includes Filament Resources and custom pages across both Admin and SuperAdmin panels for managing onboarding/setup wizards, templates, message activity, credit transactions, packages, and accounts. In the Admin panel, the read-only **Message Activity** page is the supported delivery-history surface; the legacy message-log resource remains registered but disabled.

---

## Admin Panel Pages & Resources

### WhatsAppSetup Page (Setup Wizard)

**File:** `app/Filament/Admin/Pages/WhatsAppSetup.php`
**Schema:** `app/Filament/Admin/WhatsAppSetup/Schemas/SetupWizardSchema.php`
**State Management:** `app/Filament/Admin/WhatsAppSetup/Concerns/HasSetupState.php`

Multi-step onboarding wizard for connecting WhatsApp providers (Meta WABA or Twilio) and setting up templates/credits.

**Step Structures by Provider:**

| Step # | WABA Flow | Twilio Flow | URL Slug |
|---|---|---|---|
| **Step 1** | Provider Selection | Provider Selection | `provider-selection` |
| **Step 2** | Billing Mode | Twilio Account | `billing-mode` (WABA) / `twilio-account` (Twilio) |
| **Step 3** | WhatsApp Business (WABA) | Phone Number | `whats-app-business` (WABA) / `phone-number` (Twilio) |
| **Step 4** | Templates (WABA) | Templates (Twilio) | `templates` |
| **Step 5** | Welcome Credits (WABA) | Welcome Credits (Twilio) | `welcome-credits` |

**State Engine & Navigation:**
- `determineSetupStep()`: Evaluates tenant account status and provider configuration to automatically land the user on the next incomplete setup step.
- `isStepAccessible($step)`: Restricts forward access to subsequent steps until prerequisite requirements (e.g. valid WABA connection and active account status for billing mode) are satisfied.
- **Slug-Based Redirection**: External flows (e.g., Embedded Signup callbacks and error redirects) pass `setup_step=whats-app-business` rather than numeric indices, ensuring resilient navigation across wizard step schema modifications.

---

### MessageActivity Page

**File:** `app/Filament/Admin/Pages/WhatsApp/MessageActivity.php`
**View:** `resources/views/filament/tenant/pages/message-activity.blade.php`

Read-only delivery-history page in the `WhatsApp` navigation group (label and title **Message Activity**, icon `heroicon-o-list-bullet`, navigation sort 7). One row represents one send attempt from the **WhatsApp usage log**, so broadcasts and non-broadcast sends appear together without duplicate rows.

**Permission:**

- Permission slug: `page_message_activity` (display name "Message Activity Page", category `communication`).
- Created and granted by migration `database/migrations/2026_12_26_000000_create_message_activity_permissions.php`, which grants tenant role rows for the default roles below plus the global super admin role. Super admins and other elevated roles also pass `BasePage::canAccess()`.

| Role | Access |
|---|---|
| Gym owner | Yes |
| Manager | Yes |
| Receptionist | Yes |
| Trainer | No |

**Data source and tenant scoping:**

- Base query: `whatsapp_usage_logs` rows where `gym_id` is the current tenant's gym (one row per send attempt, per ADR-0022 DEC-001).
- Left join to `whatsapp_broadcast_recipients` on `recipient.twilio_message_sid = whatsapp_usage_logs.twilio_message_sid`, restricted to recipients whose broadcast belongs to the current tenant's gym. `twilio_message_sid` is the provider message id column (Meta message id or Twilio message SID); the join is on the provider message id, not on timestamps or templates.
- Left join to `whatsapp_broadcasts` constrained to the current gym, and left join to `gym_members` constrained to the current gym.
- Only left joins are used. A usage-log row whose provider message id has no recipient match (for example an unlinked failed send with no provider id) still appears, with `—` for member name and broadcast run; no broadcast run is guessed.

**Table columns:**

| Column | Notes |
|---|---|
| Member | Member name from the joined gym member or the recipient snapshot; placeholder `—`; searchable by member name, member email or recipient member name |
| Phone | Phone from the joined member, recipient snapshot or usage-log recipient; copyable; placeholder `—`; searchable |
| Broadcast run | Broadcast run title, limited to 40 characters; links to the broadcast recipient drill-down when the row is linked; placeholder `—` |
| Delivery status | Badge from `WhatsAppUsageLogStatusEnum` (`queued`, `sending`, `sent`, `delivered`, `failed`, `undelivered`; a read receipt is recorded as `delivered`) |
| Sent | Sent timestamp, sortable, placeholder `—` |
| Delivered | Delivered timestamp, placeholder `—` |
| Error / failure reason | Error message, limited to 50 characters with full-message tooltip, danger color, placeholder `—` |
| Credits used | Numeric, placeholder `—` |
| Provider message ID | Provider message id (`twilio_message_sid`), copyable, placeholder `—`, searchable |

**Filters:**

- Delivery status select (`WhatsAppUsageLogStatusEnum`)
- Sent date range (`from` and `until` on `sent_at`)
- Member select (current tenant's members, searchable and preloaded)
- Broadcast run select (current tenant's broadcasts, searchable and preloaded)

**Search:** member name, member email, recipient name, member phone, recipient phone, usage-log recipient and provider message id.

**Sorting and pagination:** Default sort is most recent send (`whatsapp_usage_logs.sent_at` descending). Page sizes are 10 (default), 25 and 50.

**Actions:** None. The page is diagnostic and read-only: no create, edit, delete, resend, manual refresh-delivery-status action or bulk actions. Delivery state changes only through provider callbacks and the opt-in reconciliation command (ADR-0022 and ADR-0026).

---

### MessageActivityBroadcast Page (Broadcast Recipient Drill-down)

**File:** `app/Filament/Admin/Pages/WhatsApp/MessageActivityBroadcast.php`
**View:** `resources/views/filament/tenant/pages/message-activity-broadcast.blade.php`

Read-only drill-down opened by clicking a broadcast run on the Message Activity page. It is not registered in the navigation. The URL slug is `message-activity/{broadcast}` (relative route name `message-activity.broadcast`), the title is `Broadcast: {title}`, and a link at the top returns to Message Activity.

**Permission:** Shares the Message Activity permission instead of defining a second permission. `getPagePermissionSlug()` returns `message_activity`, so access is governed by `page_message_activity` and the same owner/manager/receptionist roles as the Message Activity page; trainers are denied.

**Tenant guard and data source:**

- `mount()` loads the broadcast by the route broadcast id scoped to the current tenant's `gym_id`; a missing broadcast or one belonging to another gym aborts with 404.
- The recipient query reads `whatsapp_broadcast_recipients` for that broadcast run and also requires the broadcast to belong to the current tenant's gym, because recipient rows do not carry their own `gym_id`.
- The table lists every recipient of the broadcast run across all statuses (`pending`, `sending`, `sent`, `delivered`, `read`, `failed`).

**Table columns:**

| Column | Notes |
|---|---|
| Member | Recipient member name, searchable |
| Phone | Recipient phone number, copyable, searchable |
| Delivery status | Badge from `WhatsAppBroadcastRecipientStatusEnum` |
| Sent | Sent timestamp, placeholder `—` |
| Delivered | Delivered timestamp, placeholder `—` |
| Failure reason | Failure reason, limited to 50 characters with full-message tooltip, danger color, placeholder `—` |
| Provider message ID | Provider message id (`twilio_message_sid`), copyable, placeholder `—`, searchable |

**Filters and search:** Delivery status select (`WhatsAppBroadcastRecipientStatusEnum`); search over member name, phone number and provider message id.

**Sorting and pagination:** Default sort by recipient id; page sizes 10 (default), 25 and 50.

**Actions:** None. The page is read-only with no row actions, bulk actions or manual refresh action.

---

### WhatsAppUsageLogResource (Legacy — Disabled)

**File:** `app/Filament/Admin/Resources/WhatsAppUsageLogResource.php`
**Model:** `WhatsAppUsageLog`
**Navigation label:** Message Logs
**Status:** Disabled (`canAccess()` always returns `false`)

This legacy resource stays registered in code but disabled. Because `canAccess()` returns `false`, it is hidden from the WhatsApp navigation and cannot be accessed by any role. Its `defaultRolePermissions()` (manager `view`/`view_any`, receptionist and trainer none) remain in code but cannot grant access while `canAccess()` is false.

Do not re-enable it alongside Message Activity: Message Activity is the single delivery-history surface. The legacy resource has no create/edit/delete actions; it was view-only with these table columns, filters and tenant scoping:

**Table columns:**

| Column | Type | Notes |
|---|---|---|
| `sent_at` | DateTime | Sortable, placeholder "Not sent" |
| `recipient` | Text | Searchable |
| `template.display_name` | Text | Limit 30 chars |
| `status` | Badge | From `WhatsAppUsageLogStatusEnum` |
| `credits_used` | Numeric | — |
| `twilio_cost` | Money (USD) | Toggleable |
| `delivered_at` | DateTime | Toggleable |
| `error_message` | Text | Limit 40, tooltip full message, toggleable, hidden by default |
| `twilio_message_sid` | Text | Toggleable, hidden by default, copyable |

**Filters:**
- Status select filter (from `WhatsAppUsageLogStatusEnum`)
- Date range filter on `sent_at`
- Has Error ternary filter

**Actions:** View only

**Scoping:** All queries scoped to `Filament::getTenant()`

### WhatsAppTransactionResource

**File:** `app/Filament/Admin/Resources/WhatsAppTransactionResource.php`
**Model:** `WhatsAppCreditTransaction`

**Table columns:**

| Column | Type | Notes |
|---|---|---|
| `created_at` | DateTime | Sortable |
| `type` | Badge | From `WhatsAppCreditTransactionEnum` |
| `credits` | Numeric | Prefixed +/-, colored green (credit) / red (debit) |
| `balance_before` | Numeric | Toggleable |
| `balance_after` | Numeric | Bold |
| `amount` | Money (INR) | Toggleable |
| `description` | Text | Limit 50, tooltip |
| `payment_reference` | Text | Toggleable, hidden by default |
| `package.name` | Text | Toggleable, hidden by default |

**Filters:**
- Transaction type select filter (from `WhatsAppCreditTransactionEnum`)
- Date range filter on `created_at`

**Infolist:** Read-only detail view with 4 sections:
1. Transaction Details (date, type badge)
2. Credit Information (credits +/-, balance before/after)
3. Payment Details (amount, reference, package)
4. Description

**Actions:** View only (read-only resource)

**Scoping:** All queries scoped to `Filament::getTenant()`

---

## SuperAdmin Panel Resources

### WhatsAppAccountResource

**File:** `app/Filament/SuperAdmin/Resources/WhatsAppAccountResource.php`
**Model:** `WhatsAppAccount`

**Navigation:** WhatsApp group, sort 11, badge shows total account count (SWR cached 30m-1h)

**Table columns:**

| Column | Type | Notes |
|---|---|---|
| `gym.name` | Text | Searchable, sortable |
| `business_name` | Text | Searchable, toggleable |
| `twilio_account_sid` | Text | Copyable, limit 20, toggleable |
| `status` | Badge | From `WhatsAppAccountStatusEnum` |
| `verification_status` | Badge | From `WhatsAppAccountVerificationStatusEnum` |
| `phoneNumber.phone_number` | Text | Toggleable |
| `created_at` | DateTime | Toggleable, hidden by default |

**Filters:** Status and verification status select filters

**Actions:**
- View — Detail view
- **Adjust Credits** — Custom action with form:
  - `amount` (numeric, required) — Positive to add, negative to deduct
  - `reason` (textarea, required, max 500)
  - Calls `WhatsAppBillingService::adjustCredits()`

**Infolist:** Read-only view with 3 sections:
1. Account Details (gym, business info, SID, WABA ID, status, verification, dates)
2. Phone Numbers (repeatable with number, display name, status)
3. Templates (repeatable with name, category, status)

**Permissions:** Cannot create or delete accounts

### WhatsAppPackageResource

**File:** `app/Filament/SuperAdmin/Resources/WhatsAppPackageResource.php`
**Model:** `WhatsAppPackage`

**Navigation:** WhatsApp group, sort 10, badge shows active package count (SWR cached 10m-1h)

**Constants:**
- `MARGIN_PERCENTAGE = 0.010` (1%)
- `TWILIO_COST_PER_MESSAGE = 1.53`
- `TWILIO_NUMBER_COST = 136.41`

**Form sections:**

1. **Package Details** — name (unique), message_count (live auto-pricing), description
2. **Pricing** — selling_price (auto-calculated from cost + margin), twilio_number_cost, twilio_msg_cost_per_unit (default ₹0.15), validity_days (default 365)
3. **Display Settings** — sort_order, is_active, is_popular, includes_number (triggers price recalculation)
4. **Features List** — TagsInput for feature descriptions

**Auto-pricing logic:**
```
baseCost = (message_count × twilio_msg_cost_per_unit) + (includes_number ? twilio_number_cost : 0)
margin = message_count × MARGIN_PERCENTAGE
selling_price = baseCost + margin
```

**Table columns:**

| Column | Type | Notes |
|---|---|---|
| `name` | Text | Searchable, bold |
| `message_count` | Numeric | Label "Messages" |
| `selling_price` | Money (INR) | — |
| `your_profit` | Money (INR) | Computed column |
| `margin_percentage` | Numeric | 2 decimals, % suffix |
| `is_popular` | Icon (boolean) | — |
| `is_active` | Toggle | Inline toggle |
| `sort_order` | Numeric | Toggleable, hidden |
| `created_at` | DateTime | Toggleable, hidden |

**Filters:** Active status, popular ternary filters

**Actions:** Edit, Delete (with bulk delete)

### WhatsAppTemplateResource (SuperAdmin)

**File:** `app/Filament/SuperAdmin/Resources/WhatsAppTemplateResource.php`
**Model:** `WhatsAppTemplate`

**Navigation:** WhatsApp group, sort 4, badge shows global template count (SWR cached 30m-1h)

**Query scoping:** Only shows templates where `gym_id IS NULL AND is_default = 1` (global templates)

**Form sections:**

1. **Template Details** — name (regex: `^[a-z][a-z0-9_]*$`, unique), display_name, category (utility/marketing)
2. **Template Body** — body textarea (max 1024, live debounce, character count, variable detection), variable placeholder guide, dynamic variable placeholder fields, WhatsApp-style message preview
3. **Status** — Collapsed, default "approved"

**Variable placeholder fields:** Dynamic fields auto-generated from detected `{{N}}` variables in body. Each has:
- Variable reference (readonly)
- Placeholder name (e.g., "Member Name")
- Example value
- Type selector (text, number, date, currency)

**Table columns:**

| Column | Type | Notes |
|---|---|---|
| `display_name` | Text | Searchable, bold, shows `name` as description |
| `category` | Badge | Colored: success (utility), warning (marketing) |
| `status` | Badge | From `WhatsAppTemplateStatusEnum` |
| `variable_count` | Numeric | Center-aligned |
| `body` | Text | Limit 50, tooltip full body |
| `created_at` | DateTime | Toggleable, hidden |

**Filters:** Status and category select filters

**Actions:**
- **Push to All Gyms** — Confirmation modal, dispatches `PushWhatsAppTemplateToGymJob`
- Edit
- Delete

**Bulk actions:**
- Push Selected to All Gyms — Dispatches `PushWhatsAppTemplateToGymJob` for each selected template
- Delete bulk

---

## Resource Comparison

| Resource / Page | Panel | CRUD | Scoping | Badge Cache |
|---|---|---|---|---|
| MessageActivity | Admin | Read-only page | Tenant | N/A |
| MessageActivityBroadcast | Admin | Read-only drill-down page (shares `page_message_activity`) | Tenant via broadcast run | N/A |
| WhatsAppUsageLogResource | Admin | Disabled legacy resource | Tenant | N/A (disabled) |
| WhatsAppTransactionResource | Admin | Read-only | Tenant | N/A |
| WhatsAppAccountResource | SuperAdmin | View + Adjust Credits | Global | SWR 30m-1h |
| WhatsAppPackageResource | SuperAdmin | Full CRUD | Global | SWR 10m-1h |
| WhatsAppTemplateResource | SuperAdmin | Full CRUD + Push | Global (null gym_id) | SWR 30m-1h |

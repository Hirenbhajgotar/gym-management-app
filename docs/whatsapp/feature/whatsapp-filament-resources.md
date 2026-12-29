---
feature: WhatsApp Filament Resources
status: active
last_updated: 2026-12-27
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

The WhatsApp feature includes Filament Resources and custom pages across both Admin and SuperAdmin panels for managing onboarding/setup wizards, templates, message activity, credit transactions, packages, and accounts. In the Admin panel, the read-only **Message Activity** resource is the primary delivery-history surface: one row per broadcast run with a drill-down to its recipients. The read-only **Other Sends** page keeps usage-log rows that have no matching broadcast recipient visible; the legacy message-log resource remains registered but disabled.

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

### WhatsAppBroadcastActivityResource (Message Activity)

**File:** `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource.php`
**Model:** `WhatsAppBroadcast`
**Policy:** `app/Policies/WhatsAppBroadcastPolicy.php` (`$tableName = 'message_activity'`)
**Pages:** `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource/Pages/ListWhatsAppBroadcastActivities.php` and `ViewWhatsAppBroadcastActivity.php`

Read-only delivery-history resource in the `WhatsApp` navigation group (navigation label **Message Activity**, model labels **Broadcast** / **Broadcasts**, icon `heroicon-o-chat-bubble-left-ellipsis`, navigation sort 7). One row represents one broadcast run, with recipient-level outcomes reached through the dedicated broadcast recipients drill-down page.

**Permissions:**

- `getPermissionSlug()` returns `message_activity`, so the abilities are `view_any_message_activity` and `view_message_activity`.
- Migration `database/migrations/2026_12_27_000000_create_message_activity_resource_permissions.php` creates both permissions (category `communication`) and grants them to tenant role rows for gym owner, manager and receptionist plus the global super-admin role (not trainer).
- `WhatsAppBroadcastPolicy` gates the resource with the same `message_activity` slug: `viewAny` checks `view_any_message_activity`, `view` checks `view_message_activity` plus the gym check, and create/update/delete/delete-any always return `false`. `BaseResource::canAccess()` also passes super admins.

| Role | Access |
|---|---|
| Gym owner | Yes |
| Manager | Yes |
| Receptionist | Yes |
| Trainer | No |

**List page (`ListWhatsAppBroadcastActivities`):**

- Page title is **Message Activity**, matching the navigation label and breadcrumb.
- Query is tenant-scoped (`whatsapp_broadcasts.gym_id` equals the current tenant's gym) and returns one row per broadcast run.
- **Columns:** broadcast run title (searchable, sortable, bold, limited to 40 characters, links to the recipients drill-down page); run status badge (`WhatsAppBroadcastStatusEnum`, sortable); scheduled, started and completed timestamps (sortable, placeholder `—`); targeted count (`target_count`, numeric); sent count (`sent_count`, numeric); failed count (`failed_count`, numeric, danger color when greater than zero); credits used (numeric); skip reason (toggleable, limited to 50 characters with full-message tooltip, warning color, placeholder `—`); and a **Details** column with a **View** link to the resource's View page.
- **Filters:** run status select (`WhatsAppBroadcastStatusEnum`) and a started date range (`from` and `until` on `started_at`).
- **Search:** broadcast run title.
- **Sorting and pagination:** default sort orders by `COALESCE(whatsapp_broadcasts.started_at, whatsapp_broadcasts.created_at)` descending with a secondary `whatsapp_broadcasts.id` descending tie-breaker, so scheduled, skipped and draft runs without a `started_at` stay in date order instead of sinking to the last page; page sizes are 10 (default), 25 and 50.
- **Actions:** no row actions or bulk actions. The only header action is **Other Sends**, linking to the read-only Other Sends page. Create, edit, delete and delete-any are disabled. Empty state reads "No broadcast activity yet".

**View page (`ViewWhatsAppBroadcastActivity`):**

- Read-only infolist for one broadcast run with three sections: **Broadcast run** (title linking to the recipients drill-down, run status, scheduled/started/completed timestamps, skip reason), **Outcome** (targeted, sent, failed, credits used) and **Recipients** (a **View broadcast recipients** link to the drill-down).
- No edit or delete actions. The header action is **Other Sends**, linking to the read-only Other Sends page.

---

### MessageActivityBroadcast Page (Broadcast Recipient Drill-down)

**File:** `app/Filament/Admin/Pages/WhatsApp/MessageActivityBroadcast.php`
**View:** `resources/views/filament/tenant/pages/message-activity-broadcast.blade.php`

Read-only broadcast recipient drill-down reached from the Message Activity resource list (broadcast run title) and view page (title and **View broadcast recipients** link). It is not registered in the navigation. The URL slug is `message-activity/{broadcast}` (relative route name `message-activity.broadcast`), the title is `Broadcast: {title}` (falling back to `Broadcast recipients`), and the **Back to Message Activity** link at the top returns to the resource list page.

**Permission:** Shares the Message Activity resource's read-only `view_message_activity` ability instead of defining a second permission. `defaultRolePermissions()` is empty, and `getPagePermissionSlug()` returns `message_activity` so permission discovery stays anchored to the existing slug (no `page_message_activity_broadcast` permission is created). `canAccess()` allows elevated roles or users with `view_message_activity`, so owners, managers and receptionists pass via the resource permission migration and trainers are denied.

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

**Actions:** None. The page is read-only with no row actions, header actions, bulk actions or manual refresh action.

---

### MessageActivity Page (Other Sends)

**File:** `app/Filament/Admin/Pages/WhatsApp/MessageActivity.php`
**View:** `resources/views/filament/tenant/pages/message-activity.blade.php`

Read-only companion page in the `WhatsApp` navigation group (label and title **Other Sends**, icon `heroicon-o-list-bullet`, navigation sort 7) that is hidden from the sidebar (`$shouldRegisterNavigation = false`). It is reached from the **Other Sends** header action on the Message Activity resource list and view pages; a **Back to Message Activity** link at the top returns to the resource list. Its subheading describes it as a read-only log of non-broadcast WhatsApp sends with no matching broadcast recipient.

**Permission:**

- Permission slug: `page_message_activity` (display name "Message Activity Page", category `communication`).
- Created and granted by migration `database/migrations/2026_12_26_000000_create_message_activity_permissions.php`, which grants tenant role rows for gym owner, manager and receptionist below plus the global super-admin role. Super admins and other elevated roles also pass `BasePage::canAccess()`.

| Role | Access |
|---|---|
| Gym owner | Yes |
| Manager | Yes |
| Receptionist | Yes |
| Trainer | No |

**Data source and tenant scoping:**

- Base query: `whatsapp_usage_logs` rows where `gym_id` is the current tenant's gym (one row per send attempt, per ADR-0022 DEC-001).
- Anti-join to `whatsapp_broadcast_recipients` (alias `recipient`) on `recipient.twilio_message_sid = whatsapp_usage_logs.twilio_message_sid`, restricted to recipients whose broadcast belongs to the current tenant's gym via `WhatsAppBroadcast::tenantScopedIdSubquery($gymId)`, with `WHERE recipient.id IS NULL`.
- `twilio_message_sid` is the provider message id column (Meta message id or Twilio message SID); the join is on the provider message id, not on timestamps or templates.
- Only usage-log rows with no matching tenant broadcast recipient appear. Broadcast-linked rows are owned by the Message Activity resource (no duplicate rows and no broadcast run column on this page), while rows without a provider id and failed rows with no recipient match remain visible. A recipient row from another gym reusing the same provider id cannot hide this gym's row.
- The usage-log columns are selected plus `whatsapp_usage_logs.recipient as member_phone` and a gym-scoped scalar subquery resolving `member_name` from `gym_members` where `gym_members.gym_id` equals the tenant and `gym_members.phone` equals the usage-log recipient. Phone matches are unique per gym; a recipient with no matching current-gym member renders the `—` placeholder, and a member from another gym cannot supply a name.

**Table columns:**

| Column | Notes |
|---|---|
| Member | Gym-scoped member display name resolved by matching the usage-log recipient phone; placeholder `—` when no current-gym member matches; searchable by usage-log recipient or by a current-gym member whose phone matches the usage-log recipient and whose name or email matches the search |
| Phone | Usage-log recipient; copyable; placeholder `—`; searchable |
| Delivery status | Badge from `WhatsAppUsageLogStatusEnum` (`queued`, `sending`, `sent`, `delivered`, `failed`, `undelivered`; a read receipt is recorded as `delivered`) |
| Sent | Sent timestamp, sortable, placeholder `—` |
| Delivered | Delivered timestamp, placeholder `—` |
| Error / failure reason | Error message, limited to 50 characters with full-message tooltip, danger color, placeholder `—` |
| Credits used | Numeric, placeholder `—` |
| Provider message ID | Provider message id (`twilio_message_sid`), copyable, placeholder `—`, searchable |

**Filters and lazy option loading:**

- Delivery status select (`WhatsAppUsageLogStatusEnum`).
- Sent date range (`from` and `until` on `sent_at`).
- Member select (lazy, gym-scoped and bounded): options are not preloaded; search queries are gym-scoped and capped at 25. `getSearchResultsUsing()` queries the current gym's `gym_members` matching name, email or phone with `like`, ordered by name and limited to 25; `getOptionLabelUsing()` performs a single gym-scoped lookup for the selected id; the filter applies a gym-scoped `whereIn('whatsapp_usage_logs.recipient', gym_members.phone subquery)` so an unknown or foreign member id returns zero rows without a separate PHP lookup.
- No broadcast run filter is exposed; broadcast runs live in the Message Activity resource.

**Search:** member (as described above), phone (usage-log recipient) and provider message id.

**Sorting and pagination:** Default sort is most recent send (`whatsapp_usage_logs.sent_at` descending). Page sizes are 10 (default), 25 and 50.

**Actions:** None. The page is diagnostic and read-only: no create, edit, delete, resend, manual refresh-delivery-status action or bulk actions. Delivery state changes only through provider callbacks and the opt-in reconciliation command (ADR-0022 and ADR-0026).

---

### WhatsAppUsageLogResource (Legacy — Disabled)

**File:** `app/Filament/Admin/Resources/WhatsAppUsageLogResource.php`
**Model:** `WhatsAppUsageLog`
**Navigation label:** Message Logs
**Status:** Disabled (`canAccess()` always returns `false`)

This legacy resource stays registered in code but disabled. Because `canAccess()` returns `false`, it is hidden from the WhatsApp navigation and cannot be accessed by any role. Its `defaultRolePermissions()` (manager `view`/`view_any`, receptionist and trainer none) remain in code but cannot grant access while `canAccess()` is false.

Do not re-enable it alongside Message Activity: the Message Activity resource and its Other Sends companion are the delivery-history surfaces. The legacy resource has no create/edit/delete actions; it was view-only with these table columns, filters and tenant scoping:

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
| WhatsAppBroadcastActivityResource | Admin | Read-only List + View resource (`view_any_message_activity` / `view_message_activity`) | Tenant | N/A |
| MessageActivityBroadcast | Admin | Read-only recipients drill-down page (shares `view_message_activity`) | Tenant via broadcast run | N/A |
| MessageActivity (Other Sends) | Admin | Read-only page, hidden from navigation (`page_message_activity`) | Tenant | N/A |
| WhatsAppUsageLogResource | Admin | Disabled legacy resource | Tenant | N/A (disabled) |
| WhatsAppTransactionResource | Admin | Read-only | Tenant | N/A |
| WhatsAppAccountResource | SuperAdmin | View + Adjust Credits | Global | SWR 30m-1h |
| WhatsAppPackageResource | SuperAdmin | Full CRUD | Global | SWR 10m-1h |
| WhatsAppTemplateResource | SuperAdmin | Full CRUD + Push | Global (null gym_id) | SWR 30m-1h |

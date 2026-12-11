# Broadcast Page UX Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the WhatsApp Broadcast page a clear, safe composer: mode-based recipient selection (filter / single member), removable recipients with sticky exclusions, a searchable recipient modal, a richer template picker + live preview, and a "Broadcast" page title/nav.

**Architecture:** Keep the existing Filament page and custom form components; evolve them rather than introducing a new wizard or Livewire component. `BroadcastMemberQuery` becomes the single source of recipient selection (multi-value filters, single-member mode, exclusions, eligibility gate). The page holds mode/exclusion state, renders its existing table inside an action modal, and passes typed template variables into the live preview.

**Tech Stack:** Laravel 12, PHP 8.2, Filament v3, Livewire 3, PHPUnit 11, Tailwind v4, Pint, Larastan.

**Spec:** Approved in-conversation design round, 2026-12-07 (incremental approach A). Domain vocabulary: `GLOSSARY.md` terms **Audience filter** and **Recipient**.

## Global Constraints

- **No commits, merges or pushes.** Leave every change in the working tree for the user's manual review.
- Progress/status replies in Hinglish.
- Filament v3 APIs/namespaces only (`Filament\Forms\Components\*`, `Filament\Tables\Actions\Action`), not v4 patterns.
- PHP: `declare(strict_types=1);`, explicit return types, constructor property promotion, 4 spaces, single quotes, PHPDoc array shapes. Run Pint with `--dirty`.
- Test DB safety: never run `migrate:fresh`/`db:seed` without `--env=testing`; prefer composer scripts (phpunit.xml forces `gym_app_test`).
- Always apply `whatsappMarketingAllowed()` + non-empty phone to every recipient path; the orchestrator re-applies it at send time, so counts must match.
- Permission slug stays `page_broadcast` (derived from class name); only `$title`/`$navigationLabel` change. Keep navigation group `WhatsApp` and the paper-airplane icon.
- No emoji as structural icons (ui-ux-pro-max); use `x-filament::icon` heroicons. Keep visible focus rings on interactive controls.
- Page changes require `tests/Feature/PageScanSmokeTest.php` as the **last** verification step.
- After code changes, run `graphify update .`; `graphify-out/` is gitignored and must never be staged.

## Review Focus

- **Opted-out / phone-less member in single-member mode:** must never become a recipient — `WhatsAppBroadcastMemberQueryTest::it_always_requires_marketing_opt_in_and_phone`.
- **Removed recipient reappearing after filter recalculation:** exclusions are sticky — `WhatsAppBroadcastAudienceTest::it_keeps_exclusions_when_filters_are_reapplied`.
- **Hidden state after mode switch:** switching filter↔member must clear selection, exclusions and errors — `WhatsAppBroadcastAudienceTest::it_switches_modes_with_clean_reset`.
- **Zero recipients:** Send is disabled and no dispatch occurs, with guidance shown — `WhatsAppBroadcastAudienceTest::it_does_not_dispatch_when_every_recipient_is_removed`.
- **Typed template variables:** preview reflects them and invalid values are flagged before send — `WhatsAppBroadcastAudienceTest::it_shows_typed_variables_in_live_preview`.

---

### Task 1: Audience query — multi-select, single member, exclusions

**Files:**
- Modify: `app/Services/WhatsApp/BroadcastMemberQuery.php:16`
- Create: `tests/Feature/WhatsAppBroadcastMemberQueryTest.php`

**Interfaces:**
- Consumes: `GymMember::whatsappMarketingAllowed()` scope (`app/Models/GymMember.php:668`).
- Produces: `BroadcastMemberQuery::build(int $gymId, array $filters, array $excludedMemberIds = []): Builder`. Filter keys: `plans`, `trainers` (int or int[]), `membership_type`, `payment_status` (string or string[]), `member_id` (int). Multiple values are OR inside one key; different keys are AND. Exclusions apply as `whereNotIn('id', ...)`. Eligibility and phone guards always apply.

- [ ] **Step 1: Write failing tests** in `tests/Feature/WhatsAppBroadcastMemberQueryTest.php` (use `WhatsAppSetupTestCase` or a tenant-aware base; `GymMember::factory()` with `gym_id`, `membership_start`, `membership_end`, `allow_whatsapp_marketing`, `is_archived`, `phone`, plus distinct `gym_membership_plan_id`, `trainer_id`, `payment_status`):
  - `it_applies_multiple_values_with_or_in_a_field_and_and_across_fields`: two plans selected returns members from both; plan + trainer together returns only the intersection; a scalar value still works for backward compatibility.
  - `it_excludes_removed_member_ids_from_the_query`: passing `$excluded` removes exactly those IDs.
  - `it_returns_only_the_selected_member_in_single_mode`: `['member_id' => $id]` returns one member even when others match filter-like fields.
  - `it_always_requires_marketing_opt_in_and_phone`: opted-out member and phone-less member are absent, including under `member_id`.
- [ ] **Step 2: Run tests** — `docker-compose exec -T app php artisan test --compact tests/Feature/WhatsAppBroadcastMemberQueryTest.php`; expected FAIL (unknown third argument / no multi-value handling).
- [ ] **Step 3: Implement `build()`** — normalize each filter with `Illuminate\Support\Arr::wrap()`, use `whereIn()` for `plans`/`trainers`/`membership_type`/`payment_status`, `where('id', $memberId)` for `member_id`, `whereNotIn('id', $excludedMemberIds)` when non-empty; keep `whatsappMarketingAllowed()`, gym scope and phone guards first. Maintain `membershipActive()`/`membershipExpired()` behavior for `membership_type` values `active`/`inactive`.
- [ ] **Step 4: Run tests again**; expected PASS (4 tests).
- [ ] **Step 5: Leave changes uncommitted.**

### Task 2: Page state — modes, sticky exclusions, recomputed count

**Files:**
- Modify: `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` (state block, `initializeForm()`, `applyFilters()`, `clearFilters()`, new methods below, `form()` callbacks)
- Modify: `tests/Feature/WhatsAppBroadcastValidationTest.php` (new defaults; keep all existing assertions green)
- Modify: `tests/Feature/WhatsAppBroadcastAudienceTest.php` (create)

**Interfaces:**
- Consumes: Task 1 `BroadcastMemberQuery::build(int $gymId, array $filters, array $excludedMemberIds = []): Builder`.
- Produces on `Broadcast`: `switchMode(string $mode): void` (`filter`|`member`), `excludeMember(int $memberId): void`, `restoreMember(int $memberId): void`, `private getRecipientQuery(): Builder`, `getExcludedMembers(): Collection`, public `$excludedMemberIds`, `$targetCount`, `$selectedMemberIds`, form state `data.broadcast_mode` and `data.selected_member_id`. Validation error key stays `data.filters.plans` in filter mode and `data.selected_member_id` in member mode.

- [ ] **Step 1: Write failing page tests** in `tests/Feature/WhatsAppBroadcastAudienceTest.php` (copy tenant setup from `WhatsAppBroadcastValidationTest::setUp()`):
  - `it_switches_modes_with_clean_reset`: apply a filter matching 2 members, switch to `member`, assert `targetCount === 0`, `selectedMemberIds === []`, `excludedMemberIds === []`; switch back, assert the same clean state.
  - `it_keeps_exclusions_when_filters_are_reapplied`: filter matches 2, `excludeMember($a)`, call `applyFilters()`, assert `$a` absent from `selectedMemberIds` and `targetCount === 1`.
  - `it_removes_and_restores_a_recipient`: `excludeMember` then `restoreMember` updates count and `excludedMemberIds` both ways.
  - `it_does_not_dispatch_when_every_recipient_is_removed`: exclude all recipients, `call('sendBroadcast')`, assert no notification "Broadcast Started!" and a validation error present.
  - `it_applies_single_member_mode`: `fillForm(['broadcast_mode' => 'member', 'selected_member_id' => $member->id])`, `call('applyFilters')`, assert `targetCount === 1` and `selectedMemberIds === [$member->id]`.
- [ ] **Step 2: Run tests** — `docker-compose exec -T app php artisan test --compact tests/Feature/WhatsAppBroadcastAudienceTest.php`; expected FAIL (methods/state missing).
- [ ] **Step 3: Implement state and methods** in `Broadcast.php`: add form fields `Radio::make('broadcast_mode')` (options `Audience filter`/`Single member`, `live()`, `afterStateUpdated` → `switchMode`) and a searchable `Select::make('selected_member_id')` with `visible(fn (Get $get) => $get('broadcast_mode') === 'member')`, options restricted to `GymMember::query()->whatsappMarketingAllowed()->whereNotNull('phone')...` options; `switchMode()` clears recipients/exclusions/errors; `applyFilters()` branches on mode and calls `getRecipientQuery()`; `excludeMember()`/`restoreMember()` mutate `$excludedMemberIds` then recompute via `applyFilters()`-equivalent without re-validating mode errors; `clearFilters()` also clears exclusions but keeps current mode; summary stat card uses `count($this->selectedMemberIds)` as today plus an excluded count when non-zero. Keep `data.filters` arrays/string compatible with `Arr::wrap()`.
- [ ] **Step 4: Run the new audience tests and the existing validation test**; both expected PASS (run them as two batched commands).
- [ ] **Step 5: Leave changes uncommitted.**

### Task 3: Recipient modal with searchable table and Restore

**Files:**
- Modify: `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` (`table()`, new `viewRecipients` action)
- Create: `resources/views/filament/tenant/pages/broadcast-recipients.blade.php`
- Modify: `tests/Feature/WhatsAppBroadcastAudienceTest.php`

**Interfaces:**
- Consumes: Task 2 `getRecipientQuery()`, `getExcludedMembers()`, `excludeMember(int)`, `restoreMember(int)`, `targetCount`.
- Produces: page action `viewRecipients` with `modalContent()` view; table row action `removeRecipient` calling `excludeMember(int)`.

- [ ] **Step 1: Write failing tests** appended to `WhatsAppBroadcastAudienceTest.php`:
  - `it_shows_the_recipient_modal_with_total_count`: 2 matching members, `mountAction('viewRecipients')`, `assertSee('Total recipients: 2')` and both names.
  - `it_removes_a_recipient_from_the_table`: after applying a filter, `callTableAction('removeRecipient', $member)`, assert member absent from `selectedMemberIds` and `excludedMemberIds` contains it.
  - `it_restores_an_excluded_recipient`: `excludeMember($member)` then `call('restoreMember', $member->id)`, assert it is back in `selectedMemberIds`.
- [ ] **Step 2: Run tests**; expected FAIL (action/table action missing).
- [ ] **Step 3: Implement** — `table()` uses `->query($this->getRecipientQuery())`, `->defaultPaginationPageOption(10)`, `->searchable()` behavior on existing name/email/phone columns, and `Actions\Action::make('removeRecipient')` (icon `heroicon-o-x-mark`, color `danger`) calling `excludeMember($record->id)`. Add `Actions::make([Action::make('viewRecipients')->button()->icon('heroicon-o-list-bullet')->modalHeading('Recipients')->modalWidth('lg')->modalSubmitAction(false)->modalCancelActionLabel('Close')->modalContent(fn () => view('filament.tenant.pages.broadcast-recipients', ['page' => $this]))])` beside the summary card. Blade renders `Total recipients: {{ $this->targetCount }}`, `{{ $this->table }}`, and an `Excluded (N)` section where each row has a `wire:click="restoreMember({{ $id }})"` link with visible focus styling; empty state guides the user to adjust filters.
- [ ] **Step 4: Run the three tests**; expected PASS.
- [ ] **Step 5: Leave changes uncommitted.**

### Task 4: Template picker grid + live variable preview

**Files:**
- Modify: `app/Forms/Components/TemplatePicker.php` (remove carousel-only `itemsPerPage()`/`getVisibleItems()`)
- Modify: `resources/views/forms/components/template-picker.blade.php` (grid, search, richer cards)
- Modify: `resources/views/forms/components/template-preview.blade.php` (variable mapping chips, validation badge, empty state)
- Modify: `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` (picker config, `sampleContext`, `live()` variable inputs)
- Modify: `tests/Feature/WhatsAppBroadcastAudienceTest.php`

**Interfaces:**
- Consumes: `TemplatePreview::sampleContext(array|Closure $context)` (`app/Forms/Components/TemplatePreview.php:54`), preview data keys `variable_mappings`, `is_valid_variables`, `category_label`, `status_label`.
- Produces: `TemplatePicker::searchable()` actually honored by its Blade view; `Broadcast::data.variables` live-updates the preview.

- [ ] **Step 1: Write failing tests** appended to `WhatsAppBroadcastAudienceTest.php`:
  - `it_shows_typed_variables_in_live_preview`: create a template with a custom `{{1}}` variable, fill `template_id` and `variables.1`, assert the page sees the typed value (via `mountAction`/`assertSee` on rendered component or a direct `TemplatePreview` field-data assertion).
  - `it_renders_searchable_template_cards`: `Livewire::test(Broadcast::class)->assertSee('Search templates')` and sees the approved template's display name/category label.
- [ ] **Step 2: Run tests**; expected FAIL (no search UI / no sample context wiring).
- [ ] **Step 3: Implement** — picker Blade: replace carousel with `grid grid-cols-1 md:grid-cols-2 gap-4`, add an Alpine-backed search input shown when `isSearchable()` (filter cards by title/body, show "No templates match your search" empty state), per-card category badge, variable count, body snippet, `aria-pressed` + `focus-visible:ring-2` on a `<button type="button">` card. Remove now-dead carousel API from `TemplatePicker.php`. Preview Blade: show category/status badges, variable mapping chips with resolved/example values, a validation badge from `is_valid_variables`, and a helpful empty state; keep the WhatsApp bubble. In `Broadcast.php`, remove `->itemsPerPage(2)`, add `->searchable()`, pass `->sampleContext(fn () => $this->data['variables'] ?? [])`, and add `->live()` to generated variable `TextInput`s.
- [ ] **Step 4: Run the two tests plus `WhatsAppBroadcastValidationTest.php`**; expected PASS.
- [ ] **Step 5: Leave changes uncommitted.**

### Task 5: Safety pack + Broadcast title/nav

**Files:**
- Modify: `app/Filament/Admin/Pages/WhatsApp/Broadcast.php`
- Modify: `tests/Feature/WhatsAppBroadcastValidationTest.php`

**Interfaces:**
- Consumes: Task 2 `targetCount`, `excludedMemberIds`, `getExcludedMembers()`; Task 4 template state.
- Produces: `Broadcast::getBroadcastSummary(): string` used by the confirmation modal description.

- [ ] **Step 1: Write failing tests** in `WhatsAppBroadcastValidationTest.php`:
  - `it_uses_broadcast_title_and_navigation_label`: `assertSame('Broadcast', Broadcast::getNavigationLabel())` and `Livewire::test(Broadcast::class)->assertSee('Broadcast')` for the rendered page heading (`getTitle()` is an instance method).
  - `it_confirmation_modal_shows_full_summary`: with template + 1 recipient + exclusions, `mountAction('sendBroadcastAction')`, assertSee the template display name, `1 recipient`, and the schedule label; do not call the action.
- [ ] **Step 2: Run tests**; expected FAIL.
- [ ] **Step 3: Implement** — `$navigationLabel = 'Broadcast'`, `$title = 'Broadcast'`; add `getBroadcastSummary(): string` composing count, template display name/category, schedule (`Send now` or formatted `scheduled_at`), cost/credits helper (reuse the existing self-managed logic), and excluded count; set `sendBroadcastAction` `->disabled(fn () => $this->targetCount === 0 || blank($this->data['template_id']))`, `->modalHeading('Confirm Broadcast Dispatch')`, `->modalDescription(fn () => $this->getBroadcastSummary())`. Replace the quota `⏱` emoji with `x-filament::icon icon="heroicon-o-clock"` and keep dark-mode classes. Keep `sendBroadcast()`'s existing error keys and notifications so current tests stay green.
- [ ] **Step 4: Run the validation and audience tests together**; expected PASS.
- [ ] **Step 5: Leave changes uncommitted.**

### Task 6: Verification (no code changes)

- [ ] **Step 1:** `docker-compose exec -T app vendor/bin/pint --dirty --format agent` — expect no diffs after it runs.
- [ ] **Step 2:** `docker-compose exec -T app composer check` — expect success (Pint, PHPStan configs, guardrails).
- [ ] **Step 3 (batch 1):** `docker-compose exec -T app php artisan test --compact tests/Feature/WhatsAppBroadcastMemberQueryTest.php tests/Feature/WhatsAppBroadcastAudienceTest.php`
- [ ] **Step 4 (batch 2):** `docker-compose exec -T app php artisan test --compact tests/Feature/WhatsAppBroadcastValidationTest.php tests/Feature/WhatsAppBroadcastOrchestratorTest.php tests/Feature/WhatsAppBroadcastIntegrationTest.php`
- [ ] **Step 5 (last):** `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php` — must pass; if a parameterized route was added, classify it in the test's map (this change adds no route).
- [ ] **Step 6:** `graphify update .` — keep `graphify-out/` untracked.
- [ ] **Step 7:** `git status --short` — confirm changes are present and nothing is committed.

## Self-Review

- Every spec item maps to a task: title/nav → Task 5; modes + multi-select + single member → Tasks 1–2; count + modal list + remove/restore → Tasks 2–3; template picker/preview → Task 4; safety pack → Task 5.
- All five Review Focus inputs have a named test in their owning task.
- No commit steps, matching the user's manual-review preference.
- Test commands use the safe test database path and run in batches.
- PageScanSmokeTest is the final verification step per `AGENTS.md`.

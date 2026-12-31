# WABA Verification Notification & Oscillation Fix Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Filter `verification_status` notifications to actionable Meta verdicts with a 6-hour per-gym/status anti-flap cooldown, clean up literal markdown in Filament database notifications, fix unconditional `verified_at` stamping on manual connect, and log the exact writer source + raw Meta value on accepted verification changes.

**Architecture:** Keep ADR-0026's verification ownership unchanged (Meta's `business_verification_status` and `PARTNER_CLIENT_CERTIFICATION_STATUS_UPDATE` webhook remain the sole writers). Narrow notification emission in `WhatsAppStateChangeDiff`, gate duplicate verification alerts in `NotifyWhatsAppAccountStateChanges` using Laravel's `Cache::add()`, format database notification bodies as plain text in `WhatsAppAccountStateChangedNotification`, guard `verified_at` in `MetaWabaService::persistWabaConnection()`, and add masked structured logs in `SyncWabaStatus` and `MetaAccountStateIngestion`.

**Tech Stack:** PHP 8.2, Laravel 12, Filament v3, PHPUnit 11, Laravel Cache.

**Spec:** [2026-12-30-waba-verification-notification-design.md](file:///c:/xampp/htdocs/projects/gym-app/docs/superpowers/specs/2026-12-30-waba-verification-notification-design.md)

## Global Constraints

- PHP 8.2, Laravel 12, `declare(strict_types=1);`, explicit return types, constructor property promotion.
- No database migrations, no new columns, no new dependencies.
- Keep all non-`verification_status` account-state notifications (`status`, `waba_name`, `business_name`, `business_email`, `business_description`, `provider_messaging_limit_tier`, `friendly_name`, `quality_rating`) unchanged.
- Do not reintroduce auto-verification in phone registration or welcome-credit flows.
- Run PHPUnit tests inside Docker (`docker-compose exec -T app composer test:focus -- ...`); run `composer check` before completion.
- Leave changes in the working tree; do not commit, merge, or push without explicit user approval.

## Review Focus

- `verification_status` moves from `NOT_VERIFIED` to `IN_REVIEW` or `PENDING` alongside another change (e.g. `waba_name` update) — the `verification_status` entry must be dropped while the `waba_name` change still notifies.
- Two `VERIFIED` transitions for the same gym within 6 hours (e.g. `VERIFIED → NOT_VERIFIED → VERIFIED`) — the first `VERIFIED` notifies, the first `NOT_VERIFIED` notifies (different target status), and the second `VERIFIED` is suppressed.
- `NotifyWhatsAppAccountStateChanges` receives a suppressed verification change **plus** a non-verification change in the same dispatch — the non-verification change must still be sent without the suppressed verification line.
- `MetaWabaService::persistWabaConnection()` called with `business_verification_status` missing/`null`/`NOT_VERIFIED` — `verified_at` must remain `null` (not `now()`).
- Existing tests asserting `**WABA verification:**` in the Filament notification drawer must be checked/updated if they assert raw markdown instead of plain text.

## File Structure

- Modify: `app/Services/WhatsApp/WhatsAppStateChangeDiff.php` — expose `VERIFICATION_LABEL = 'WABA verification'` and filter `verification_status` diffs to actionable backed-string target statuses (`VERIFIED`, `NOT_VERIFIED`, `REJECTED`, `EXPIRED`, `FAILED`).
- Modify: `app/Jobs/NotifyWhatsAppAccountStateChanges.php` — add 6-hour cache-backed cooldown per `(gym_id, target_status)` for `WhatsAppStateChangeDiff::VERIFICATION_LABEL` entries only.
- Modify: `app/Notifications/WhatsAppAccountStateChangedNotification.php` — plain text `Label: prev → curr` in `toDatabase()`; keep markdown `**Label:** prev → curr` in `toMail()`.
- Modify: `app/Services/Meta/MetaWabaService.php` — explicitly set `verified_at` to `now()` when `VERIFIED` and `null` otherwise in `persistWabaConnection()`.
- Modify: `app/Jobs/SyncWabaStatus.php` — import `WhatsAppSanitizer` and log `source: 'sync_waba_status'`, raw `business_verification_status`, previous/current values, and masked WABA ID **after** `$account->update($attributes)` succeeds.
- Modify: `app/Services/WhatsApp/MetaAccountStateIngestion.php` — log `source: 'webhook'`, raw Meta value, previous/current values, and masked WABA ID **after** `DB::transaction(...)` succeeds.
- Test: `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php` — cover transition filtering, anti-flap cooldown, mixed changes, plain-text DB body, mail markdown, and source logging.
- Test: `tests/Feature/Services/MetaWabaServiceTest.php` — cover `verified_at` set to `now()` when `VERIFIED` and `null` when non-`VERIFIED` (including reconnect).

---

### Task 1: Actionable `verification_status` diff filtering

**Files:**
- Modify: `app/Services/WhatsApp/WhatsAppStateChangeDiff.php`
- Test: `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`

**Interfaces:**
- Produces: `WhatsAppStateChangeDiff::VERIFICATION_LABEL = 'WABA verification'` and `WhatsAppStateChangeDiff::forAccount(Model $account): array` returning `list<array{label: string, previous: string, current: string}>` where `verification_status` changes are emitted only when the new backed string value is in `[VERIFIED->value, NOT_VERIFIED->value, REJECTED->value, EXPIRED->value, FAILED->value]`.

- [ ] **Step 1: Write failing tests in `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`**
  - Add `#[DataProvider('actionableVerificationStatuses')]` test verifying `VERIFIED`, `NOT_VERIFIED`, `REJECTED`, `EXPIRED`, `FAILED` emit a `WABA verification` diff entry.
  - Add test verifying `PENDING` and `IN_REVIEW` produce `[]` for `verification_status`, while a simultaneous `waba_name` change on the same model still emits the `Account information` entry.
- [ ] **Step 2: Run focused tests to confirm failure**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: `PENDING`/`IN_REVIEW` test fails because those transitions currently emit diffs.
- [ ] **Step 3: Update `WhatsAppStateChangeDiff`**
  - Add `public const VERIFICATION_LABEL = 'WABA verification';` and use it in `ACCOUNT_FIELDS['verification_status']['label']`.
  - Add private constant `ACTIONABLE_VERIFICATION_STATUSES` containing the 5 backed `->value` strings (`VERIFIED`, `NOT_VERIFIED`, `REJECTED`, `EXPIRED`, `FAILED`).
  - Inside `changes()`, when `$field === 'verification_status'` and `! in_array($current, self::ACTIONABLE_VERIFICATION_STATUSES, true)`, `continue;`.
- [ ] **Step 4: Run focused tests to confirm pass**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: PASS.

---

### Task 2: 6-hour per-gym/status anti-flap cooldown

**Files:**
- Modify: `app/Jobs/NotifyWhatsAppAccountStateChanges.php`
- Test: `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`

**Interfaces:**
- Consumes: `$changes` array shape from `WhatsAppStateChangeDiff::forAccount()` (`array{label: string, previous: string, current: string}`).
- Produces: `NotifyWhatsAppAccountStateChanges::handle(): void` suppressing duplicate `WABA verification` entries for the same `gymId` + `current` status within `21600` seconds (6 hours) using `Cache::add("whatsapp:state_notify:{$gymId}:verification:{$slug}", true, now()->addHours(6))`.

- [ ] **Step 1: Write failing tests in `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`**
  - Verify `NOT_VERIFIED → VERIFIED` notifies once, `VERIFIED → NOT_VERIFIED` notifies once (different target status), and a second `NOT_VERIFIED → VERIFIED` within 6 hours is suppressed.
  - Verify after traveling `+6 hours 1 minute` (`$this->travel(361)->minutes()`), a new `NOT_VERIFIED → VERIFIED` notifies again.
  - Verify a mixed dispatch containing a suppressed `WABA verification` change plus an `Account information` change still sends the `Account information` change without the suppressed verification change.
- [ ] **Step 2: Run focused tests to confirm failure**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: duplicate `VERIFIED` within 6 hours still sends.
- [ ] **Step 3: Implement `filterRateLimitedChanges()` in `NotifyWhatsAppAccountStateChanges`**
  - Normalize the key slug with `Str::slug($change['current'], '_')`.
  - Apply `Cache::add(...)` only when `$change['label'] === WhatsAppStateChangeDiff::VERIFICATION_LABEL`.
  - If all changes are filtered out, return early without sending mail or database notifications.
- [ ] **Step 4: Run focused tests to confirm pass** (each cooldown scenario in its own test method or with cache flushed)
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: PASS.

---

### Task 3: Clean plain-text database notification body

**Files:**
- Modify: `app/Notifications/WhatsAppAccountStateChangedNotification.php`
- Test: `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`

**Interfaces:**
- Produces: `toDatabase()` returns `"{$change['label']}: {$change['previous']} → {$change['current']}"` (no `**`), while `toMail()` continues returning `"**{$change['label']}:** {$change['previous']} → {$change['current']}"`.

- [ ] **Step 1: Write failing test in `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`**
  - Assert `toDatabase()` body contains `WABA verification: Not Verified → Verified` and does **not** contain `**`.
  - Assert `toMail()` intro lines contain `**WABA verification:** Not Verified → Verified`.
- [ ] **Step 2: Run focused tests to confirm failure**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: `toDatabase()` assertion fails due to `**`.
- [ ] **Step 3: Update `WhatsAppAccountStateChangedNotification::describe()`**
  - Add `bool $markdown = true` parameter (or separate `describePlain()`): `toMail()` uses bold markdown; `toDatabase()` uses plain text.
- [ ] **Step 4: Run focused tests to confirm pass**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: PASS.

---

### Task 4: Accurate `verified_at` on manual WABA connection

**Files:**
- Modify: `app/Services/Meta/MetaWabaService.php` (`persistWabaConnection()`)
- Test: `tests/Feature/Services/MetaWabaServiceTest.php`

**Interfaces:**
- Produces: `persistWabaConnection()` sets `$accountAttributes['verified_at'] = $mappedVerificationStatus === WhatsAppAccountVerificationStatusEnum::VERIFIED ? now() : null;` so non-verified connects and reconnects never leave a stale `verified_at`.

- [ ] **Step 1: Add tests in `tests/Feature/Services/MetaWabaServiceTest.php`**
  - When Meta returns `business_verification_status => 'NOT_VERIFIED'` (or omits it), `verified_at` is `null` (including when reconnecting a previously `VERIFIED` account with a non-null `verified_at`).
  - When Meta returns `business_verification_status => 'VERIFIED'`, `verified_at` is non-null.
- [ ] **Step 2: Run focused test to confirm failure**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Services/MetaWabaServiceTest.php`
  - Expected: `NOT_VERIFIED` case fails because `verified_at` is unconditionally set to `now()`.
- [ ] **Step 3: Update `persistWabaConnection()` in `app/Services/Meta/MetaWabaService.php`**
  - Extract `$mappedVerificationStatus = $this->mapBusinessVerificationStatus($verificationResult['business_verification_status'] ?? null);`.
  - Always set `'verified_at' => $mappedVerificationStatus === WhatsAppAccountVerificationStatusEnum::VERIFIED ? now() : null`.
- [ ] **Step 4: Run focused test to confirm pass**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Services/MetaWabaServiceTest.php`
  - Expected: PASS.

---

### Task 5: Source logging on accepted `verification_status` writes

**Files:**
- Modify: `app/Jobs/SyncWabaStatus.php`
- Modify: `app/Services/WhatsApp/MetaAccountStateIngestion.php`
- Test: `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`

**Interfaces:**
- Produces: `Log::info('WhatsApp verification status changed', [...])` with keys `source` (`'sync_waba_status'` or `'webhook'`), `account_id`, `waba_id` (masked via `WhatsAppSanitizer::maskMessageId()`), `previous`, `current`, and `raw_meta_status`.

- [ ] **Step 1: Write failing tests in `tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`**
  - Using `Log::spy()`, verify `SyncWabaStatus` logs `source => 'sync_waba_status'` with `raw_meta_status`, `previous`, and `current` when `verification_status` changes (and does **not** log when unchanged).
  - Verify `MetaAccountStateIngestion` logs `source => 'webhook'` with `raw_meta_status`, `previous`, and `current` when `verification_status` changes.
- [ ] **Step 2: Run focused tests to confirm failure**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: log spy assertions fail.
- [ ] **Step 3: Add masked `Log::info` calls after persistence succeeds**
  - In `SyncWabaStatus::handle()`: import `App\Helpers\WhatsAppSanitizer`, capture `$verificationChanged = isset($attributes['verification_status']) && $currentVerificationStatus !== $mappedVerificationStatus->value;` before `$account->update($attributes)`, and emit `Log::info('WhatsApp verification status changed', ...)` **after** the update succeeds.
  - In `MetaAccountStateIngestion::applyToModel()`: emit `Log::info('WhatsApp verification status changed', ...)` **after** `DB::transaction(...)` succeeds when `$kind === WhatsAppAccountStateChangeKindEnum::VERIFICATION` and `$currentValue !== $newValue`.
- [ ] **Step 4: Run focused tests to confirm pass**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: PASS.

---

### Task 6: Verification & Production Ops Check

- [ ] **Step 1: Run Pint + static analysis + guardrails**
  - Run: `vendor/bin/pint --dirty --format agent`
  - Run: `composer check`
  - Expected: exit code 0 with zero errors.
- [ ] **Step 2: Run all affected WhatsApp notification/service tests**
  - Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Notifications/WhatsAppAccountStateNotificationTest.php`
  - Expected: PASS.
- [ ] **Step 3: Note production ops verification for `fluxfitness.in`**
  - After deploy, restart queue workers and reset OPcache (`bash scripts/opcache-reset.sh` or production equivalent).
  - Check `laravel.log` for `WhatsApp verification status changed` / `WABA status synced successfully` entries on Max's Gym to confirm whether the earlier `16 hours ago` flip came from stale worker bytecode or Meta returning alternating values.
- [ ] **Step 4: Leave changes in the working tree**
  - Do not commit, merge, or push until the user explicitly authorizes it.

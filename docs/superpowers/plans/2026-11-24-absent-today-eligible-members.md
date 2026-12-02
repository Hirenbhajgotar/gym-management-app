# Absent Today — Eligible Members Only Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the "Absent Today" stat count only eligible members with no check-in today, instead of every gym member in the tenant.

**Architecture:** Put the gym-access predicate on `GymMember` as a reusable local query scope, add an overridable eligibility-filter hook to the shared `BaseAttendanceStats` widget, and extend `AttendanceService::getUserTypeStatsForToday()` with an optional filter plus a check-in definition based on `status` rather than `check_in_result` (manual check-ins leave that column null). The trainer widget inherits the null filter and is unchanged.

**Tech Stack:** Laravel 12, PHP 8.2, Filament 3, PHPUnit 11, MySQL test database `gym_app_test`.

**Spec:** Approved short design from the 2026-11-24 brainstorming conversation (Approach A, base-widget hook). Kept in the conversation rather than a separate spec file, per the repo rule on documentation files.

## Global Constraints

- `declare(strict_types=1);` in every PHP file; explicit return types; PHPDoc for array shapes and callable signatures.
- Filament v3 APIs only (`Filament\Widgets\StatsOverviewWidget\Stat::getValue()`). No new composer dependencies.
- Eligibility predicate, copied verbatim from the approved design: not archived, `membership_end` non-null and `>= today()`, `payment_status` in `PaymentStatus::COMPLETED / PaymentStatus::PARTIAL`, and `notFrozen()`.
- A real check-in is a row dated today with `status` `AttendanceStatus::Present` or `AttendanceStatus::Completed`. Do **not** use `check_in_result`: biometric denial-audit rows set it, while manual Filament check-ins leave it null.
- "Active Today" and "Completed Today" cards keep their current definitions; only `absent_count` changes.
- Tenant isolation: both the candidate-entity query and the attendance query keep `gym_id = $gymId`.
- Feature tests use `Tests\Concerns\ReusesMigratedTestDatabase`; freeze time with `Date::setTestNow('2026-11-24 12:00:00')` (`TestCase::tearDown()` resets it).
- Tests target `gym_app_test` only. Use `composer test` / `docker-compose exec -T app php artisan test --compact ...`; never run bare `migrate:fresh`.
- End of work: run `docker-compose exec -T app vendor/bin/pint --dirty --format agent` and `graphify update .`.
- **Do not commit.** AGENTS.md requires explicit authorization before any commit; leave all changes in the working tree.

## Review Focus

- Member with `membership_end = null` (the factory default) — must be ineligible, not absent. Pinned in Task 1 Step 1.
- Archived member with a live membership, and frozen member whose `frozen_until` has passed — archived excluded, expired-frozen included. Pinned in Task 1 Step 1.
- Biometric denial-audit row (`status = Absent`, `check_in_time` today) — must not clear a member's absence. Pinned in Task 2 Step 1.
- Manual check-in with null `check_in_result` and `status = Present` — must count as checked in. Pinned in Task 2 Step 1.
- Trainer widget must keep all trainers as absent candidates; no member eligibility filter leaks into it. Pinned in Task 3 Step 1.

---

### Task 1: Add the `GymMember::eligibleForAttendance()` scope

**Files:**
- Modify: `app/Models/GymMember.php:516-536` (scopes section, next to `membershipActive()` / `notFrozen()`)
- Test: `tests/Feature/GymMemberEligibleForAttendanceScopeTest.php` (create)

**Interfaces:**
- Consumes: `App\Enums\PaymentStatus` (already imported in `GymMember.php`), existing `#[Scope] notFrozen()`.
- Produces: `GymMember::eligibleForAttendance()` local scope, callable as `$query->eligibleForAttendance()` on an Eloquent builder.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/GymMemberEligibleForAttendanceScopeTest.php` extending `Tests\TestCase`, using `Tests\Concerns\ReusesMigratedTestDatabase`. In `setUp()`, call `parent::setUp()`, `Date::setTestNow('2026-11-24 12:00:00')`, and create one `Gym::factory()->create()`. Write one test `test_only_members_eligible_for_attendance_are_returned()` that creates members with explicit attributes and asserts the exact `id`s returned by `GymMember::query()->where('gym_id', $gym->id)->eligibleForAttendance()->pluck('id')`:

- eligible: `membership_end => now()->addMonth()`, `payment_status => PaymentStatus::COMPLETED` — expected in result.
- partial payment: same membership, `payment_status => PaymentStatus::PARTIAL` — expected in result.
- expired: `membership_end => now()->subDay()`, `payment_status => PaymentStatus::COMPLETED` — not in result.
- no membership: `membership_end => null`, `payment_status => PaymentStatus::COMPLETED` — not in result.
- pending payment: live membership, `payment_status => PaymentStatus::PENDING` — not in result.
- archived: live membership, completed payment, `GymMember::factory()->archived()` — not in result.
- frozen with expired window: live membership, completed payment, `is_frozen => true`, `frozen_until => now()->subDay()` — expected in result.

- [ ] **Step 2: Run test to verify it fails**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/GymMemberEligibleForAttendanceScopeTest.php`
Expected: FAIL — `Call to undefined method ... eligibleForAttendance()`.

- [ ] **Step 3: Implement the scope in `app/Models/GymMember.php`**

Add a method with signature `#[Scope] protected function eligibleForAttendance(Builder $query): void` (attribute style matching `membershipActive()` and `notFrozen()`). Its query clauses, in order: `where('is_archived', false)`, `whereNotNull('membership_end')`, `where('membership_end', '>=', today())`, `whereIn('payment_status', [PaymentStatus::COMPLETED, PaymentStatus::PARTIAL])`, then delegate to the existing `notFrozen()` scope via `$query->notFrozen()`. Add a PHPDoc `@param Builder<static> $query` block.

- [ ] **Step 4: Run test to verify it passes**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/GymMemberEligibleForAttendanceScopeTest.php`
Expected: PASS.

---

### Task 2: Extend `getUserTypeStatsForToday()` with eligibility and a status-based check-in rule

**Files:**
- Modify: `app/Services/AttendanceService.php:5-16` (imports), `app/Services/AttendanceService.php:190-212` (method)
- Test: `tests/Feature/AttendanceTodayStatsTest.php` (create)

**Interfaces:**
- Consumes: `App\Enums\AttendanceStatus`, `Closure`, `Illuminate\Database\Eloquent\Builder`, `Illuminate\Support\Facades\Date` (all in or added to imports).
- Produces: `AttendanceService::getUserTypeStatsForToday(int $gymId, string $userType, string $entityModel, ?Closure $eligibilityFilter = null): array`, returning keys `active_count`, `absent_count`, `completed_count` (all `int`). The optional closure receives an Eloquent `Builder` and returns a `Builder`.

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/AttendanceTodayStatsTest.php` extending `Tests\TestCase` with `ReusesMigratedTestDatabase`. In `setUp()`: `parent::setUp()`, `Date::setTestNow('2026-11-24 12:00:00')`, `$this->gym = Gym::factory()->create()`. Add a private helper `member(array $attributes): GymMember` that creates through `GymMember::factory()` with `gym_id => $this->gym->id`. Create attendance rows via `$member->attendances()->create([...])` with `gym_id`, `check_in_time`, `check_out_time`, `status`, and `check_in_result` as needed.

Write these tests:

- `test_absent_count_uses_only_eligible_members_when_a_filter_is_supplied()`: create eligible A with a `Completed` row today, eligible B with a denial-audit row (`status => AttendanceStatus::Absent`, `check_in_result => 'denied'`, `check_out_time => now()`), and an expired member with no row. Call the service with `fn (Builder $q): Builder => $q->eligibleForAttendance()`. Assert `absent_count === 1` (B only), `completed_count === 1`, `active_count === 0`.
- `test_manual_check_in_with_null_check_in_result_counts_as_checked_in()`: one eligible member with a `Present` row today and `check_in_result => null`. Assert `absent_count === 0`.
- `test_members_from_another_gym_are_excluded()`: one eligible member in `$this->gym` and one eligible member in a second gym, neither with attendance. Assert `absent_count === 1`.
- `test_no_filter_keeps_all_members_as_absent_candidates()`: two members, one with a `Completed` row today; call the service with three arguments. Assert `absent_count === 1`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/AttendanceTodayStatsTest.php`
Expected: FAIL — too many arguments to `getUserTypeStatsForToday()`, and the denial-audit/manual-check-in assertions do not hold.

- [ ] **Step 3: Implement the service change in `app/Services/AttendanceService.php`**

Add `use Closure;` and `use Illuminate\Database\Eloquent\Builder;` to imports. Change the method signature to the one in Interfaces with a PHPDoc `@param (Closure(Builder): Builder)|null $eligibilityFilter` and `@return array{active_count: int, absent_count: int, completed_count: int}`. Inside the method:

- Keep `$today = Date::today()` and the existing `$baseQuery` unchanged.
- Build `$checkedInIds` once from `$baseQuery->clone()`, `whereDate('check_in_time', $today)`, `whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Completed])`, `pluck('attendanceable_id')`.
- Build the candidate query from `resolve($entityModel)->query()->where('gym_id', $gymId)`; when `$eligibilityFilter !== null`, replace it with `($eligibilityFilter)($candidates)`.
- Keep `active_count` and `completed_count` expressions exactly as they are today; change `absent_count` to `$candidates->whereNotIn('id', $checkedInIds)->count()`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/AttendanceTodayStatsTest.php`
Expected: PASS.

---

### Task 3: Wire the eligibility filter into the stats widgets

**Files:**
- Modify: `app/Filament/BaseWidgets/BaseAttendanceStats.php:5-13` (imports), `app/Filament/BaseWidgets/BaseAttendanceStats.php:34-62` (`getStats()`), add new method below `getEntityModel()`
- Modify: `app/Filament/Admin/Clusters/Attendances/Resources/GymMemberAttendanceResource/Widgets/MemberAttendanceStats.php` (imports + new override)
- Test: `tests/Feature/Filament/MemberAttendanceStatsTest.php` (create)

**Interfaces:**
- Consumes: Task 2's four-argument `getUserTypeStatsForToday()`; Task 1's `eligibleForAttendance()` scope.
- Produces: `BaseAttendanceStats::getAbsentEligibilityFilter(): ?Closure` (default `null`); `MemberAttendanceStats::getAbsentEligibilityFilter(): ?Closure` returning a closure that applies the member scope. `TrainerAttendanceStats` inherits the default.

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/Filament/MemberAttendanceStatsTest.php` extending `Tests\TestCase` with `ReusesMigratedTestDatabase`. In `setUp()`: `parent::setUp()`, `Date::setTestNow('2026-11-24 12:00:00')`, `Filament::setCurrentPanel(Filament::getPanel('admin'))`, `$gym = Gym::factory()->create()`, `Filament::setTenant($gym)`. Use a small test subclass exposing the protected `getStats()` via a public method (or `ReflectionMethod::invoke()`).

Write these tests:

- `test_member_widget_reports_zero_absent_for_the_approved_scenario()`: create eligible "Stefan" with `Completed` row today, expired "Caleb" with no row, and pending-payment "Mollie" with `membership_end => null`; invoke `getStats()` on `MemberAttendanceStats` and assert `$stats[2]->getValue() === 0`, `$stats[1]->getValue() === 1`, `$stats[0]->getValue() === 0`.
- `test_member_widget_hook_applies_only_eligible_members()`: get the hook from `MemberAttendanceStats` and apply it to `GymMember::query()->where('gym_id', $gym->id)`; assert the eligible member's id is present and the expired member's id is absent.
- `test_trainer_widget_hook_is_null_and_trainers_still_count_as_absent_candidates()`: assert `TrainerAttendanceStats`'s hook is `null`; create two trainers with no attendance and assert `TrainerAttendanceStats`'s `$stats[2]->getValue() === 2`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/Filament/MemberAttendanceStatsTest.php`
Expected: FAIL — method `getAbsentEligibilityFilter()` does not exist; member widget still reports 2 absent.

- [ ] **Step 3: Implement the hook in `BaseAttendanceStats.php`**

Add `use Closure;` and `use Illuminate\Database\Eloquent\Builder;`. Add a protected method with signature `protected function getAbsentEligibilityFilter(): ?Closure` returning `null`, with PHPDoc `@return (Closure(Builder): Builder)|null`. In `getStats()`, pass `$this->getAbsentEligibilityFilter()` as the fourth argument to `AttendanceService::getUserTypeStatsForToday()`; leave all three `Stat::make(...)` definitions untouched.

- [ ] **Step 4: Implement the override in `MemberAttendanceStats.php`**

Add `use Closure;` and `use Illuminate\Database\Eloquent\Builder;`. Add `protected function getAbsentEligibilityFilter(): ?Closure` returning `fn (Builder $query): Builder => $query->eligibleForAttendance()`, with the same PHPDoc. Do not modify `TrainerAttendanceStats.php`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/Filament/MemberAttendanceStatsTest.php`
Expected: PASS.

---

### Task 4: Verify the change set

**Files:** No source changes; verify the three tasks together.

**Interfaces:**
- Consumes: everything produced by Tasks 1–3.
- Produces: a clean, formatted working tree with passing focused tests.

- [ ] **Step 1: Run all four new/changed test files together**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/GymMemberEligibleForAttendanceScopeTest.php tests/Feature/AttendanceTodayStatsTest.php tests/Feature/Filament/MemberAttendanceStatsTest.php tests/Feature/AttendanceServiceTest.php`
Expected: PASS (including the pre-existing `AttendanceServiceTest`, which must keep passing).

- [ ] **Step 2: Format and refresh the knowledge graph**

Run: `docker-compose exec -T app vendor/bin/pint --dirty --format agent`, then `graphify update .`
Expected: Pint reports style fixes applied or already clean; graphify reports an updated graph.

- [ ] **Step 3: Leave changes for review**

Do not commit. Report the changed file list and the test command output to the user; ask for explicit authorization before any commit, per AGENTS.md.

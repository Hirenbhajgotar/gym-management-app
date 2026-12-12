<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\BroadcastRateLimiter;
use App\Services\WhatsApp\BroadcastSeriesService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

#[CoversClass(BroadcastSeriesService::class)]
final class BroadcastSeriesLifecycleTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplate $template;

    private BroadcastSeriesService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'display_name' => 'Daily Reminder',
            'is_active' => true,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        GymMember::factory()->count(3)->create([
            'gym_id' => $this->gym->id,
        ]);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $this->gym->id,
            'total_credits' => 100,
            'used_credits' => 0,
            'remaining_credits' => 100,
        ]);

        // Lifecycle actions regenerate runs in the same request. Remove the
        // local cooldown and raise the allowance so the gate does not mask the
        // behaviour under test; every run still goes through the orchestrator.
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 20,
            'broadcast_cooldown_minutes' => 0,
        ]);

        $this->service = resolve(BroadcastSeriesService::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeSeries(array $overrides = []): BroadcastSeries
    {
        return $this->service->createSeries(array_merge([
            'template_id' => $this->template->id,
            'variables' => ['name' => '[member_name]'],
            'audience_mode' => BroadcastAudienceModeEnum::FILTER,
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00'],
        ], $overrides), $this->gym->id);
    }

    private function remainingCredits(): int
    {
        /** @var WhatsAppMessageCredit|null $credit */
        $credit = WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->first();

        return (int) ($credit?->remaining_credits ?? 0);
    }

    #[Test]
    public function pausing_cancels_already_created_future_runs_and_stops_generation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->service->editTiming($series, ['clock_times' => ['09:00']]);

        /** @var WhatsAppBroadcast $run */
        $run = WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->firstOrFail();
        $this->assertSame(WhatsAppBroadcastStatusEnum::SCHEDULED, $run->status);
        $this->assertSame('2026-12-11 09:00:00', $run->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame(97, $this->remainingCredits());

        $this->service->pause($series->fresh());

        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $series->fresh()->status);
        $this->assertNull($series->fresh()->next_run_at);
        $this->assertSame(WhatsAppBroadcastStatusEnum::CANCELLED, $run->fresh()->status);
        $this->assertSame(100, $this->remainingCredits(), 'A cancelled future run must refund its reserved credits.');
        $this->assertSame(0, $this->service->generateDueRuns(), 'A paused series must not generate runs.');
    }

    #[Test]
    public function resuming_rebuilds_future_runs_from_the_current_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->service->editTiming($series, ['clock_times' => ['09:00']]);
        $this->service->pause($series->fresh());

        /** @var WhatsAppBroadcast $cancelledRun */
        $cancelledRun = WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->firstOrFail();

        $this->travelTo(Carbon::parse('2026-12-12 07:00:00'));

        $resumed = $this->service->resume($series->fresh());

        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $resumed->status);
        // The rebuilt run owns the 12th; the generator's durable stamp moves
        // to the following slot so it cannot duplicate that run.
        $this->assertSame('2026-12-13 09:00:00', $resumed->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame(2, $resumed->generated_runs);

        /** @var WhatsAppBroadcast $rebuiltRun */
        $rebuiltRun = WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->firstOrFail();

        $this->assertSame('2026-12-12 09:00:00', $rebuiltRun->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame($series->id, $rebuiltRun->broadcast_series_id);
        $this->assertSame(3, $rebuiltRun->target_count, 'Rebuilt runs must reuse the orchestrator audience path.');
        $this->assertSame(3, $rebuiltRun->credits_used, 'Rebuilt runs must reserve credits through the orchestrator.');
        $this->assertSame(97, $this->remainingCredits());
        $this->assertSame(WhatsAppBroadcastStatusEnum::CANCELLED, $cancelledRun->fresh()->status);
    }

    #[Test]
    public function resuming_a_paused_series_does_not_start_the_cooldown_for_its_scheduled_run(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        WhatsAppAccount::query()->where('gym_id', $this->gym->id)->update([
            'broadcast_cooldown_minutes' => 60,
        ]);

        $series = $this->makeSeries();
        $this->service->pause($series->fresh());

        $this->travelTo(Carbon::parse('2026-12-11 08:30:00'));

        $resumed = $this->service->resume($series->fresh());
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $resumed->status);
        $this->assertSame(1, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->count());

        $limiter = resolve(BroadcastRateLimiter::class);

        $this->assertNull(
            $limiter->getCooldown($this->gym->id),
            'A future scheduled run must not start the cooldown for an immediate send.',
        );
        $this->assertTrue($limiter->canSend($this->gym->id));
    }

    #[Test]
    public function editing_cadence_and_anchor_rebuilds_future_runs_from_the_next_matching_slot(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();

        $updated = $this->service->editTiming($series->fresh(), [
            'cadence' => BroadcastSeriesCadenceEnum::WEEKLY,
            'anchor_weekday' => 1,
            'clock_times' => ['09:00'],
        ]);

        $this->assertSame(BroadcastSeriesCadenceEnum::WEEKLY, $updated->cadence);
        $this->assertSame(1, $updated->anchor_date?->dayOfWeekIso);
        $this->assertSame('2026-12-21 09:00:00', $updated->next_run_at?->format('Y-m-d H:i:s'));

        /** @var WhatsAppBroadcast $run */
        $run = WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->firstOrFail();
        $this->assertSame(WhatsAppBroadcastStatusEnum::SCHEDULED, $run->status);
        $this->assertSame('2026-12-14 09:00:00', $run->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame($series->whatsapp_template_id, $updated->whatsapp_template_id);
        $this->assertSame($series->target_filters, $updated->target_filters);
    }

    #[Test]
    public function editing_cadence_without_an_anchor_is_rejected(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();

        $this->expectExceptionMessage('weekday');

        $this->service->editTiming($series->fresh(), [
            'cadence' => BroadcastSeriesCadenceEnum::WEEKLY,
            'clock_times' => ['09:00'],
        ]);
    }

    #[Test]
    public function cancelling_stops_the_series_and_cancels_its_scheduled_runs(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->service->editTiming($series, ['clock_times' => ['09:00']]);

        $cancelled = $this->service->cancel($series->fresh());

        $this->assertSame(BroadcastSeriesStatusEnum::CANCELLED, $cancelled->status);
        $this->assertNull($cancelled->next_run_at);
        $this->assertSame(1, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::CANCELLED)
            ->count());
        $this->assertSame(100, $this->remainingCredits());
        $this->assertSame(0, $this->service->generateDueRuns());
    }

    #[Test]
    public function editing_timing_deletes_stale_scheduled_runs_and_creates_new_ones(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->service->editTiming($series, ['clock_times' => ['09:00']]);

        /** @var WhatsAppBroadcast $staleRun */
        $staleRun = WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->firstOrFail();

        $updated = $this->service->editTiming($series->fresh(), ['clock_times' => ['18:00']]);

        $this->assertDatabaseMissing('whatsapp_broadcasts', ['id' => $staleRun->id]);
        $this->assertSame(['18:00'], $updated->clock_times);
        $this->assertSame('2026-12-12 18:00:00', $updated->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame(2, $updated->generated_runs);

        $runs = WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->get();
        $this->assertCount(1, $runs);
        $this->assertSame(WhatsAppBroadcastStatusEnum::SCHEDULED, $runs->first()->status);
        $this->assertSame('2026-12-11 18:00:00', $runs->first()->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame(97, $this->remainingCredits(), 'Only the replacement run keeps credits reserved.');
    }

    #[Test]
    public function editing_timing_never_changes_the_series_audience_or_template(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries([
            'audience_mode' => BroadcastAudienceModeEnum::FILTER,
            'filters' => [],
            'variables' => ['name' => '[member_name]'],
        ]);

        $updated = $this->service->editTiming($series->fresh(), [
            'clock_times' => ['18:00'],
            'audience_mode' => BroadcastAudienceModeEnum::MEMBER,
            'whatsapp_template_id' => 9999,
            'template_display_name' => 'Replaced template',
            'template_variables' => ['name' => 'hacked'],
            'target_filters' => ['member_ids' => [1]],
            'selected_member_ids' => [1],
        ]);

        $this->assertSame(['18:00'], $updated->clock_times);
        $this->assertSame($series->whatsapp_template_id, $updated->whatsapp_template_id);
        $this->assertSame($series->template_display_name, $updated->template_display_name);
        $this->assertSame($series->template_variables, $updated->template_variables);
        $this->assertSame(BroadcastAudienceModeEnum::FILTER, $updated->audience_mode);
        $this->assertSame($series->target_filters, $updated->target_filters);
        $this->assertNull($updated->selected_member_ids);
    }

    #[Test]
    public function a_paused_series_cannot_be_generated_and_an_inactive_series_is_not_regenerated(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->service->pause($series->fresh());

        $afterPause = $this->service->resume($series->fresh());
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $afterPause->status);

        $this->service->cancel($afterPause->fresh());
        $afterCancel = $this->service->resume($series->fresh());
        $this->assertSame(BroadcastSeriesStatusEnum::CANCELLED, $afterCancel->status);
        $this->assertSame(0, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->count());
    }

    #[Test]
    public function a_deleted_template_pauses_the_series_and_cancels_its_future_run_before_generating(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->service->editTiming($series, ['clock_times' => ['09:00']]);

        /** @var WhatsAppBroadcast $scheduledRun */
        $scheduledRun = WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->firstOrFail();
        $this->assertSame(WhatsAppBroadcastStatusEnum::SCHEDULED, $scheduledRun->status);
        $this->assertSame(97, $this->remainingCredits());

        $this->template->delete();

        $this->travelTo(Carbon::parse('2026-12-12 09:00:00'));

        $this->assertSame(0, $this->service->generateDueRuns());

        $paused = $series->fresh();
        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $paused->status);
        $this->assertNull($paused->next_run_at);
        $this->assertIsString($paused->pause_reason);
        $this->assertStringContainsString('Daily Reminder', (string) $paused->pause_reason);
        $this->assertStringContainsString('deleted', (string) $paused->pause_reason);
        $this->assertSame('Daily Reminder', $paused->template_display_name);
        $this->assertSame(1, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());
        $this->assertSame(WhatsAppBroadcastStatusEnum::CANCELLED, $scheduledRun->fresh()->status);
        $this->assertSame(100, $this->remainingCredits());
    }

    #[Test]
    public function an_inactive_template_pauses_the_series_before_a_run_is_created(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->template->update(['is_active' => false]);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $this->assertSame(0, $this->service->generateDueRuns());

        $paused = $series->fresh();
        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $paused->status);
        $this->assertNull($paused->next_run_at);
        $this->assertStringContainsString('Daily Reminder', (string) $paused->pause_reason);
        $this->assertStringContainsString('deactivated', (string) $paused->pause_reason);
        $this->assertSame(0, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());
    }

    #[Test]
    public function an_unapproved_template_pauses_the_series_and_names_the_status(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->template->update(['status' => WhatsAppTemplateStatusEnum::PENDING]);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $this->assertSame(0, $this->service->generateDueRuns());

        $paused = $series->fresh();
        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $paused->status);
        $this->assertStringContainsString('Daily Reminder', (string) $paused->pause_reason);
        $this->assertStringContainsString('not approved', (string) $paused->pause_reason);
        $this->assertStringContainsString('Pending', (string) $paused->pause_reason);
        $this->assertSame(0, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());
    }

    #[Test]
    public function resuming_before_the_template_is_fixed_keeps_the_series_paused_and_updates_the_reason(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->template->update(['is_active' => false]);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->service->generateDueRuns();

        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $series->fresh()->status);

        $this->travelTo(Carbon::parse('2026-12-12 07:00:00'));
        $resumed = $this->service->resume($series->fresh());

        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $resumed->status);
        $this->assertNull($resumed->next_run_at);
        $this->assertStringContainsString('Daily Reminder', (string) $resumed->pause_reason);
        $this->assertStringContainsString('deactivated', (string) $resumed->pause_reason);
        $this->assertSame(0, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->count());
    }

    #[Test]
    public function resuming_after_the_template_is_fixed_regenerates_the_next_slot_and_clears_the_reason(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries();
        $this->template->update(['is_active' => false]);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->service->generateDueRuns();
        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $series->fresh()->status);

        $this->template->update(['is_active' => true]);

        $this->travelTo(Carbon::parse('2026-12-12 07:00:00'));
        $resumed = $this->service->resume($series->fresh());

        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $resumed->status);
        $this->assertNull($resumed->pause_reason);
        $this->assertSame('2026-12-13 09:00:00', $resumed->next_run_at?->format('Y-m-d H:i:s'));

        /** @var WhatsAppBroadcast $rebuilt */
        $rebuilt = WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->firstOrFail();

        $this->assertSame('2026-12-12 09:00:00', $rebuilt->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame(1, $resumed->generated_runs);
        $this->assertSame(97, $this->remainingCredits());
    }

    #[Test]
    public function reaching_the_maximum_run_count_completes_the_series_and_notifies_the_administrators_and_creator(): void
    {
        [$administrator, $creator, $unrelatedStaff] = $this->createNotificationRecipients();

        $this->actingAs($creator);
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries(['max_runs' => 1]);
        $this->assertSame($creator->id, $series->created_by_user_id);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());

        $completed = $series->fresh();
        $this->assertSame(BroadcastSeriesStatusEnum::COMPLETED, $completed->status);
        $this->assertTrue($completed->isCompleted());
        $this->assertNull($completed->next_run_at);
        $this->assertSame(1, $completed->generated_runs);
        $this->assertSame(1, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());

        $this->assertCompletionNotification($administrator);
        $this->assertCompletionNotification($creator);
        $this->assertSame(0, $unrelatedStaff->notifications()->count());
    }

    #[Test]
    public function resuming_a_paused_series_that_has_reached_its_end_date_completes_it_and_notifies(): void
    {
        [$administrator, $creator, $unrelatedStaff] = $this->createNotificationRecipients();

        $this->actingAs($creator);
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->makeSeries(['end_date' => '2026-12-11']);
        $this->service->pause($series->fresh());

        $this->travelTo(Carbon::parse('2026-12-12 07:00:00'));
        $completed = $this->service->resume($series->fresh());

        $this->assertSame(BroadcastSeriesStatusEnum::COMPLETED, $completed->status);
        $this->assertNull($completed->next_run_at);
        $this->assertSame(0, $completed->generated_runs);
        $this->assertSame(0, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());

        $this->assertCompletionNotification($administrator);
        $this->assertCompletionNotification($creator);
        $this->assertSame(0, $unrelatedStaff->notifications()->count());
    }

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function createNotificationRecipients(): array
    {
        foreach (DefaultRole::elevatedRoleValues() as $roleName) {
            Role::query()->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }
        Role::query()->firstOrCreate(['name' => DefaultRole::MANAGER->value, 'guard_name' => 'web']);
        Role::query()->firstOrCreate(['name' => DefaultRole::RECEPTIONIST->value, 'guard_name' => 'web']);

        /** @var Role $adminRole */
        $adminRole = Role::query()->firstOrCreate(['name' => DefaultRole::ADMIN->value, 'guard_name' => 'web']);
        $adminRole->syncPermissions(Permission::query()
            ->where('name', 'view_any_broadcast_series')
            ->get());

        $administrator = User::factory()->create()->assignRole(DefaultRole::ADMIN->value);
        $administrator->gyms()->attach($this->gym);

        $creator = User::factory()->create()->assignRole(DefaultRole::MANAGER->value);
        $creator->gyms()->attach($this->gym);

        $unrelatedStaff = User::factory()->create()->assignRole(DefaultRole::RECEPTIONIST->value);
        $unrelatedStaff->gyms()->attach($this->gym);

        return [$administrator, $creator, $unrelatedStaff];
    }

    private function assertCompletionNotification(User $user): void
    {
        $notification = $user->notifications()->first();

        $this->assertNotNull($notification, 'Expected a completion notification for user ' . $user->id);
        $this->assertStringContainsString('completed', mb_strtolower((string) data_get($notification->data, 'title')));
        $this->assertStringContainsString('Daily Reminder', (string) data_get($notification->data, 'body'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\BroadcastSeriesService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

#[CoversClass(BroadcastSeriesService::class)]
final class BroadcastSeriesServiceTest extends TestCase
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

        $this->service = resolve(BroadcastSeriesService::class);
    }

    #[Test]
    public function it_creates_a_daily_series_at_the_next_clock_time_without_consuming_allowance(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createDailySeries([
            'template_id' => $this->template->id,
            'variables' => ['name' => '[member_name]'],
            'audience_mode' => 'filter',
            'filters' => [],
            'clock_time' => '09:00',
        ], $this->gym->id);

        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $series->status);
        $this->assertSame(BroadcastSeriesCadenceEnum::DAILY, $series->cadence);
        $this->assertSame(['09:00'], $series->clock_times);
        $this->assertSame('2026-12-11 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame('Daily Reminder', $series->template_display_name);
        $this->assertSame(['name' => '[member_name]'], $series->template_variables);
        $this->assertSame(0, $series->generated_runs);
        $this->assertSame($this->gym->id, $series->gym_id);
        $this->assertSame($this->template->id, $series->whatsapp_template_id);

        $this->assertDatabaseCount('whatsapp_broadcasts', 0);

        $credit = WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->first();
        assert($credit instanceof WhatsAppMessageCredit);
        $this->assertSame(100, $credit->remaining_credits);
        $this->assertSame(0, $credit->used_credits);

        Queue::assertNothingPushed();
    }

    #[Test]
    public function it_re_derives_the_audience_and_reserves_credits_when_a_due_run_is_generated(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createDailySeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'clock_time' => '09:00',
        ], $this->gym->id);

        // A member who becomes eligible after the series was saved must be in
        // the run audience: recipients are resolved at generation time.
        GymMember::factory()->create([
            'gym_id' => $this->gym->id,
            'phone' => '+1999999999',
        ]);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $this->assertSame(1, $this->service->generateDueRuns());

        $broadcast = WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->first();
        assert($broadcast instanceof WhatsAppBroadcast);

        $this->assertSame(4, $broadcast->target_count);
        $this->assertCount(4, $broadcast->recipients);
        $this->assertSame(4, $broadcast->credits_used);

        $credit = WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->first();
        assert($credit instanceof WhatsAppMessageCredit);
        $this->assertSame(96, $credit->remaining_credits);
        $this->assertSame(1, $series->refresh()->generated_runs);
    }

    #[Test]
    public function it_moves_the_first_run_to_tomorrow_when_todays_clock_time_has_passed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:30:00'));

        $series = $this->service->createDailySeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'clock_time' => '09:00',
        ], $this->gym->id);

        $this->assertSame('2026-12-12 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_stores_selected_member_mode_as_a_member_id_filter(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        /** @var list<int> $memberIds */
        $memberIds = GymMember::query()->where('gym_id', $this->gym->id)->pluck('id')->all();

        $series = $this->service->createDailySeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'member',
            'filters' => [],
            'clock_time' => '09:00',
        ], $this->gym->id, $memberIds);

        $this->assertSame(BroadcastAudienceModeEnum::MEMBER, $series->audience_mode);
        $this->assertSame($memberIds, $series->selected_member_ids);
        $this->assertSame(['member_ids' => $memberIds], $series->target_filters);
    }

    #[Test]
    public function it_creates_a_weekly_series_on_the_next_matching_weekday(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::WEEKLY,
            'anchor_weekday' => 1,
            'clock_times' => ['09:00'],
        ], $this->gym->id);

        $this->assertSame(BroadcastSeriesCadenceEnum::WEEKLY, $series->cadence);
        $this->assertSame(1, $series->anchor_date?->dayOfWeekIso);
        $this->assertSame('2026-12-14 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_moves_a_weekly_first_run_to_the_next_week_when_todays_slot_has_passed(): void
    {
        // Friday 11 December 2026; the chosen Friday 09:00 slot has passed.
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::WEEKLY,
            'anchor_weekday' => 5,
            'clock_times' => ['09:00'],
        ], $this->gym->id);

        $this->assertSame('2026-12-18 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_clamps_a_monthly_series_to_the_last_day_of_every_short_month(): void
    {
        $this->travelTo(Carbon::parse('2026-02-01 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::MONTHLY,
            'anchor_day' => 31,
            'clock_times' => ['09:00'],
        ], $this->gym->id);

        $this->assertSame(BroadcastSeriesCadenceEnum::MONTHLY, $series->cadence);
        $this->assertSame('2026-02-28 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));

        $this->travelTo(Carbon::parse('2026-02-28 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());

        $this->assertSame('2026-03-31 09:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));

        $this->travelTo(Carbon::parse('2026-03-31 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());

        $this->assertSame('2026-04-30 09:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame(2, $series->refresh()->generated_runs);
    }

    #[Test]
    public function it_clamps_a_leap_day_yearly_anchor_to_february_28_in_a_non_leap_year(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::YEARLY,
            'anchor_month' => 2,
            'anchor_day' => 29,
            'clock_times' => ['09:00'],
        ], $this->gym->id);

        $this->assertSame(BroadcastSeriesCadenceEnum::YEARLY, $series->cadence);
        $this->assertSame(2, $series->anchor_date?->month);
        $this->assertSame(29, $series->anchor_date?->day);
        $this->assertSame('2026-02-28 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));

        $this->travelTo(Carbon::parse('2026-02-28 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());

        $this->assertSame('2027-02-28 09:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_generates_one_run_for_each_clock_time_in_a_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['18:00', '09:00'],
        ], $this->gym->id);

        $this->assertSame(['09:00', '18:00'], $series->clock_times);
        $this->assertSame('2026-12-11 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());
        $this->assertSame('2026-12-11 18:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));

        $this->travelTo(Carbon::parse('2026-12-11 18:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());
        $this->assertSame('2026-12-12 09:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));

        $this->assertSame(2, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());
        $this->assertSame(2, $series->refresh()->generated_runs);
    }

    #[Test]
    public function it_generates_each_clock_slot_when_the_cooldown_is_longer_than_the_gap(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 10,
            'broadcast_cooldown_minutes' => 60,
        ]);

        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00', '09:05'],
        ], $this->gym->id);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());
        $this->assertSame('2026-12-11 09:05:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));

        $this->travelTo(Carbon::parse('2026-12-11 09:05:00'));
        $this->assertSame(1, $this->service->generateDueRuns());

        $runs = WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->orderBy('scheduled_at')
            ->get();

        $this->assertCount(2, $runs);
        $this->assertSame(
            ['2026-12-11 09:00:00', '2026-12-11 09:05:00'],
            $runs->map(fn (WhatsAppBroadcast $run): string => (string) $run->scheduled_at?->format('Y-m-d H:i:s'))->all(),
        );
        $this->assertSame(
            [WhatsAppBroadcastStatusEnum::SCHEDULED, WhatsAppBroadcastStatusEnum::SCHEDULED],
            $runs->map(fn (WhatsAppBroadcast $run): WhatsAppBroadcastStatusEnum => $run->status)->all(),
            'A scheduled run must not start the cooldown for the next clock slot.',
        );
        $this->assertSame('2026-12-12 09:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_generates_the_intermediate_slot_after_a_late_pass(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 10,
            'broadcast_cooldown_minutes' => 0,
        ]);

        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00', '09:05'],
        ], $this->gym->id);

        $this->travelTo(Carbon::parse('2026-12-11 09:06:00'));

        $this->assertSame(1, $this->service->generateDueRuns());
        $this->assertSame(
            '2026-12-11 09:05:00',
            $series->refresh()->next_run_at?->format('Y-m-d H:i:s'),
            'A late pass must advance from the due slot, not from the current time.',
        );

        $this->assertSame(1, $this->service->generateDueRuns());

        $runs = WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->orderBy('scheduled_at')
            ->get();

        $this->assertCount(2, $runs);
        $this->assertSame('2026-12-11 09:00:00', $runs[0]->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 09:05:00', $runs[1]->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 09:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame(2, $series->refresh()->generated_runs);
    }

    #[Test]
    public function it_completes_the_series_when_the_maximum_run_count_is_reached_first(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00'],
            'end_date' => '2026-12-31',
            'max_runs' => 2,
        ], $this->gym->id);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $series->refresh()->status);

        $this->travelTo(Carbon::parse('2026-12-12 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());

        $series->refresh();
        $this->assertSame(BroadcastSeriesStatusEnum::COMPLETED, $series->status);
        $this->assertSame(2, $series->generated_runs);
        $this->assertNull($series->next_run_at);

        $this->travelTo(Carbon::parse('2026-12-13 09:00:00'));
        $this->assertSame(0, $this->service->generateDueRuns());
        $this->assertSame(2, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());
    }

    #[Test]
    public function it_completes_the_series_when_the_end_date_is_reached_first(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $series = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00'],
            'end_date' => '2026-12-12',
            'max_runs' => 10,
        ], $this->gym->id);

        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());
        $this->assertSame('2026-12-12 09:00:00', $series->refresh()->next_run_at?->format('Y-m-d H:i:s'));

        $this->travelTo(Carbon::parse('2026-12-12 09:00:00'));
        $this->assertSame(1, $this->service->generateDueRuns());

        $series->refresh();
        $this->assertSame(BroadcastSeriesStatusEnum::COMPLETED, $series->status);
        $this->assertSame(2, $series->generated_runs);
        $this->assertNull($series->next_run_at);
        $this->assertSame(2, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());
    }

    #[Test]
    public function it_completes_an_unbounded_series_at_the_five_hundred_run_safety_cap(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $series = BroadcastSeries::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'template_display_name' => 'Daily Reminder',
            'clock_times' => ['09:00'],
            'next_run_at' => Carbon::parse('2026-12-11 09:00:00'),
            'end_date' => null,
            'max_runs' => null,
            'generated_runs' => BroadcastSeries::MAX_RUNS_SAFETY_CAP - 1,
            'status' => BroadcastSeriesStatusEnum::ACTIVE,
        ]);

        $this->assertSame(1, $this->service->generateDueRuns());

        $series->refresh();
        $this->assertSame(BroadcastSeriesStatusEnum::COMPLETED, $series->status);
        $this->assertSame(BroadcastSeries::MAX_RUNS_SAFETY_CAP, $series->generated_runs);
        $this->assertNull($series->next_run_at);

        $this->travelTo(Carbon::parse('2026-12-12 09:00:00'));
        $this->assertSame(0, $this->service->generateDueRuns());
    }

    #[Test]
    public function it_accepts_an_end_date_or_a_maximum_run_count_on_their_own(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $endOnly = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00'],
            'end_date' => '2026-12-31',
        ], $this->gym->id);

        $this->assertSame('2026-12-31', $endOnly->end_date?->format('Y-m-d'));
        $this->assertNull($endOnly->max_runs);
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $endOnly->status);
        $this->assertSame('2026-12-11 09:00:00', $endOnly->next_run_at?->format('Y-m-d H:i:s'));

        $runsOnly = $this->service->createSeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00'],
            'max_runs' => 3,
        ], $this->gym->id);

        $this->assertNull($runsOnly->end_date);
        $this->assertSame(3, $runsOnly->max_runs);
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $runsOnly->status);
        $this->assertSame('2026-12-11 09:00:00', $runsOnly->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_rejects_a_template_that_is_not_approved_and_active(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $this->template->update(['status' => WhatsAppTemplateStatusEnum::PENDING]);

        $this->expectExceptionMessage('Please select an approved template');

        $this->service->createDailySeries([
            'template_id' => $this->template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'clock_time' => '09:00',
        ], $this->gym->id);
    }
}

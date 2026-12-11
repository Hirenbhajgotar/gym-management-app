<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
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

        $this->assertSame(BroadcastSeries::STATUS_ACTIVE, $series->status);
        $this->assertSame(BroadcastSeries::CADENCE_DAILY, $series->cadence);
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

        $this->assertSame(BroadcastSeries::AUDIENCE_MODE_MEMBER, $series->audience_mode);
        $this->assertSame($memberIds, $series->selected_member_ids);
        $this->assertSame(['member_ids' => $memberIds], $series->target_filters);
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

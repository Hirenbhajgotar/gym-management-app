<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\SendBroadcastJob;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class GenerateBroadcastSeriesRunsCommandTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplate $template;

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

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 100,
            'broadcast_cooldown_minutes' => 0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeSeries(array $overrides = []): BroadcastSeries
    {
        return BroadcastSeries::factory()->create(array_merge([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'template_display_name' => 'Daily Reminder',
            'clock_times' => ['09:00'],
            'next_run_at' => Carbon::parse('2026-12-11 09:00:00'),
            'status' => BroadcastSeriesStatusEnum::ACTIVE,
        ], $overrides));
    }

    #[Test]
    public function it_generates_one_scheduled_run_for_a_due_active_series(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $series = $this->makeSeries();

        $this->artisan('whatsapp:generate-series-runs')
            ->expectsOutputToContain('Generated 1 broadcast series run(s).')
            ->assertSuccessful();

        $broadcast = WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->first();
        assert($broadcast instanceof WhatsAppBroadcast);

        $this->assertSame($series->id, $broadcast->broadcast_series_id);
        $this->assertSame($this->template->id, $broadcast->whatsapp_template_id);
        $this->assertSame(WhatsAppBroadcastStatusEnum::SCHEDULED, $broadcast->status);
        $this->assertSame('2026-12-11 09:00:00', $broadcast->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame(3, $broadcast->target_count);
        $this->assertSame(3, $broadcast->credits_used);
        $this->assertTrue($broadcast->credits_deducted_upfront);
        $this->assertCount(3, $broadcast->recipients);

        $credit = WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->first();
        assert($credit instanceof WhatsAppMessageCredit);
        $this->assertSame(97, $credit->remaining_credits);

        $series->refresh();
        $this->assertSame(1, $series->generated_runs);
        $this->assertSame('2026-12-12 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));

        Queue::assertNotPushed(SendBroadcastJob::class);
    }

    #[Test]
    public function it_does_no_audience_work_for_series_that_are_not_due_or_not_active(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $future = $this->makeSeries([
            'next_run_at' => Carbon::parse('2026-12-11 09:00:00'),
        ]);

        $paused = $this->makeSeries([
            'status' => BroadcastSeriesStatusEnum::PAUSED,
            'next_run_at' => Carbon::parse('2026-12-11 07:00:00'),
        ]);

        $this->artisan('whatsapp:generate-series-runs')
            ->expectsOutputToContain('No due broadcast series to generate.')
            ->assertSuccessful();

        $this->assertDatabaseCount('whatsapp_broadcasts', 0);
        $this->assertDatabaseCount('whatsapp_broadcast_recipients', 0);
        $this->assertSame(0, $future->refresh()->generated_runs);
        $this->assertSame(0, $paused->refresh()->generated_runs);
    }

    #[Test]
    public function it_processes_only_the_bounded_number_of_due_series(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $series = collect(range(1, 3))->map(fn (): BroadcastSeries => $this->makeSeries([
            'next_run_at' => Carbon::parse('2026-12-11 08:55:00'),
        ]));

        $this->artisan('whatsapp:generate-series-runs', ['--limit' => 2])
            ->expectsOutputToContain('Generated 2 broadcast series run(s).')
            ->assertSuccessful();

        $this->assertSame(2, WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->count());
        $this->assertSame(
            2,
            $series->filter(fn (BroadcastSeries $row): bool => $row->refresh()->generated_runs === 1)->count(),
        );
        $this->assertSame(
            1,
            $series->filter(fn (BroadcastSeries $row): bool => $row->refresh()->generated_runs === 0)->count(),
        );
    }

    #[Test]
    public function it_recovers_the_next_slot_from_durable_state_after_a_restart(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $series = $this->makeSeries();

        $this->artisan('whatsapp:generate-series-runs')->assertSuccessful();

        // Simulate a restart / cleared queue a day later: the command reads the
        // durable next_run_at timestamp and generates the next run.
        $this->travelTo(Carbon::parse('2026-12-12 09:00:00'));

        $this->artisan('whatsapp:generate-series-runs')->assertSuccessful();

        $this->assertSame(2, WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->count());
        $this->assertSame(2, $series->refresh()->generated_runs);
        $this->assertSame('2026-12-13 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));

        Queue::assertNotPushed(SendBroadcastJob::class);
    }

    #[Test]
    public function the_existing_poller_delivers_the_generated_run_unchanged(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        $series = $this->makeSeries();

        $this->artisan('whatsapp:generate-series-runs')->assertSuccessful();

        $broadcast = WhatsAppBroadcast::query()->where('broadcast_series_id', $series->id)->first();
        assert($broadcast instanceof WhatsAppBroadcast);

        Queue::assertNotPushed(SendBroadcastJob::class);

        $this->artisan('whatsapp:process-scheduled')->assertSuccessful();

        Queue::assertPushed(SendBroadcastJob::class, function (SendBroadcastJob $job) use ($broadcast): bool {
            return $job->broadcastId === $broadcast->id
                && $job->gymId === $this->gym->id
                && $job->skipCreditDeduction === true;
        });

        $this->assertSame(WhatsAppBroadcastStatusEnum::SENDING, $broadcast->refresh()->status);
    }
}

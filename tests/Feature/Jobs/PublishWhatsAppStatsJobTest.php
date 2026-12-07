<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Events\WhatsApp\WhatsAppStatsUpdated;
use App\Jobs\PublishWhatsAppStats;
use App\Services\WhatsApp\WhatsAppStatsPublisher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Realtime publish contract: one delayed, unique job per gym that broadcasts
 * the statistics event, regardless of how many writes requested it.
 */
final class PublishWhatsAppStatsJobTest extends TestCase
{
    #[Test]
    public function the_job_broadcasts_the_stats_updated_event_for_its_gym(): void
    {
        Event::fake([WhatsAppStatsUpdated::class]);

        (new PublishWhatsAppStats(55))->handle();

        Event::assertDispatched(
            WhatsAppStatsUpdated::class,
            fn (WhatsAppStatsUpdated $event): bool => $event->gymId === 55
        );
    }

    #[Test]
    public function the_job_is_unique_per_gym_and_delayed(): void
    {
        $job = new PublishWhatsAppStats(11);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('11', $job->uniqueId());
        $this->assertGreaterThanOrEqual(2, $job->uniqueFor);
    }

    #[Test]
    public function repeated_requests_for_one_gym_coalesce_into_a_single_queued_job(): void
    {
        Queue::fake();

        $publisher = new WhatsAppStatsPublisher();
        $publisher->request(11);
        $publisher->request(11);
        $publisher->request(11);

        Queue::assertPushed(PublishWhatsAppStats::class, 1);
    }

    #[Test]
    public function requests_for_different_gyms_are_not_merged(): void
    {
        Queue::fake();

        $publisher = new WhatsAppStatsPublisher();
        $publisher->request(11);
        $publisher->request(11);
        $publisher->request(22);

        Queue::assertPushed(PublishWhatsAppStats::class, 2);

        $gymIds = collect(Queue::pushed(PublishWhatsAppStats::class))
            ->map(fn (PublishWhatsAppStats $job): int => $job->gymId)
            ->all();

        $this->assertEqualsCanonicalizing([11, 22], $gymIds);
    }

    #[Test]
    public function the_publish_is_queued_with_a_short_delay(): void
    {
        Queue::fake();

        (new WhatsAppStatsPublisher())->request(11);

        Queue::assertPushed(PublishWhatsAppStats::class, function (PublishWhatsAppStats $job): bool {
            return $job->gymId === 11 && $job->delay !== null;
        });
    }
}

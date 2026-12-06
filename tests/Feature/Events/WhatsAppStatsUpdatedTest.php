<?php

declare(strict_types=1);

namespace Tests\Feature\Events;

use App\Events\WhatsApp\WhatsAppStatsUpdated;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Contract for the realtime WhatsApp statistics event consumed by the
 * dashboard over the gym-private channel.
 */
final class WhatsAppStatsUpdatedTest extends TestCase
{
    #[Test]
    public function it_broadcasts_now_on_the_gym_private_whatsapp_channel(): void
    {
        $event = new WhatsAppStatsUpdated(42);

        $this->assertInstanceOf(ShouldBroadcastNow::class, $event);
        $this->assertInstanceOf(ShouldDispatchAfterCommit::class, $event);

        $channel = $event->broadcastOn();

        $this->assertInstanceOf(PrivateChannel::class, $channel);
        $this->assertSame('private-gym.42.whatsapp', $channel->name);
    }

    #[Test]
    public function it_uses_the_agreed_broadcast_name(): void
    {
        $this->assertSame('WhatsAppStatsUpdated', (new WhatsAppStatsUpdated(42))->broadcastAs());
    }

    #[Test]
    public function its_payload_carries_only_the_gym_id_and_a_timestamp(): void
    {
        $payload = (new WhatsAppStatsUpdated(7))->broadcastWith();

        $this->assertSame(['gym_id', 'timestamp'], array_keys($payload));
        $this->assertSame(7, $payload['gym_id']);
        $this->assertIsString($payload['timestamp']);
        $this->assertNotSame('', $payload['timestamp']);
    }
}

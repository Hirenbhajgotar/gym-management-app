<?php

declare(strict_types=1);

namespace App\Events\WhatsApp;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signals that a gym's WhatsApp usage statistics changed.
 *
 * The dashboard listens on the gym-private channel so one tenant can never
 * observe another tenant's activity. The event carries no statistics; the
 * listener reloads the ledger, which keeps the usage log the single source of
 * truth for the dashboard numbers.
 */
class WhatsAppStatsUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public int $gymId
    ) {}

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): Channel|array
    {
        return new PrivateChannel("gym.{$this->gymId}.whatsapp");
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'WhatsAppStatsUpdated';
    }

    /**
     * Data to broadcast with the event.
     */
    public function broadcastWith(): array
    {
        return [
            'gym_id' => $this->gymId,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}

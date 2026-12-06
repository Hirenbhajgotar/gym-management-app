<?php

declare(strict_types=1);

namespace Tests\Feature\Services\WhatsApp;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use App\Services\WhatsApp\DeliveryStatusIngestion;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class DeliveryStatusIngestionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function a_usage_log_failure_rolls_back_the_recipient_update(): void
    {
        $gym = Gym::factory()->create();
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
        ]);

        $recipient = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => 'SMatomic0001',
            'sent_at' => now()->subMinute(),
        ]);

        $usageLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => 'SMatomic0001',
            'recipient' => $recipient->phone_number,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
        ]);

        $event = 'eloquent.updating: ' . WhatsAppUsageLog::class;

        Event::listen($event, static function (): void {
            throw new RuntimeException('forced usage-log failure');
        });

        $thrown = null;

        try {
            resolve(DeliveryStatusIngestion::class)->applyStatus('SMatomic0001', 'delivered');
        } catch (RuntimeException $exception) {
            $thrown = $exception;
        } finally {
            Event::forget($event);
        }

        $this->assertNotNull($thrown, 'The forced usage-log failure must surface to the caller.');

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::SENT, $recipient->status);
        $this->assertNull($recipient->delivered_at);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->status);
        $this->assertNull($usageLog->delivered_at);
    }
}

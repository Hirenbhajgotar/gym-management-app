<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class BackfillWhatsAppUsageLedgerCommandTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplate $template;

    private WhatsAppBroadcast $broadcast;

    private GymMember $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
        ]);
        $this->member = GymMember::factory()->create([
            'gym_id' => $this->gym->id,
        ]);
        $this->broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
        ]);
    }

    #[Test]
    public function it_reports_eligible_inserted_and_skipped_counts_without_writing_rows(): void
    {
        $eligible = $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT->value,
            'twilio_message_sid' => 'wamid.eligible',
            'sent_at' => now()->subDay(),
        ]);

        $existing = $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED->value,
            'twilio_message_sid' => 'wamid.already-logged',
            'sent_at' => now()->subDay(),
            'delivered_at' => now()->subHours(2),
        ]);

        $this->createUsageLog($existing);

        // Recipients without a provider message id are not candidates at all.
        $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::FAILED->value,
            'twilio_message_sid' => null,
            'failure_reason' => 'No message id',
        ]);

        $this->artisan('whatsapp:backfill-usage-ledger')
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Inserted: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        $this->assertSame(1, WhatsAppUsageLog::query()->count());
        $this->assertSame(0, WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $eligible->twilio_message_sid)
            ->count());
    }

    #[Test]
    public function it_inserts_one_ledger_row_per_eligible_recipient_when_executed(): void
    {
        $sentAt = now()->subDays(3)->startOfSecond();

        $first = $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT->value,
            'twilio_message_sid' => 'wamid.adopt-me',
            'sent_at' => $sentAt,
        ]);

        $otherGym = Gym::factory()->create();
        $otherTemplate = WhatsAppTemplate::factory()->create([
            'gym_id' => $otherGym->id,
        ]);
        $otherMember = GymMember::factory()->create([
            'gym_id' => $otherGym->id,
        ]);
        $otherBroadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $otherGym->id,
            'whatsapp_template_id' => $otherTemplate->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
        ]);
        $second = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $otherBroadcast->id,
            'member_id' => $otherMember->id,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT->value,
            'twilio_message_sid' => 'wamid.other-gym',
            'sent_at' => $sentAt,
        ]);

        $this->artisan('whatsapp:backfill-usage-ledger', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 2')
            ->expectsOutputToContain('Inserted: 2')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $firstLog = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $first->twilio_message_sid)
            ->first();

        $this->assertNotNull($firstLog);
        $this->assertSame($this->gym->id, $firstLog->gym_id);
        $this->assertSame($this->template->id, $firstLog->whatsapp_template_id);
        $this->assertSame($first->phone_number, $firstLog->recipient);
        $this->assertSame(1, $firstLog->credits_used);
        $this->assertEquals(0, (float) $firstLog->twilio_cost);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $firstLog->status);
        $this->assertSame($sentAt->toDateTimeString(), $firstLog->sent_at?->toDateTimeString());
        $this->assertNull($firstLog->delivered_at);

        $secondLog = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $second->twilio_message_sid)
            ->first();

        $this->assertNotNull($secondLog);
        $this->assertSame($otherGym->id, $secondLog->gym_id);
        $this->assertSame($otherTemplate->id, $secondLog->whatsapp_template_id);
    }

    #[Test]
    public function it_copies_delivered_status_and_timestamps_without_inventing_missing_ones(): void
    {
        $deliveredAt = now()->subHours(5)->startOfSecond();

        $delivered = $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED->value,
            'twilio_message_sid' => 'wamid.delivered',
            'sent_at' => now()->subDay(),
            'delivered_at' => $deliveredAt,
        ]);

        $read = $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::READ->value,
            'twilio_message_sid' => 'wamid.read',
            'sent_at' => now()->subDay(),
            'delivered_at' => null,
        ]);

        $this->artisan('whatsapp:backfill-usage-ledger', ['--execute' => true])
            ->assertSuccessful();

        $deliveredLog = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $delivered->twilio_message_sid)
            ->first();

        $this->assertNotNull($deliveredLog);
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $deliveredLog->status);
        $this->assertSame(1, $deliveredLog->credits_used);
        $this->assertSame($deliveredAt->toDateTimeString(), $deliveredLog->delivered_at?->toDateTimeString());

        $readLog = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $read->twilio_message_sid)
            ->first();

        $this->assertNotNull($readLog);
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $readLog->status);
        $this->assertSame(1, $readLog->credits_used);
        $this->assertNull($readLog->delivered_at, 'A read receipt without a stored timestamp must not invent one.');
    }

    #[Test]
    public function it_adopts_failed_sends_with_zero_credits_and_the_failure_reason(): void
    {
        $failed = $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::FAILED->value,
            'twilio_message_sid' => 'wamid.failed',
            'sent_at' => now()->subDay(),
            'failure_reason' => '131047: Re-engagement message',
        ]);

        $this->artisan('whatsapp:backfill-usage-ledger', ['--execute' => true])
            ->expectsOutputToContain('Inserted: 1')
            ->assertSuccessful();

        $log = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $failed->twilio_message_sid)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $log->status);
        $this->assertSame(0, $log->credits_used);
        $this->assertSame('131047: Re-engagement message', $log->error_message);
        $this->assertNull($log->delivered_at);
    }

    #[Test]
    public function it_does_not_duplicate_rows_when_run_twice(): void
    {
        $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT->value,
            'twilio_message_sid' => 'wamid.run-once',
            'sent_at' => now()->subDay(),
        ]);

        $this->artisan('whatsapp:backfill-usage-ledger', ['--execute' => true])
            ->expectsOutputToContain('Inserted: 1')
            ->assertSuccessful();

        $this->artisan('whatsapp:backfill-usage-ledger', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 0')
            ->expectsOutputToContain('Inserted: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        $this->assertSame(1, WhatsAppUsageLog::query()
            ->where('twilio_message_sid', 'wamid.run-once')
            ->count());
    }

    #[Test]
    public function it_does_not_skip_a_recipient_because_another_gym_already_logged_the_same_message_id(): void
    {
        $sharedMessageId = 'wamid.shared-across-gyms';

        // Gym A contributes one eligible candidate with a different id, and an
        // existing ledger row for the shared id from some earlier send.
        $this->createRecipient([
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT->value,
            'twilio_message_sid' => 'wamid.gym-a-only',
            'sent_at' => now()->subDay(),
        ]);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'twilio_message_sid' => $sharedMessageId,
            'recipient' => '+15550009999',
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subDay(),
        ]);

        // Gym B has an unlogged recipient carrying the shared provider message id.
        $otherGym = Gym::factory()->create();
        $otherTemplate = WhatsAppTemplate::factory()->create(['gym_id' => $otherGym->id]);
        $otherMember = GymMember::factory()->create(['gym_id' => $otherGym->id]);
        $otherBroadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $otherGym->id,
            'whatsapp_template_id' => $otherTemplate->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
        ]);

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $otherBroadcast->id,
            'member_id' => $otherMember->id,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT->value,
            'twilio_message_sid' => $sharedMessageId,
            'sent_at' => now()->subDay(),
        ]);

        // Gym A's candidate is eligible and gym B's shared id is eligible for
        // its own gym; the gym A ledger row must not suppress it.
        $this->artisan('whatsapp:backfill-usage-ledger')
            ->expectsOutputToContain('Eligible: 2')
            ->expectsOutputToContain('Inserted: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();
    }

    #[Test]
    public function it_processes_more_recipients_than_one_chunk(): void
    {
        $rows = [];

        for ($i = 0; $i < 501; $i++) {
            $rows[] = [
                'whatsapp_broadcast_id' => $this->broadcast->id,
                'member_id' => $this->member->id,
                'phone_number' => '+1555000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'member_name' => "Member {$i}",
                'status' => WhatsAppBroadcastRecipientStatusEnum::SENT->value,
                'twilio_message_sid' => "wamid.chunk.{$i}",
                'failure_reason' => null,
                'sent_at' => now()->subDay(),
                'delivered_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('whatsapp_broadcast_recipients')->insert($chunk);
        }

        $this->artisan('whatsapp:backfill-usage-ledger', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 501')
            ->expectsOutputToContain('Inserted: 501')
            ->assertSuccessful();

        $this->assertSame(501, WhatsAppUsageLog::query()
            ->where('gym_id', $this->gym->id)
            ->whereNotNull('twilio_message_sid')
            ->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRecipient(array $overrides = []): WhatsAppBroadcastRecipient
    {
        return WhatsAppBroadcastRecipient::factory()->create(array_merge([
            'whatsapp_broadcast_id' => $this->broadcast->id,
            'member_id' => $this->member->id,
        ], $overrides));
    }

    private function createUsageLog(WhatsAppBroadcastRecipient $recipient): WhatsAppUsageLog
    {
        return WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'twilio_message_sid' => $recipient->twilio_message_sid,
            'recipient' => $recipient->phone_number,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'error_message' => null,
            'sent_at' => $recipient->sent_at,
            'delivered_at' => $recipient->delivered_at,
        ]);
    }
}

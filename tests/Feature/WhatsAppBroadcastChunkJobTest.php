<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Jobs\SendMessageChunkJob;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppUsageLog;
use App\Providers\MetaWhatsAppProvider;
use App\Services\Meta\MetaContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WhatsAppBroadcastChunkJobTest extends TestCase
{
    use DatabaseTransactions;

    private WhatsAppBroadcast $broadcast;

    /**
     * @var array{provider_template_id: string, language: string, components: array<mixed>, media_urls: array<mixed>}
     */
    private array $templateData;

    protected function setUp(): void
    {
        parent::setUp();

        $this->broadcast = WhatsAppBroadcast::factory()->create([
            'sent_count' => 0,
            'failed_count' => 0,
            'credits_used' => 0,
        ]);

        $this->templateData = [
            'provider_template_id' => 'test_template',
            'language' => 'en',
            'components' => [],
            'media_urls' => [],
        ];
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * @return array<int, array{id: int, phone_number: string, member_name: string, resolved_variables: array<string, string>}>
     */
    private function createPendingRecipients(int $count): array
    {
        $recipients = [];

        for ($i = 0; $i < $count; $i++) {
            $recipient = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $this->broadcast->id,
                'status' => 'pending',
            ]);

            $recipients[] = [
                'id' => $recipient->id,
                'phone_number' => $recipient->phone_number,
                'member_name' => $recipient->member_name,
                'resolved_variables' => ['name' => 'Test'],
            ];
        }

        return $recipients;
    }

    /**
     * Create a partially-mocked job with a mock provider injected.
     *
     * @param  array<int, array{id: int, phone_number: string, member_name: string, resolved_variables: array<string, string>}>  $recipientChunk
     * @param  array{provider_template_id: string, language: string, components: array<mixed>, media_urls: array<mixed>}  $templateData
     */
    private function createJobWithMockProvider(
        int $broadcastId,
        array $recipientChunk,
        array $templateData,
        int $gymId,
        MockInterface $mockProvider,
        bool $skipCreditDeduction = false,
    ): SendMessageChunkJob {
        // Set up context mock for Meta provider.
        // Return null wabaId/accessToken so sendViaHttpPool() falls back to
        // sendSequential(), which calls sendTemplateMessage() on the provider
        // (preserving existing mock expectations).
        $contextMock = Mockery::mock(MetaContext::class);
        /** @var Mockery\Expectation $e1 */
        $e1 = $contextMock->shouldReceive('getWabaId');
        $e1->andReturn(null);
        /** @var Mockery\Expectation $e2 */
        $e2 = $contextMock->shouldReceive('getAccessToken');
        $e2->andReturn(null);
        /** @var Mockery\Expectation $e3 */
        $e3 = $contextMock->shouldReceive('getPhoneNumberId');
        $e3->andReturn(null);
        /** @var Mockery\Expectation $e4 */
        $e4 = $contextMock->shouldReceive('getApiBaseUrl');
        $e4->andReturn('https://graph.facebook.com/v22.0');

        /** @var Mockery\Expectation $e5 */
        $e5 = $mockProvider->shouldReceive('getContext');
        $e5->andReturn($contextMock);

        /** @var SendMessageChunkJob&MockInterface $job */
        $job = Mockery::mock(
            SendMessageChunkJob::class . '[resolveProvider]',
            [$broadcastId, $recipientChunk, $templateData, $gymId, $skipCreditDeduction],
        );
        $job->shouldAllowMockingProtectedMethods();

        /** @var Mockery\Expectation $e5 */
        $e5 = $job->shouldReceive('resolveProvider');
        $e5->once()->andReturn($mockProvider);

        return $job;
    }

    #[Test]
    public function it_processes_fifty_recipients_and_updates_status_bulk(): void
    {
        $recipients = [];
        for ($i = 0; $i < 5; $i++) {
            $recipient = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $this->broadcast->id,
                'status' => 'pending',
            ]);
            $recipients[] = [
                'id' => $recipient->id,
                'phone_number' => $recipient->phone_number,
                'member_name' => $recipient->member_name,
                'resolved_variables' => ['name' => 'Test'],
            ];
        }

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->times(5)->andReturn(['success' => true, 'message_id' => 'SM123']);

        $job = $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        );

        $job->handle();

        $updatedRecipients = WhatsAppBroadcastRecipient::query()->where('whatsapp_broadcast_id', $this->broadcast->id)->get();
        foreach ($updatedRecipients as $recipient) {
            $this->assertSame('sent', $recipient->status?->value);
        }

        $this->broadcast->refresh();
        $this->assertSame(5, $this->broadcast->sent_count);
    }

    #[Test]
    public function it_uses_single_update_query_for_statuses(): void
    {
        $recipients = [];
        for ($i = 0; $i < 3; $i++) {
            $recipient = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $this->broadcast->id,
                'status' => 'pending',
            ]);
            $recipients[] = [
                'id' => $recipient->id,
                'phone_number' => $recipient->phone_number,
                'member_name' => $recipient->member_name,
                'resolved_variables' => ['name' => 'Test'],
            ];
        }

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->andReturn(['success' => true, 'message_id' => 'SM123']);

        DB::enableQueryLog();

        $job = $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        );

        $job->handle();

        $queryLogs = DB::getQueryLog();
        DB::disableQueryLog();

        $updateQueries = array_filter($queryLogs, function (array $log): bool {
            $sql = (string) $log['query'];

            return str_contains($sql, 'update `whatsapp_broadcast_recipients`')
                || str_contains($sql, 'UPDATE whatsapp_broadcast_recipients');
        });

        $this->assertCount(1, $updateQueries, 'Expected exactly 1 UPDATE query on whatsapp_broadcast_recipients');
    }

    #[Test]
    public function it_handles_partial_failures_gracefully(): void
    {
        $recipients = [];
        for ($i = 0; $i < 3; $i++) {
            $recipient = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $this->broadcast->id,
                'status' => 'pending',
            ]);
            $recipients[] = [
                'id' => $recipient->id,
                'phone_number' => $recipient->phone_number,
                'member_name' => $recipient->member_name,
                'resolved_variables' => ['name' => 'Test'],
            ];
        }

        $callCount = 0;
        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->times(3)->andReturnUsing(function () use (&$callCount): array {
            $callCount++;
            if ($callCount === 2) {
                return ['success' => false, 'error' => 'Invalid recipient phone number'];
            }

            return ['success' => true, 'message_id' => 'SM' . $callCount];
        });

        $job = $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        );

        $job->handle();

        $updatedRecipients = WhatsAppBroadcastRecipient::query()->where('whatsapp_broadcast_id', $this->broadcast->id)
            ->orderBy('id')
            ->get();

        $r0 = $updatedRecipients->get(0);
        $r1 = $updatedRecipients->get(1);
        $r2 = $updatedRecipients->get(2);

        $this->assertNotNull($r0);
        $this->assertNotNull($r1);
        $this->assertNotNull($r2);

        $this->assertSame('sent', $r0->status?->value);
        $this->assertSame('failed', $r1->status?->value);
        $this->assertSame('sent', $r2->status?->value);

        $this->assertNotNull($r1->failure_reason);
        $this->assertNull($r0->failure_reason);
        $this->assertNull($r2->failure_reason);
    }

    #[Test]
    public function it_records_accepted_sends_in_the_usage_log(): void
    {
        $recipients = $this->createPendingRecipients(2);

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->twice()->andReturnUsing(fn (string $to): array => [
            'success' => true,
            'message_id' => 'wamid.' . md5($to),
        ]);

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        )->handle();

        $logs = WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->get();

        $this->assertCount(2, $logs);

        foreach ($recipients as $recipient) {
            $log = $logs->firstWhere('recipient', $recipient['phone_number']);
            $this->assertNotNull($log, 'Missing usage log for accepted recipient.');

            $this->assertSame($this->broadcast->gym_id, $log->gym_id);
            $this->assertSame($this->broadcast->whatsapp_template_id, $log->whatsapp_template_id);
            $this->assertSame('wamid.' . md5($recipient['phone_number']), $log->twilio_message_sid);
            $this->assertSame(1, $log->credits_used);
            $this->assertEquals(0, (float) $log->twilio_cost);
            $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $log->status);
            $this->assertNotNull($log->sent_at);

            $storedRecipient = WhatsAppBroadcastRecipient::query()->find($recipient['id']);
            $this->assertNotNull($storedRecipient?->sent_at);
            $this->assertSame(
                $storedRecipient->sent_at->toDateTimeString(),
                $log->sent_at->toDateTimeString(),
                'Usage log sent_at must be the chunk send time.',
            );
        }
    }

    #[Test]
    public function it_records_failed_sends_with_zero_credits_and_the_sanitized_error(): void
    {
        $recipients = $this->createPendingRecipients(2);
        $failedPhone = $recipients[1]['phone_number'];

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->twice()->andReturnUsing(fn (string $to): array => $to === $failedPhone
            ? ['success' => false, 'error' => 'Invalid recipient phone number']
            : ['success' => true, 'message_id' => 'wamid.accepted']);

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        )->handle();

        $failedLog = WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->where('status', WhatsAppUsageLogStatusEnum::FAILED->value)
            ->first();

        $this->assertNotNull($failedLog);
        $this->assertNull($failedLog->twilio_message_sid);
        $this->assertSame($failedPhone, $failedLog->recipient);
        $this->assertSame(0, $failedLog->credits_used);
        $this->assertSame('Invalid recipient phone number', $failedLog->error_message);
        $this->assertSame($this->broadcast->whatsapp_template_id, $failedLog->whatsapp_template_id);

        $this->assertSame(1, WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->where('status', WhatsAppUsageLogStatusEnum::SENT->value)
            ->count());
    }

    #[Test]
    public function it_does_not_duplicate_usage_logs_when_the_same_chunk_is_rerun(): void
    {
        $recipients = $this->createPendingRecipients(2);
        $failedPhone = $recipients[1]['phone_number'];

        $providerFactory = function () use ($failedPhone): MockInterface {
            $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
            /** @var Mockery\Expectation $exp */
            $exp = $mockProvider->shouldReceive('sendTemplateMessage');
            $exp->twice()->andReturnUsing(fn (string $to): array => $to === $failedPhone
                ? ['success' => false, 'error' => 'Invalid recipient phone number']
                : ['success' => true, 'message_id' => 'wamid.accepted']);

            return $mockProvider;
        };

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $providerFactory(),
        )->handle();

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $providerFactory(),
        )->handle();

        $this->assertSame(1, WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->where('status', WhatsAppUsageLogStatusEnum::SENT->value)
            ->count());
        $this->assertSame(1, WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->where('status', WhatsAppUsageLogStatusEnum::FAILED->value)
            ->count());
        $this->assertSame(2, WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->count());
    }

    #[Test]
    public function it_does_not_duplicate_accepted_usage_logs_without_a_provider_message_id_when_the_same_chunk_is_rerun(): void
    {
        $recipients = $this->createPendingRecipients(2);

        $providerFactory = function (): MockInterface {
            $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
            /** @var Mockery\Expectation $exp */
            $exp = $mockProvider->shouldReceive('sendTemplateMessage');
            $exp->andReturn(['success' => true, 'message_id' => null]);

            return $mockProvider;
        };

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $providerFactory(),
        )->handle();

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $providerFactory(),
        )->handle();

        $this->assertSame(2, WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->whereNull('twilio_message_sid')
            ->count());
    }

    #[Test]
    public function it_deduplicates_usage_logs_by_provider_message_id(): void
    {
        $recipients = $this->createPendingRecipients(2);

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->twice()->andReturn(['success' => true, 'message_id' => 'wamid.shared']);

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        )->handle();

        $this->assertSame(1, WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->where('twilio_message_sid', 'wamid.shared')
            ->count());
    }

    #[Test]
    public function it_does_not_duplicate_usage_logs_already_written_by_the_twilio_messaging_service(): void
    {
        $recipients = $this->createPendingRecipients(1);
        $phone = $recipients[0]['phone_number'];

        $existingLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $this->broadcast->gym_id,
            'whatsapp_template_id' => $this->broadcast->whatsapp_template_id,
            'twilio_message_sid' => 'SMtwilio123',
            'recipient' => $phone,
            'credits_used' => 1,
            'twilio_cost' => 0.15,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->once()->andReturn(['success' => true, 'message_id' => 'SMtwilio123']);

        $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        )->handle();

        $this->assertSame(1, WhatsAppUsageLog::query()
            ->where('gym_id', $this->broadcast->gym_id)
            ->where('twilio_message_sid', 'SMtwilio123')
            ->count());

        $existingLog->refresh();
        $this->assertEquals(0.15, (float) $existingLog->twilio_cost);
    }

    #[Test]
    public function it_dispatches_on_broadcast_queue(): void
    {
        $job = new SendMessageChunkJob(
            broadcastId: 1,
            recipientChunk: [],
            templateData: $this->templateData,
            gymId: 1,
        );

        $this->assertSame('broadcast', $job->queue);
    }

    #[Test]
    public function it_accepts_skip_credit_deduction_parameter(): void
    {
        $job = new SendMessageChunkJob(
            broadcastId: 1,
            recipientChunk: [],
            templateData: $this->templateData,
            gymId: 1,
            skipCreditDeduction: true,
        );

        $this->assertTrue($job->skipCreditDeduction);

        $jobDefault = new SendMessageChunkJob(
            broadcastId: 1,
            recipientChunk: [],
            templateData: $this->templateData,
            gymId: 1,
        );

        $this->assertFalse($jobDefault->skipCreditDeduction);
    }

    #[Test]
    public function it_performs_bounded_member_queries_for_consent_recheck(): void
    {
        $recipients = [];
        for ($i = 0; $i < 3; $i++) {
            $recipient = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $this->broadcast->id,
                'status' => 'pending',
            ]);
            $recipients[] = [
                'id' => $recipient->id,
                'phone_number' => $recipient->phone_number,
                'member_name' => $recipient->member_name,
                'resolved_variables' => ['name' => 'Test'],
            ];
        }

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Mockery\Expectation $exp */
        $exp = $mockProvider->shouldReceive('sendTemplateMessage');
        $exp->andReturn(['success' => true, 'message_id' => 'SM123']);

        DB::enableQueryLog();

        $job = $this->createJobWithMockProvider(
            broadcastId: $this->broadcast->id,
            recipientChunk: $recipients,
            templateData: $this->templateData,
            gymId: $this->broadcast->gym_id,
            mockProvider: $mockProvider,
        );

        $job->handle();

        $queryLogs = DB::getQueryLog();
        DB::disableQueryLog();

        $memberQueries = array_filter($queryLogs, function (array $log): bool {
            $sql = (string) $log['query'];

            return str_contains($sql, 'gym_members');
        });

        // The send path performs a single, bounded consent re-check (TOCTOU) against
        // gym_members for the whole chunk. It must NOT issue per-recipient (N+1) queries.
        $this->assertLessThanOrEqual(1, count($memberQueries), 'Expected at most one gym_members query (single TOCTOU consent re-check, not per-recipient)');
    }
}

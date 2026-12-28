<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppPhoneNumberTypesEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Jobs\PublishWhatsAppStats;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppPhoneNumber;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use ArrayObject;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class ReconcileWhatsAppDeliveryStatusCommandTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const RECIPIENT_PHONE = '+919876543210';

    private const PHONE_NUMBER_ID = 'reconcile_phone_number_id';

    #[Test]
    public function it_reports_counts_without_writing_or_calling_the_provider_by_default(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);

        ['usageLog' => $sentLog] = $this->createSendScenario($gym, 'wamid.reconcile.dryrun001');

        WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => null,
            'twilio_message_sid' => null,
            'recipient' => self::RECIPIENT_PHONE,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'error_message' => null,
            'sent_at' => now()->subHour(),
        ]);

        $terminal = $this->createSendScenario($gym, 'wamid.reconcile.terminal001');
        $terminal['usageLog']->update([
            'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'delivered_at' => now()->subMinutes(30),
        ]);
        $terminal['recipient']->update([
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'delivered_at' => now()->subMinutes(30),
        ]);

        Http::fake();
        Queue::fake();

        $this->artisan('whatsapp:reconcile-delivery-status')
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        Http::assertNothingSent();
        Queue::assertNothingPushed();

        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $sentLog->fresh()->status);
        $this->assertNull($sentLog->fresh()->delivered_at);
    }

    #[Test]
    public function it_skips_missing_ids_unknown_ids_api_failures_and_terminal_rows_with_masked_diagnostics(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $unknownId = 'wamid.reconcile.unknown001';
        $apiFailureId = 'wamid.reconcile.apifail001';
        $terminalId = 'wamid.reconcile.terminal01';
        $failedId = 'wamid.reconcile.failed0001';

        ['usageLog' => $unknownLog] = $this->createSendScenario($gym, $unknownId);
        ['usageLog' => $apiFailureLog] = $this->createSendScenario($gym, $apiFailureId);
        ['usageLog' => $terminalLog, 'recipient' => $terminalRecipient] = $this->createSendScenario($gym, $terminalId);
        ['usageLog' => $failedLog, 'recipient' => $failedRecipient] = $this->createSendScenario($gym, $failedId);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => null,
            'twilio_message_sid' => null,
            'recipient' => self::RECIPIENT_PHONE,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subDay(),
        ]);

        $terminalDeliveredAt = now()->subMinutes(15)->startOfSecond();

        Http::fake(function (ClientRequest $request) use (
            $unknownId,
            $apiFailureId,
            $terminalId,
            $failedId,
            $terminalLog,
            $terminalRecipient,
            $terminalDeliveredAt,
        ) {
            $url = $request->url();

            if (str_contains($url, $unknownId)) {
                return Http::response([
                    'error' => ['message' => "Message {$unknownId} for " . self::RECIPIENT_PHONE . ' was not found'],
                ], 404);
            }

            if (str_contains($url, $apiFailureId)) {
                return Http::response([
                    'error' => ['message' => 'Meta service temporarily unavailable'],
                ], 500);
            }

            if (str_contains($url, $terminalId)) {
                $terminalLog->update([
                    'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
                    'delivered_at' => $terminalDeliveredAt,
                ]);
                $terminalRecipient->update([
                    'status' => WhatsAppBroadcastRecipientStatusEnum::READ,
                    'delivered_at' => $terminalDeliveredAt,
                ]);

                return Http::response($this->messageHistoryResponse($terminalId, [
                    ['delivery_status' => 'DELIVERED', 'timestamp' => '1767225600'],
                ]), 200);
            }

            if (str_contains($url, $failedId)) {
                return Http::response($this->messageHistoryResponse($failedId, [
                    [
                        'delivery_status' => 'FAILED',
                        'timestamp' => '1767225600',
                        'error_description' => 'Message undeliverable',
                    ],
                ]), 200);
            }

            return Http::response(['error' => ['message' => 'unexpected request']], 500);
        });

        Queue::fake();
        $records = $this->captureLogs();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 4')
            ->expectsOutputToContain('Changed: 1')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 4')
            ->assertSuccessful();

        $unknownLog->refresh();
        $apiFailureLog->refresh();
        $terminalLog->refresh();
        $terminalRecipient->refresh();
        $failedLog->refresh();
        $failedRecipient->refresh();

        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $unknownLog->status);
        $this->assertNull($unknownLog->delivered_at);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $apiFailureLog->status);
        $this->assertNull($apiFailureLog->delivered_at);
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $terminalLog->status);
        $this->assertSame($terminalDeliveredAt->toDateTimeString(), $terminalLog->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::READ, $terminalRecipient->status);
        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $failedLog->status);
        $this->assertSame('Message undeliverable', $failedLog->error_message);
        $this->assertNull($failedLog->delivered_at);
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::FAILED, $failedRecipient->status);
        $this->assertSame('Message undeliverable', $failedRecipient->failure_reason);

        Queue::assertPushed(
            PublishWhatsAppStats::class,
            fn (PublishWhatsAppStats $job): bool => $job->gymId === $gym->id,
        );

        $skipped = $this->skippedDiagnostics($records);

        $this->assertCount(4, $skipped);

        $byReason = collect($skipped)->keyBy(fn (array $record): string => (string) ($record['context']['reason'] ?? ''));

        $this->assertTrue($byReason->has('missing_provider_message_id'));
        $this->assertTrue($byReason->has('unknown_message_id'));
        $this->assertTrue($byReason->has('provider_api_error'));
        $this->assertTrue($byReason->has('terminal_status'));

        foreach ($skipped as $record) {
            $context = $record['context'];

            $this->assertSame($gym->id, $context['gym_id'] ?? null);
            $this->assertFalse($context['changed'] ?? null);
            $this->assertSame('skipped', $context['outcome'] ?? null);
            $this->assertArrayHasKey('status', $context);
            $this->assertArrayHasKey('message_id', $context);

            if ($context['message_id'] !== null) {
                $this->assertStringContainsString('*', (string) $context['message_id']);
            }
        }

        $terminalRecord = $byReason->get('terminal_status');
        $this->assertSame('delivered', $terminalRecord['context']['status'] ?? null);
        $this->assertSame('delivered', $terminalRecord['context']['current_status'] ?? null);

        $this->assertLogsContainNoRawIdentifiersOrPhoneNumbers($records, [
            $unknownId,
            $apiFailureId,
            $terminalId,
            $failedId,
            self::RECIPIENT_PHONE,
            '+919876543210',
            'reconcile_meta_token',
        ]);
    }

    #[Test]
    public function it_skips_unsupported_provider_statuses_with_masked_diagnostics_without_counting_unchanged(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $messageId = 'wamid.reconcile.oddstatus1';
        ['usageLog' => $usageLog, 'recipient' => $recipient] = $this->createSendScenario($gym, $messageId);

        Http::fake(function () use ($messageId) {
            return Http::response($this->messageHistoryResponse($messageId, [
                ['delivery_status' => '  FuTuRe_MeTa_StAtUs  ', 'timestamp' => '1767225600'],
            ]), 200);
        });

        Queue::fake();
        $records = $this->captureLogs();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        $usageLog->refresh();
        $recipient->refresh();

        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->status);
        $this->assertNull($usageLog->delivered_at);
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::SENT, $recipient->status);
        $this->assertNull($recipient->delivered_at);
        Queue::assertNothingPushed();

        $skipped = $this->skippedDiagnostics($records);
        $this->assertCount(1, $skipped);
        $this->assertSame('unsupported_status', $skipped[0]['context']['reason'] ?? null);
        $this->assertSame('future_meta_status', $skipped[0]['context']['status'] ?? null);
        $this->assertSame('skipped', $skipped[0]['context']['outcome'] ?? null);
        $this->assertFalse($skipped[0]['context']['changed'] ?? null);
        $this->assertStringContainsString('*', (string) ($skipped[0]['context']['message_id'] ?? ''));
        $this->assertLogsContainNoRawIdentifiersOrPhoneNumbers($records, [
            $messageId,
            self::RECIPIENT_PHONE,
        ]);
    }

    #[Test]
    public function it_skips_a_blank_provider_status_with_a_masked_diagnostic(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $messageId = 'wamid.reconcile.blankstatus';
        ['usageLog' => $usageLog] = $this->createSendScenario($gym, $messageId);

        Http::fake(function () use ($messageId) {
            return Http::response($this->messageHistoryResponse($messageId, [
                ['delivery_status' => '   ', 'timestamp' => '1767225600'],
            ]), 200);
        });

        Queue::fake();
        $records = $this->captureLogs();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        $usageLog->refresh();
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->status);
        Queue::assertNothingPushed();

        $skipped = $this->skippedDiagnostics($records);
        $this->assertCount(1, $skipped);
        $this->assertSame('blank_provider_status', $skipped[0]['context']['reason'] ?? null);
        $this->assertSame('skipped', $skipped[0]['context']['outcome'] ?? null);
        $this->assertFalse($skipped[0]['context']['changed'] ?? null);
        $this->assertStringContainsString('*', (string) ($skipped[0]['context']['message_id'] ?? ''));
        $this->assertLogsContainNoRawIdentifiersOrPhoneNumbers($records, [
            $messageId,
            self::RECIPIENT_PHONE,
        ]);
    }

    #[Test]
    public function it_skips_message_history_entries_for_another_message_id_as_unknown_message_id(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $messageId = 'wamid.reconcile.requested01';
        $otherMessageId = 'wamid.reconcile.other00001';
        ['usageLog' => $usageLog] = $this->createSendScenario($gym, $messageId);

        Http::fake(function () use ($otherMessageId) {
            return Http::response($this->messageHistoryResponse($otherMessageId, [
                ['delivery_status' => 'DELIVERED', 'timestamp' => '1767225600'],
            ]), 200);
        });

        Queue::fake();
        $records = $this->captureLogs();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->fresh()->status);
        Queue::assertNothingPushed();

        $skipped = $this->skippedDiagnostics($records);
        $this->assertCount(1, $skipped);
        $this->assertSame('unknown_message_id', $skipped[0]['context']['reason'] ?? null);
        $this->assertSame(404, $skipped[0]['context']['status_code'] ?? null);
        $this->assertSame('skipped', $skipped[0]['context']['outcome'] ?? null);
        $this->assertStringContainsString('*', (string) ($skipped[0]['context']['message_id'] ?? ''));
        $this->assertLogsContainNoRawIdentifiersOrPhoneNumbers($records, [
            $messageId,
            $otherMessageId,
            self::RECIPIENT_PHONE,
        ]);
    }

    #[Test]
    public function it_ignores_zero_and_negative_provider_timestamps_and_falls_back_to_processing_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 12:00:00'));

        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $negativeTimestampId = 'wamid.reconcile.negativets1';
        $zeroTimestampId = 'wamid.reconcile.zerots00001';
        ['usageLog' => $negativeLog, 'recipient' => $negativeRecipient] = $this->createSendScenario($gym, $negativeTimestampId);
        ['usageLog' => $zeroLog, 'recipient' => $zeroRecipient] = $this->createSendScenario($gym, $zeroTimestampId);

        Http::fake(function (ClientRequest $request) use ($negativeTimestampId, $zeroTimestampId) {
            $messageId = (string) ($this->messageHistoryQuery($request)['message_id'] ?? '');

            if ($messageId === $negativeTimestampId) {
                return Http::response($this->messageHistoryResponse($messageId, [
                    ['delivery_status' => 'DELIVERED', 'timestamp' => '-100'],
                ]), 200);
            }

            if ($messageId === $zeroTimestampId) {
                return Http::response($this->messageHistoryResponse($messageId, [
                    ['delivery_status' => 'DELIVERED', 'timestamp' => '0'],
                ]), 200);
            }

            return Http::response(['error' => ['message' => 'unexpected request']], 500);
        });

        Queue::fake();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 2')
            ->expectsOutputToContain('Changed: 2')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $processingTime = '2026-12-27 12:00:00';

        $negativeLog->refresh();
        $negativeRecipient->refresh();
        $zeroLog->refresh();
        $zeroRecipient->refresh();

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $negativeLog->status);
        $this->assertSame($processingTime, $negativeLog->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $negativeRecipient->status);
        $this->assertSame($processingTime, $negativeRecipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $zeroLog->status);
        $this->assertSame($processingTime, $zeroLog->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $zeroRecipient->status);
        $this->assertSame($processingTime, $zeroRecipient->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function it_bounds_missing_provider_id_scanning_and_diagnostics_by_limit(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);

        for ($index = 1; $index <= 4; $index++) {
            WhatsAppUsageLog::query()->create([
                'gym_id' => $gym->id,
                'whatsapp_template_id' => null,
                'twilio_message_sid' => null,
                'recipient' => self::RECIPIENT_PHONE,
                'credits_used' => 1,
                'twilio_cost' => 0,
                'status' => WhatsAppUsageLogStatusEnum::SENT,
                'sent_at' => now()->subHours($index),
            ]);
        }

        ['usageLog' => $eligibleLog] = $this->createSendScenario($gym, 'wamid.reconcile.limited001');

        Http::fake();
        Queue::fake();
        $records = $this->captureLogs();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--limit' => 2])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 2')
            ->assertSuccessful();

        $skipped = $this->skippedDiagnostics($records);
        $this->assertCount(2, $skipped);

        foreach ($skipped as $record) {
            $this->assertSame('missing_provider_message_id', $record['context']['reason'] ?? null);
            $this->assertSame('skipped', $record['context']['outcome'] ?? null);
        }

        $this->assertSame(
            5,
            WhatsAppUsageLog::query()
                ->where('gym_id', $gym->id)
                ->where('status', WhatsAppUsageLogStatusEnum::SENT->value)
                ->count(),
        );
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $eligibleLog->fresh()->status);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_fetches_meta_status_updates_both_records_and_requests_the_realtime_refresh(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $messageId = 'wamid.reconcile.meta000001';
        ['usageLog' => $usageLog, 'recipient' => $recipient] = $this->createSendScenario($gym, $messageId);
        $eventTimestamp = 1767225600;

        Http::fake(function (ClientRequest $request) use ($messageId, $eventTimestamp) {
            return Http::response($this->messageHistoryResponse($messageId, [
                ['delivery_status' => 'DELIVERED', 'timestamp' => (string) $eventTimestamp],
                ['delivery_status' => 'SENT', 'timestamp' => (string) ($eventTimestamp - 60)],
            ]), 200);
        });

        Queue::fake();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 1')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $deliveredAt = Carbon::createFromTimestamp($eventTimestamp)->toDateTimeString();

        $usageLog->refresh();
        $recipient->refresh();

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());

        Queue::assertPushed(
            PublishWhatsAppStats::class,
            fn (PublishWhatsAppStats $job): bool => $job->gymId === $gym->id,
        );

        Http::assertSent(fn (ClientRequest $request): bool => $this->isMetaMessageHistoryRequest($request, $messageId)
            && $request->hasHeader('Authorization', 'Bearer reconcile_meta_token'));
    }

    #[Test]
    public function it_fetches_twilio_message_resource_updates_both_records_and_uses_provider_event_time(): void
    {
        $authToken = 'twilio-secret-token';

        Config::set('services.twilio.master_sid', 'ACreconcilermaster000000000000001');
        Config::set('services.twilio.master_token', 'master-secret-token');
        Config::set('services.twilio.use_sandbox', false);

        $gym = $this->createGym(WhatsAppProviderTypeEnum::TWILIO);
        $accountSid = 'ACreconcile' . str_pad((string) $gym->id, 23, '0', STR_PAD_LEFT);
        $messageId = 'SMreconciletwilio0000000000000001';
        ['usageLog' => $usageLog, 'recipient' => $recipient] = $this->createSendScenario($gym, $messageId);
        $eventTime = '2026-12-20T10:15:30+00:00';

        Http::fake(function (ClientRequest $request) use ($messageId, $eventTime) {
            return Http::response([
                'sid' => $messageId,
                'status' => 'delivered',
                'error_code' => null,
                'error_message' => null,
                'date_updated' => $eventTime,
            ], 200);
        });

        Queue::fake();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 1')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $deliveredAt = Carbon::parse($eventTime)->toDateTimeString();

        $usageLog->refresh();
        $recipient->refresh();

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());

        Queue::assertPushed(
            PublishWhatsAppStats::class,
            fn (PublishWhatsAppStats $job): bool => $job->gymId === $gym->id,
        );

        Http::assertSent(function (ClientRequest $request) use ($accountSid, $messageId, $authToken): bool {
            return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/'
                . $accountSid
                . '/Messages/'
                . $messageId
                . '.json'
                && $request->hasHeader('Authorization', 'Basic ' . base64_encode($accountSid . ':' . $authToken));
        });
    }

    /**
     * @return ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>
     */
    private function captureLogs(): ArrayObject
    {
        $records = new ArrayObject();

        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
            Log::shouldReceive($level)->andReturnUsing(
                function (...$args) use ($records, $level): void {
                    $records->append([
                        'level' => $level,
                        'message' => (string) ($args[0] ?? ''),
                        'context' => is_array($args[1] ?? null) ? $args[1] : [],
                    ]);
                },
            );
        }

        return $records;
    }

    /**
     * @param  ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>  $records
     * @return array<int, array{level: string, message: string, context: array<string, mixed>}>
     */
    private function skippedDiagnostics(ArrayObject $records): array
    {
        $skipped = [];

        foreach ($records as $record) {
            if ($record['message'] === 'WhatsApp delivery status reconciliation skipped') {
                $skipped[] = $record;
            }
        }

        return $skipped;
    }

    /**
     * @param  ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>  $records
     * @param  array<int, string>  $forbidden
     */
    private function assertLogsContainNoRawIdentifiersOrPhoneNumbers(ArrayObject $records, array $forbidden): void
    {
        $encoded = json_encode($records->getArrayCopy());

        $this->assertIsString($encoded);

        foreach ($forbidden as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }

    #[Test]
    public function it_is_idempotent_on_a_second_execute_and_preserves_the_first_delivered_timestamp(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $messageId = 'wamid.reconcile.idempotent1';
        ['usageLog' => $usageLog, 'recipient' => $recipient] = $this->createSendScenario($gym, $messageId);
        $eventTimestamp = 1767225600;

        Http::fake(function () use ($messageId, $eventTimestamp) {
            return Http::response($this->messageHistoryResponse($messageId, [
                ['delivery_status' => 'DELIVERED', 'timestamp' => (string) $eventTimestamp],
            ]), 200);
        });

        Queue::fake();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 1')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $usageLog->refresh();
        $deliveredAt = $usageLog->delivered_at?->toDateTimeString();

        $this->assertNotNull($deliveredAt);

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 0')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        Http::assertSentCount(1);
        Queue::assertPushed(PublishWhatsAppStats::class, 1);
        $this->assertSame($deliveredAt, $usageLog->fresh()->delivered_at?->toDateTimeString());
        $this->assertSame($deliveredAt, $recipient->fresh()->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function it_treats_a_provider_sent_status_as_unchanged_without_downgrading_state_or_publishing(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $messageId = 'wamid.reconcile.latesent01';
        ['usageLog' => $usageLog, 'recipient' => $recipient] = $this->createSendScenario($gym, $messageId);
        $deliveredAt = now()->subMinutes(20)->startOfSecond();

        $recipient->update([
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'delivered_at' => $deliveredAt,
        ]);

        Http::fake(function () use ($messageId) {
            return Http::response($this->messageHistoryResponse($messageId, [
                ['delivery_status' => 'SENT', 'timestamp' => '1767226200'],
            ]), 200);
        });

        Queue::fake();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 1')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $usageLog->refresh();
        $recipient->refresh();

        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->status);
        $this->assertNull($usageLog->delivered_at);
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt->toDateTimeString(), $recipient->delivered_at?->toDateTimeString());
        Queue::assertNothingPushed();
    }

    #[Test]
    public function it_bounds_work_by_gym_since_and_limit_in_deterministic_order(): void
    {
        $gymA = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        $gymB = $this->createGym(WhatsAppProviderTypeEnum::WABA);

        $oldId = 'wamid.reconcile.old0000001';
        $middleId = 'wamid.reconcile.mid0000001';
        $newestId = 'wamid.reconcile.new0000001';
        $otherGymId = 'wamid.reconcile.othergym01';

        ['usageLog' => $oldLog] = $this->createSendScenario($gymA, $oldId, now()->subDays(10));
        ['usageLog' => $middleLog, 'recipient' => $middleRecipient] = $this->createSendScenario($gymA, $middleId, now()->subDays(5));
        ['usageLog' => $newestLog] = $this->createSendScenario($gymA, $newestId, now()->subDay());
        ['usageLog' => $otherGymLog] = $this->createSendScenario($gymB, $otherGymId, now()->subDay());

        Http::fake(function (ClientRequest $request) {
            $query = $this->messageHistoryQuery($request);
            $messageId = (string) ($query['message_id'] ?? '');
            $status = str_contains($messageId, 'mid0000001') ? 'DELIVERED' : 'READ';

            return Http::response($this->messageHistoryResponse($messageId, [
                ['delivery_status' => $status, 'timestamp' => '1767225600'],
            ]), 200);
        });

        Queue::fake();

        $this->artisan('whatsapp:reconcile-delivery-status', [
            '--execute' => true,
            '--gym' => $gymA->id,
            '--since' => now()->subDays(7)->toDateTimeString(),
            '--limit' => 1,
        ])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 1')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $request): bool => $this->isMetaMessageHistoryRequest($request, $middleId));

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $middleLog->fresh()->status);
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $middleRecipient->fresh()->status);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $oldLog->fresh()->status);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $newestLog->fresh()->status);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $otherGymLog->fresh()->status);

        Queue::assertPushed(
            PublishWhatsAppStats::class,
            fn (PublishWhatsAppStats $job): bool => $job->gymId === $gymA->id,
        );
        Queue::assertNotPushed(
            PublishWhatsAppStats::class,
            fn (PublishWhatsAppStats $job): bool => $job->gymId === $gymB->id,
        );
    }

    #[Test]
    public function it_skips_meta_rows_with_masked_diagnostics_when_phone_number_id_is_missing(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA, withPhoneNumber: false);
        $messageId = 'wamid.reconcile.nophone0001';
        ['usageLog' => $usageLog, 'recipient' => $recipient] = $this->createSendScenario($gym, $messageId);

        Http::fake();
        Queue::fake();
        $records = $this->captureLogs();

        $this->artisan('whatsapp:reconcile-delivery-status', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Changed: 0')
            ->expectsOutputToContain('Unchanged: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        Http::assertNothingSent();
        Queue::assertNothingPushed();

        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->fresh()->status);
        $this->assertNull($usageLog->fresh()->delivered_at);
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::SENT, $recipient->fresh()->status);
        $this->assertNull($recipient->fresh()->delivered_at);

        $skipped = $this->skippedDiagnostics($records);
        $this->assertCount(1, $skipped);
        $this->assertSame('provider_api_error', $skipped[0]['context']['reason'] ?? null);
        $this->assertSame('skipped', $skipped[0]['context']['outcome'] ?? null);
        $this->assertFalse($skipped[0]['context']['changed'] ?? null);
        $this->assertSame('Phone number not configured', $skipped[0]['context']['error'] ?? null);
        $this->assertStringContainsString('*', (string) ($skipped[0]['context']['message_id'] ?? ''));
        $this->assertLogsContainNoRawIdentifiersOrPhoneNumbers($records, [
            $messageId,
            self::RECIPIENT_PHONE,
        ]);
    }

    #[Test]
    public function it_reports_skip_reasons_and_actionable_guidance_when_meta_history_is_empty(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        ['usageLog' => $usageLog] = $this->createSendScenario($gym, 'wamid.reconcile.emptyhistory001');

        Http::fake([
            '*/message_history*' => Http::response(['data' => []], 200),
        ]);

        $exitCode = Artisan::call('whatsapp:reconcile-delivery-status', [
            '--gym' => $gym->id,
            '--execute' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Eligible: 1', $output);
        $this->assertStringContainsString('Skipped: 1', $output);
        $this->assertStringContainsString('Skipped by reason: unknown_message_id=1', $output);
        $this->assertStringContainsString('Meta message history returned no entries', $output);
        $this->assertStringContainsString('messages', $output);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->fresh()->status);
        $this->assertNull($usageLog->fresh()->delivered_at);
    }

    #[Test]
    public function it_reports_actionable_guidance_when_local_connection_errors_block_provider_lookup(): void
    {
        $gym = $this->createGym(WhatsAppProviderTypeEnum::WABA);
        ['usageLog' => $usageLog] = $this->createSendScenario($gym, 'wamid.reconcile.connection001');

        Http::fake(function (): never {
            throw new \Illuminate\Http\Client\ConnectionException('getaddrinfo for redis failed');
        });

        $exitCode = Artisan::call('whatsapp:reconcile-delivery-status', [
            '--gym' => $gym->id,
            '--execute' => true,
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Skipped by reason: provider_api_error=1', $output);
        $this->assertStringContainsString('local connection error', $output);
        $this->assertStringContainsString('REDIS_HOST', $output);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->fresh()->status);
    }

    private function createGym(WhatsAppProviderTypeEnum $providerType, bool $withPhoneNumber = true): Gym
    {
        $gym = Gym::factory()->create();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => $providerType,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'meta_access_token' => 'reconcile_meta_token',
            'waba_id' => 'reconcile_waba',
            'twilio_account_sid' => 'ACreconcile' . str_pad((string) $gym->id, 23, '0', STR_PAD_LEFT),
            'twilio_auth_token' => 'twilio-secret-token',
        ]);

        if ($withPhoneNumber) {
            WhatsAppPhoneNumber::query()->create([
                'whatsapp_account_id' => $account->id,
                'waba_phone_number_id' => self::PHONE_NUMBER_ID,
                'phone_number' => '+9198' . str_pad((string) $gym->id, 8, '0', STR_PAD_LEFT),
                'country_code' => 'IN',
                'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
                'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
            ]);
        }

        return $gym;
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    private function messageHistoryResponse(string $messageId, array $events): array
    {
        return [
            'data' => [
                [
                    'message_id' => $messageId,
                    'events' => [
                        'data' => $events,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function messageHistoryQuery(ClientRequest $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return is_array($query) ? $query : [];
    }

    private function isMetaMessageHistoryRequest(ClientRequest $request, string $messageId): bool
    {
        $expectedPrefix = 'https://graph.facebook.com/'
            . config('services.whatsapp.api_version')
            . '/'
            . self::PHONE_NUMBER_ID
            . '/message_history?';

        if (! str_starts_with($request->url(), $expectedPrefix)) {
            return false;
        }

        $query = $this->messageHistoryQuery($request);

        return ($query['message_id'] ?? null) === $messageId
            && ($query['fields'] ?? null) === 'id,message_id,events{delivery_status,timestamp,error_description}'
            && (string) ($query['limit'] ?? '') === '25';
    }

    /**
     * @return array{usageLog: WhatsAppUsageLog, recipient: WhatsAppBroadcastRecipient}
     */
    private function createSendScenario(Gym $gym, string $messageId, ?Carbon $sentAt = null): array
    {
        $sentAt ??= now()->subDay();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
        ]);

        $recipient = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'phone_number' => self::RECIPIENT_PHONE,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => $messageId,
            'sent_at' => $sentAt,
            'delivered_at' => null,
        ]);

        $usageLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => $messageId,
            'recipient' => self::RECIPIENT_PHONE,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => $sentAt,
            'delivered_at' => null,
        ]);

        return ['usageLog' => $usageLog, 'recipient' => $recipient];
    }
}

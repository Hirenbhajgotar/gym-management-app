<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\WhatsAppAccountStateChangeKindEnum;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Jobs\ImportDefaultWhatsAppTemplatesJob;
use App\Jobs\ImportWhatsAppTemplatesJob;
use App\Jobs\SyncWabaStatus;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use App\Services\WhatsApp\MetaAccountStateIngestion;
use App\ValueObjects\WhatsApp\MetaAccountStateChange;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\Expectation;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class SyncWabaStatusTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use ReusesMigratedTestDatabase;

    #[Test]
    public function it_successfully_syncs_waba_status_and_triggers_phone_number_sync(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);

        /** @var Expectation $expectation1 */
        $expectation1 = $providerMock->shouldReceive('getWabaDetails');
        $expectation1
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => $wabaId,
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                    'business_verification_status' => 'VERIFIED',
                ],
            ]);

        /** @var Expectation $expectation2 */
        $expectation2 = $providerMock->shouldReceive('syncWabaPhoneNumbers');
        $expectation2
            ->with($gymId, $wabaId, $token)
            ->once()
            ->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gymId, $providerMock);

        $job = new SyncWabaStatus($account->id);
        $job->handle();

        $account->refresh();
        $this->assertEquals(WhatsAppAccountStatusEnum::ACTIVE, $account->status);
        $this->assertEquals(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        $this->assertEquals('FitZone WABA', $account->waba_name);
        $this->assertNotNull($account->waba_status_synced_at);
        $this->assertNotNull($account->status_synced_at);
        $this->assertNotNull($account->verification_status_synced_at);

        WhatsAppProviderFactory::clearTestProviders();
    }

    #[Test]
    public function it_dispatches_the_default_template_import_when_status_sync_activates_and_verifies_the_account(): void
    {
        Queue::fake();

        $gym = Gym::factory()->create();
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);

        $providerMock->shouldReceive('getWabaDetails')
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => $wabaId,
                    'name' => 'FitZone WABA',
                    'status' => 'APPROVED',
                    'business_verification_status' => 'verified',
                ],
            ]);

        $providerMock->shouldReceive('syncWabaPhoneNumbers')
            ->with($gym->id, $wabaId, $token)
            ->once()
            ->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gym->id, $providerMock);

        try {
            $job = new SyncWabaStatus($account->id);
            $job->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }

        Queue::assertPushed(ImportDefaultWhatsAppTemplatesJob::class, function (ImportDefaultWhatsAppTemplatesJob $job) use ($gym): bool {
            return $job->gymId === $gym->id;
        });
        Queue::assertNotPushed(ImportWhatsAppTemplatesJob::class);
    }

    #[Test]
    public function it_skips_execution_when_account_data_is_invalid(): void
    {
        $gym = Gym::factory()->create();
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => null,
            'meta_access_token' => null,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
        ]);

        $job = new SyncWabaStatus($account->id);
        $job->handle();

        $account->refresh();
        $this->assertNull($account->waba_status_synced_at);
    }

    #[Test]
    public function it_throws_exception_when_meta_api_fails(): void
    {
        $gym = Gym::factory()->create();
        $gymId = $gym->id;
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gymId,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);

        /** @var Expectation $expectation */
        $expectation = $providerMock->shouldReceive('getWabaDetails');
        $expectation
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => false,
                'error' => 'Meta API Rate limit exceeded',
            ]);

        WhatsAppProviderFactory::setTestProvider($gymId, $providerMock);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Meta API Rate limit exceeded');

        try {
            $job = new SyncWabaStatus($account->id);
            $job->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }
    }

    #[Test]
    public function it_keeps_waba_verification_when_meta_returns_no_verification_status(): void
    {
        $gym = Gym::factory()->create();
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';
        $lastVerifiedAt = now()->subHour()->startOfSecond();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'verification_status_synced_at' => $lastVerifiedAt,
            'verified_at' => $lastVerifiedAt,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);
        $providerMock->shouldReceive('getWabaDetails')
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => $wabaId,
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                ],
            ]);
        $providerMock->shouldReceive('syncWabaPhoneNumbers')
            ->with($gym->id, $wabaId, $token)
            ->once()
            ->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gym->id, $providerMock);

        try {
            (new SyncWabaStatus($account->id))->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }

        $account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $account->status);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        $this->assertSame(
            $lastVerifiedAt->getTimestamp(),
            $account->verification_status_synced_at?->getTimestamp(),
        );
        $this->assertNotNull($account->status_synced_at);
    }

    #[Test]
    public function it_still_syncs_name_status_timestamps_and_phone_numbers_when_meta_returns_no_verification_status(): void
    {
        $gym = Gym::factory()->create();
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';
        $lastVerifiedAt = now()->subHour()->startOfSecond();
        $oldStatusSyncedAt = now()->subDay()->startOfSecond();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_name' => 'Old WABA Name',
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'status_synced_at' => $oldStatusSyncedAt,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'verification_status_synced_at' => $lastVerifiedAt,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);
        $providerMock->shouldReceive('getWabaDetails')
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => $wabaId,
                    'name' => 'FitZone WABA',
                ],
            ]);
        $providerMock->shouldReceive('syncWabaPhoneNumbers')
            ->with($gym->id, $wabaId, $token)
            ->once()
            ->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gym->id, $providerMock);

        try {
            (new SyncWabaStatus($account->id))->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }

        $account->refresh();
        $this->assertSame('FitZone WABA', $account->waba_name);
        $this->assertNotNull($account->status_synced_at);
        $this->assertTrue($account->status_synced_at?->greaterThan($oldStatusSyncedAt) ?? false);
        $this->assertNotNull($account->waba_status_synced_at);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        $this->assertSame(
            $lastVerifiedAt->getTimestamp(),
            $account->verification_status_synced_at?->getTimestamp(),
        );
    }

    #[Test]
    public function an_in_flight_poll_started_before_a_newer_webhook_does_not_overwrite_its_facts(): void
    {
        $pollStartedAt = Carbon::parse('2026-12-26 10:00:00');
        $webhookTime = Carbon::parse('2026-12-26 10:00:05');
        $previousSyncTime = Carbon::parse('2026-12-26 09:00:00');

        Carbon::setTestNow($pollStartedAt);

        $gym = Gym::factory()->create();
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'status_synced_at' => $previousSyncTime,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED,
            'verification_status_synced_at' => $previousSyncTime,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);
        $providerMock->shouldReceive('getWabaDetails')
            ->with($wabaId, $token)
            ->once()
            ->andReturnUsing(function () use ($account, $wabaId, $webhookTime): array {
                Carbon::setTestNow($webhookTime);

                resolve(MetaAccountStateIngestion::class)->applyChanges([
                    new MetaAccountStateChange(
                        WhatsAppAccountStateChangeKindEnum::REVIEW_VERDICT,
                        $wabaId,
                        $webhookTime->getTimestamp(),
                        'APPROVED',
                        $wabaId,
                    ),
                    new MetaAccountStateChange(
                        WhatsAppAccountStateChangeKindEnum::VERIFICATION,
                        $wabaId,
                        $webhookTime->getTimestamp(),
                        'VERIFIED',
                        $wabaId,
                    ),
                ]);

                $fresh = $account->fresh();
                $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $fresh?->status);
                $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $fresh?->verification_status);

                return [
                    'success' => true,
                    'data' => [
                        'id' => $wabaId,
                        'name' => 'FitZone WABA',
                        'account_review_status' => 'REJECTED',
                        'business_verification_status' => 'NOT_VERIFIED',
                    ],
                ];
            });
        $providerMock->shouldReceive('syncWabaPhoneNumbers')->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gym->id, $providerMock);

        try {
            (new SyncWabaStatus($account->id))->handle();
        } finally {
            Carbon::setTestNow();
            WhatsAppProviderFactory::clearTestProviders();
        }

        $account->refresh();

        $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $account->status);
        $this->assertSame(
            $webhookTime->getTimestamp(),
            $account->status_synced_at?->getTimestamp(),
        );
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        $this->assertSame(
            $webhookTime->getTimestamp(),
            $account->verification_status_synced_at?->getTimestamp(),
        );
        $this->assertSame('FitZone WABA', $account->waba_name);
    }

    #[Test]
    public function it_ignores_unrecognized_meta_verification_status_without_downgrading_waba_verification(): void
    {
        $gym = Gym::factory()->create();
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';
        $lastVerifiedAt = now()->subHour()->startOfSecond();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'verification_status_synced_at' => $lastVerifiedAt,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);
        $providerMock->shouldReceive('getWabaDetails')
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => $wabaId,
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                    'business_verification_status' => 'FUTURE_META_STATUS',
                ],
            ]);
        $providerMock->shouldReceive('syncWabaPhoneNumbers')->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gym->id, $providerMock);

        try {
            (new SyncWabaStatus($account->id))->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }

        $account->refresh();
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        $this->assertSame(
            $lastVerifiedAt->getTimestamp(),
            $account->verification_status_synced_at?->getTimestamp(),
        );
    }

    #[Test]
    public function an_older_poll_does_not_overwrite_a_newer_webhook_verification_state(): void
    {
        $gym = Gym::factory()->create();
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';
        $webhookTime = now()->addHour()->startOfSecond();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'verification_status_synced_at' => $webhookTime,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);
        $providerMock->shouldReceive('getWabaDetails')
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => $wabaId,
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                    'business_verification_status' => 'NOT_VERIFIED',
                ],
            ]);
        $providerMock->shouldReceive('syncWabaPhoneNumbers')->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gym->id, $providerMock);

        try {
            (new SyncWabaStatus($account->id))->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }

        $account->refresh();
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $account->verification_status);
        $this->assertSame(
            $webhookTime->getTimestamp(),
            $account->verification_status_synced_at?->getTimestamp(),
        );
    }

    #[Test]
    public function a_newer_poll_applies_a_genuine_meta_verification_change(): void
    {
        $gym = Gym::factory()->create();
        $wabaId = '1057724660050086';
        $token = 'EAABTESTTOKEN';
        $olderWebhookTime = Carbon::instance(now()->subHour()->startOfSecond());

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => $wabaId,
            'meta_access_token' => $token,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'verification_status_synced_at' => $olderWebhookTime,
        ]);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $providerMock */
        $providerMock = Mockery::mock(MetaWhatsAppProvider::class);
        $providerMock->shouldReceive('getWabaDetails')
            ->with($wabaId, $token)
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => $wabaId,
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                    'business_verification_status' => 'NOT_VERIFIED',
                ],
            ]);
        $providerMock->shouldReceive('syncWabaPhoneNumbers')->andReturn(['success' => true]);

        WhatsAppProviderFactory::setTestProvider($gym->id, $providerMock);

        try {
            (new SyncWabaStatus($account->id))->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }

        $account->refresh();
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED, $account->verification_status);
        $this->assertTrue(
            $account->verification_status_synced_at?->greaterThan($olderWebhookTime) ?? false,
        );
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\DefaultRole;
use App\Enums\NotificationType;
use App\Enums\UserStatus;
use App\Enums\WhatsAppAccountStateChangeKindEnum;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberQualityRatingEnum;
use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Jobs\NotifyWhatsAppAccountStateChanges;
use App\Jobs\ProcessMetaAccountStateWebhook;
use App\Jobs\SyncWabaStatus;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Notifications\WhatsAppAccountStateChangedNotification;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaWabaService;
use App\Services\WhatsApp\BroadcastLimitSyncService;
use App\Services\WhatsApp\MetaAccountStateIngestion;
use App\Services\WhatsApp\WhatsAppStateChangeDiff;
use App\ValueObjects\WhatsApp\MetaAccountStateChange;
use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;
use Throwable;

class WhatsAppAccountStateNotificationTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private User $owner;

    private User $manager;

    private User $receptionist;

    private User $trainer;

    private User $otherUser;

    private WhatsAppAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create(['name' => 'FitZone Gym', 'slug' => 'fitzone-state-notices']);

        $this->owner = $this->staffUser(DefaultRole::GYM_OWNER);
        $this->manager = $this->staffUser(DefaultRole::MANAGER);
        $this->receptionist = $this->staffUser(DefaultRole::RECEPTIONIST);
        $this->trainer = $this->staffUser(DefaultRole::TRAINER);
        $this->otherUser = $this->staffUser(DefaultRole::GYM_MEMBER);

        $this->account = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'waba_id' => 'waba_state_notice',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => 'active',
            'verification_status' => WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED->value,
        ]);

        WhatsAppProviderFactory::clearTestProviders();
    }

    protected function tearDown(): void
    {
        try {
            Filament::setCurrentPanel(null);
            Filament::setTenant(null, true);
        } catch (Throwable) {
            // A test may fail before a panel is selected.
        }

        WhatsAppProviderFactory::clearTestProviders();
        parent::tearDown();
    }

    #[Test]
    public function a_waba_verification_change_sends_mail_to_the_owner_and_database_notices_to_the_three_staff_roles(): void
    {
        Notification::fake();

        $this->applyWebhookChange('verification', 'APPROVED');

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['mail', 'database'],
        );
        Notification::assertSentTo(
            $this->manager,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
        Notification::assertSentTo(
            $this->receptionist,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
        Notification::assertNotSentTo($this->trainer, WhatsAppAccountStateChangedNotification::class);
        Notification::assertNotSentTo($this->otherUser, WhatsAppAccountStateChangedNotification::class);

        $this->assertSame(
            WhatsAppAccountVerificationStatusEnum::VERIFIED,
            $this->account->refresh()->verification_status,
        );
    }

    #[Test]
    public function the_owner_email_names_the_changed_fact_and_carries_the_fluxfitness_signature(): void
    {
        Notification::fake();

        $this->applyWebhookChange('verification', 'APPROVED');

        config(['app.name' => 'FitnessFlow']);

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            function (WhatsAppAccountStateChangedNotification $notification): bool {
                $mail = $notification->toMail($this->owner);

                return str_contains($mail->subject, 'WhatsApp')
                    && str_contains(implode(' ', $mail->introLines), 'WABA verification')
                    && str_contains(implode(' ', $mail->introLines), 'Verified')
                    && str_contains($mail->salutation, 'Fluxfitness')
                    && ! str_contains($mail->salutation, 'FitnessFlow');
            },
        );
    }

    #[Test]
    public function no_notification_setting_can_suppress_a_state_change_notice(): void
    {
        Notification::fake();

        $this->putSetting('template_status_notifications', false);
        $this->putSetting('email_notifications', false);
        $this->putSetting('whatsapp_notifications', false);
        foreach (NotificationType::cases() as $type) {
            $this->putSetting($type->value, false);
        }

        $this->applyWebhookChange('verification', 'APPROVED');

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['mail', 'database'],
        );
        Notification::assertSentTo(
            $this->manager,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
    }

    #[Test]
    public function a_duplicate_or_unchanged_value_produces_no_notification(): void
    {
        Notification::fake();

        $this->applyWebhookChange('verification', 'APPROVED', wabaId: 'waba_state_notice', time: 1000);
        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 1);

        // A repeated delivery at the same time with the same mapped value is a duplicate.
        $this->applyWebhookChange('verification', 'APPROVED', wabaId: 'waba_state_notice', time: 1000);

        // A repeated delivery at a newer time still changes no tracked value.
        $this->applyWebhookChange('verification', 'APPROVED', wabaId: 'waba_state_notice', time: 2000);

        // A save that touches only an untracked field must not notify either.
        $account = $this->account->fresh();
        DB::transaction(fn () => $account->update(['waba_status_synced_at' => now()]));

        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 1);
        Notification::assertSentToTimes($this->manager, WhatsAppAccountStateChangedNotification::class, 1);
    }

    /**
     * @param  array<string, mixed>  $initialPhoneAttributes
     * @param  list<MetaAccountStateChange>  $changes
     */
    #[Test]
    #[DataProvider('trackedFactProvider')]
    public function every_tracked_fact_change_notifies_the_owner_with_a_readable_reason(
        string $label,
        array $initialPhoneAttributes,
        array $changes,
    ): void {
        Notification::fake();

        if ($initialPhoneAttributes !== []) {
            WhatsAppPhoneNumber::query()->create(array_merge([
                'whatsapp_account_id' => $this->account->id,
                'phone_number' => '+15551234567',
                'country_code' => 'US',
                'status' => 'active',
            ], $initialPhoneAttributes));
        }

        foreach ($changes as $change) {
            ProcessMetaAccountStateWebhook::dispatch([$change]);
        }

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            function (WhatsAppAccountStateChangedNotification $notification) use ($label): bool {
                $mail = $notification->toMail($this->owner);

                return str_contains(implode(' ', $mail->introLines), $label);
            },
        );
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: list<MetaAccountStateChange>}>
     */
    public static function trackedFactProvider(): array
    {
        return [
            'review verdict' => [
                'Account review verdict',
                [],
                [self::change('review_verdict', 'REJECTED')],
            ],
            'provider messaging limit' => [
                'Provider messaging limit',
                [],
                [self::change('messaging_limit', WhatsAppMessagingLimitTierEnum::TIER_1K->value)],
            ],
            'phone name' => [
                'Phone number name',
                ['friendly_name' => 'Old sender name', 'display_phone_number' => '+15551234567'],
                [self::change('phone_name', 'New sender name', '+15551234567')],
            ],
            'quality rating' => [
                'Quality rating',
                ['quality_rating' => WhatsAppPhoneNumberQualityRatingEnum::GREEN->value, 'display_phone_number' => '+15551234567'],
                [self::change('quality_rating', WhatsAppPhoneNumberQualityRatingEnum::RED->value, '+15551234567')],
            ],
        ];
    }

    #[Test]
    public function an_account_information_update_notifies_the_owner(): void
    {
        Notification::fake();

        DB::transaction(fn () => $this->account->update(['business_name' => 'FitZone Business']));

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            function (WhatsAppAccountStateChangedNotification $notification): bool {
                return str_contains(
                    implode(' ', $notification->toMail($this->owner)->introLines),
                    'Account information',
                );
            },
        );
    }

    #[Test]
    public function a_polling_sync_change_notifies_in_the_same_way_as_a_webhook_change(): void
    {
        Notification::fake();

        $this->account->forceFill([
            'meta_access_token' => 'EAABTESTTOKEN',
            'waba_status_synced_at' => null,
        ])->save();

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $provider */
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('getWabaDetails')
            ->once()
            ->with('waba_state_notice', 'EAABTESTTOKEN')
            ->andReturn([
                'success' => true,
                'data' => [
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'REJECTED',
                    'business_verification_status' => 'VERIFIED',
                ],
            ]);
        $provider->shouldReceive('syncWabaPhoneNumbers')->andReturn(['success' => true]);
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        DB::transaction(fn () => (new SyncWabaStatus($this->account->id))->handle());

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['mail', 'database'],
        );
        Notification::assertSentTo(
            $this->manager,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
        Notification::assertNotSentTo($this->trainer, WhatsAppAccountStateChangedNotification::class);
    }

    #[Test]
    public function a_complete_sync_cycle_and_phone_registration_sync_do_not_oscillate_or_notify(): void
    {
        $lastVerifiedAt = now()->subHour()->startOfSecond();
        $this->account->forceFill([
            'meta_access_token' => 'EAABTESTTOKEN',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'waba_name' => 'FitZone WABA',
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'verification_status_synced_at' => $lastVerifiedAt,
            'verified_at' => $lastVerifiedAt,
            'waba_status_synced_at' => null,
        ])->save();

        Notification::fake();

        $phone = $this->createPhone([
            'waba_phone_number_id' => 'waba_state_notice_phone',
            'phone_number' => '+15551234567',
            'friendly_name' => '+15551234567',
        ]);

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->twice()
            ->with('/waba_state_notice/phone_numbers', Mockery::type('array'), 'EAABTESTTOKEN')
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'id' => 'waba_state_notice_phone',
                            'display_phone_number' => '+1 555 123 4567',
                            'status' => 'PENDING',
                        ],
                    ],
                ],
            ]);
        $apiMock->shouldReceive('post')
            ->twice()
            ->with('/waba_state_notice_phone/register', Mockery::type('array'), 'EAABTESTTOKEN')
            ->andReturn(['success' => true, 'data' => ['success' => true]]);

        $phoneSync = new MetaWabaService(new MetaContext($this->gym->id), $apiMock);

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $provider */
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('getWabaDetails')
            ->twice()
            ->with('waba_state_notice', 'EAABTESTTOKEN')
            ->andReturn([
                'success' => true,
                'data' => [
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                ],
            ]);
        $provider->shouldReceive('syncWabaPhoneNumbers')
            ->twice()
            ->andReturnUsing(fn (): array => $phoneSync->syncWabaPhoneNumbers(
                $this->gym->id,
                'waba_state_notice',
                'EAABTESTTOKEN',
            ));
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        for ($cycle = 0; $cycle < 2; $cycle++) {
            DB::transaction(fn () => (new SyncWabaStatus($this->account->id))->handle());

            $this->account->refresh();
            $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $this->account->status);
            $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $this->account->verification_status);
            $this->assertSame(
                $lastVerifiedAt->getTimestamp(),
                $this->account->verification_status_synced_at?->getTimestamp(),
            );
            $phone->refresh();
            $this->assertSame(WhatsAppPhoneNumberStatusEnum::ACTIVE, $phone->status);
        }

        $this->assertSame(
            $lastVerifiedAt->getTimestamp(),
            $this->account->verified_at?->getTimestamp(),
        );
        Notification::assertNothingSent();
    }

    #[Test]
    public function a_genuine_meta_reported_verification_change_notifies_once_through_the_existing_diff_path(): void
    {
        $lastVerifiedAt = now()->subHour()->startOfSecond();
        $this->account->forceFill([
            'meta_access_token' => 'EAABTESTTOKEN',
            'waba_status_synced_at' => null,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'verification_status_synced_at' => $lastVerifiedAt,
        ])->save();

        Notification::fake();

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $provider */
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('getWabaDetails')
            ->twice()
            ->with('waba_state_notice', 'EAABTESTTOKEN')
            ->andReturn([
                'success' => true,
                'data' => [
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                    'business_verification_status' => 'NOT_VERIFIED',
                ],
            ]);
        $provider->shouldReceive('syncWabaPhoneNumbers')->twice()->andReturn(['success' => true]);
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        DB::transaction(fn () => (new SyncWabaStatus($this->account->id))->handle());

        $this->assertSame(
            WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED,
            $this->account->refresh()->verification_status,
        );
        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['mail', 'database']
                && str_contains(implode(' ', $notification->toMail($this->owner)->introLines), 'WABA verification'),
        );
        Notification::assertSentTo(
            $this->manager,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
        Notification::assertSentTo(
            $this->receptionist,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
        Notification::assertNotSentTo($this->trainer, WhatsAppAccountStateChangedNotification::class);

        DB::transaction(fn () => (new SyncWabaStatus($this->account->id))->handle());

        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 1);
        Notification::assertSentToTimes($this->manager, WhatsAppAccountStateChangedNotification::class, 1);
    }

    #[Test]
    public function a_polling_provider_limit_change_notifies_in_the_same_way_as_a_webhook_change(): void
    {
        Notification::fake();
        $this->configurePollingAccount();

        Http::fake([
            '*' => Http::response([
                'id' => 'state_poll_phone_id',
                'whatsapp_business_manager_messaging_limit' => 'TIER_2K',
            ]),
        ]);

        $this->createPhone(['waba_phone_number_id' => 'state_poll_phone_id']);

        $result = (new BroadcastLimitSyncService())->syncAccount($this->account->refresh());
        $this->assertTrue($result['success']);

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            function (WhatsAppAccountStateChangedNotification $notification, array $channels): bool {
                $mail = $notification->toMail($this->owner);

                return $channels === ['mail', 'database']
                    && str_contains(implode(' ', $mail->introLines), 'Provider messaging limit');
            },
        );
        Notification::assertSentTo(
            $this->manager,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
        Notification::assertNotSentTo($this->trainer, WhatsAppAccountStateChangedNotification::class);
    }

    #[Test]
    public function a_polling_phone_sync_notifies_phone_name_and_quality_changes(): void
    {
        Notification::fake();
        $this->configurePollingAccount();

        $phone = $this->createPhone([
            'waba_phone_number_id' => 'state_poll_phone_id',
            'friendly_name' => 'Old Sender Name',
            'quality_rating' => WhatsAppPhoneNumberQualityRatingEnum::GREEN->value,
        ]);

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'id' => 'state_poll_phone_id',
                            'display_phone_number' => $phone->phone_number,
                            'verified_name' => 'New Sender Name',
                            'status' => 'CONNECTED',
                            'quality_score' => 'RED',
                        ],
                    ],
                ],
            ]);

        $service = new MetaWabaService(new MetaContext($this->gym->id), $apiMock);
        $result = $service->syncWabaPhoneNumbers($this->gym->id, 'waba_state_notice', 'EAABTESTTOKEN');
        $this->assertTrue($result['success']);

        $this->assertSame('New Sender Name', $phone->refresh()->friendly_name);
        $this->assertSame(WhatsAppPhoneNumberQualityRatingEnum::RED, $phone->quality_rating);

        Notification::assertSentTo(
            $this->owner,
            WhatsAppAccountStateChangedNotification::class,
            function (WhatsAppAccountStateChangedNotification $notification, array $channels): bool {
                $lines = implode(' ', $notification->toMail($this->owner)->introLines);

                return $channels === ['mail', 'database']
                    && str_contains($lines, 'Phone number name')
                    && str_contains($lines, 'Quality rating');
            },
        );
        Notification::assertSentTo(
            $this->manager,
            WhatsAppAccountStateChangedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
        Notification::assertNotSentTo($this->trainer, WhatsAppAccountStateChangedNotification::class);
    }

    #[Test]
    public function one_database_record_is_shared_across_panels_and_its_link_works_from_either_panel(): void
    {
        $this->applyWebhookChange('verification', 'APPROVED');

        $records = DB::table('notifications')
            ->where('type', WhatsAppAccountStateChangedNotification::class)
            ->get();

        $this->assertCount(3, $records);
        $this->assertEqualsCanonicalizing(
            [$this->owner->id, $this->manager->id, $this->receptionist->id],
            $records->pluck('notifiable_id')->all(),
        );

        $expectedLink = route('whatsapp.state-notifications', ['tenant' => $this->gym->slug]);
        $links = $records->map(fn (object $record): string => json_decode($record->data, true)['actions'][0]['url'] ?? '');
        $this->assertEqualsCanonicalizing([$expectedLink, $expectedLink, $expectedLink], $links->all());
        $this->assertStringNotContainsString('/admin/', $expectedLink);
        $this->assertStringNotContainsString('/staff/', $expectedLink);

        $this->actingAs($this->owner)
            ->get($expectedLink)
            ->assertRedirect(route('filament.admin.pages.whatsapp-dashboard', ['tenant' => $this->gym->slug]));

        foreach ([$this->manager, $this->receptionist] as $user) {
            $this->actingAs($user)
                ->get($expectedLink)
                ->assertRedirect(route('filament.staff.pages.dashboard', ['tenant' => $this->gym->slug]));
        }

        $stranger = User::factory()->create(['status' => UserStatus::ACTIVE]);

        $this->actingAs($stranger)
            ->get($expectedLink)
            ->assertRedirect(route('home'));
    }

    #[Test]
    public function the_single_notification_record_renders_in_both_panel_notification_lists(): void
    {
        $this->applyWebhookChange('verification', 'APPROVED');
        $expectedLink = route('whatsapp.state-notifications', ['tenant' => $this->gym->slug]);

        foreach ([
            ['panel' => 'admin', 'user' => $this->owner],
            ['panel' => 'staff', 'user' => $this->manager],
        ] as $surface) {
            $this->actingAs($surface['user']);
            Filament::setCurrentPanel(Filament::getPanel($surface['panel']));
            Filament::setTenant($this->gym);

            Livewire::actingAs($surface['user'])
                ->test(DatabaseNotifications::class)
                ->assertSee('WhatsApp account state changed')
                ->assertSee('WABA verification')
                ->assertSee($expectedLink, false);
        }
    }

    #[Test]
    public function a_rolled_back_transaction_does_not_dispatch_a_notification(): void
    {
        Notification::fake();

        $rolledBack = false;

        try {
            DB::transaction(function (): void {
                $this->account->update(['business_name' => 'Uncommitted Business']);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
            $rolledBack = true;
        }

        $this->assertTrue($rolledBack);
        Notification::assertNothingSent();
    }

    #[Test]
    #[DataProvider('actionableVerificationStatuses')]
    public function actionable_verification_status_transitions_emit_a_waba_verification_diff_entry(
        WhatsAppAccountVerificationStatusEnum $targetStatus,
    ): void {
        $this->account->forceFill([
            'verification_status' => WhatsAppAccountVerificationStatusEnum::IN_REVIEW,
        ])->save();

        $this->account->verification_status = $targetStatus;

        $changes = WhatsAppStateChangeDiff::forAccount($this->account);

        $this->assertSame([
            [
                'label' => 'WABA verification',
                'previous' => WhatsAppAccountVerificationStatusEnum::IN_REVIEW->getLabel(),
                'current' => $targetStatus->getLabel(),
            ],
        ], $changes);
    }

    /**
     * @return array<string, array{0: WhatsAppAccountVerificationStatusEnum}>
     */
    public static function actionableVerificationStatuses(): array
    {
        return [
            'verified' => [WhatsAppAccountVerificationStatusEnum::VERIFIED],
            'not_verified' => [WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED],
            'rejected' => [WhatsAppAccountVerificationStatusEnum::REJECTED],
            'expired' => [WhatsAppAccountVerificationStatusEnum::EXPIRED],
            'failed' => [WhatsAppAccountVerificationStatusEnum::FAILED],
        ];
    }

    #[Test]
    public function pending_and_in_review_verification_transitions_are_ignored_without_dropping_other_changes(): void
    {
        foreach ([
            WhatsAppAccountVerificationStatusEnum::PENDING,
            WhatsAppAccountVerificationStatusEnum::IN_REVIEW,
        ] as $nonActionableStatus) {
            $account = $this->account->fresh();
            $account->verification_status = $nonActionableStatus;

            $this->assertSame([], WhatsAppStateChangeDiff::forAccount($account));

            $account->waba_name = 'Updated FitZone WABA';

            $this->assertSame([
                [
                    'label' => 'Account information',
                    'previous' => 'Not set',
                    'current' => 'Updated FitZone WABA',
                ],
            ], WhatsAppStateChangeDiff::forAccount($account));
        }
    }

    #[Test]
    public function duplicate_waba_verification_to_the_same_target_status_is_suppressed_within_six_hours(): void
    {
        Cache::flush();
        Notification::fake();

        $this->applyWebhookChange('verification', 'VERIFIED', time: 1000);
        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 1);

        $this->applyWebhookChange('verification', 'NOT_VERIFIED', time: 2000);
        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 2);

        $this->applyWebhookChange('verification', 'VERIFIED', time: 3000);
        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 2);
        Notification::assertSentToTimes($this->manager, WhatsAppAccountStateChangedNotification::class, 2);
        Notification::assertSentToTimes($this->receptionist, WhatsAppAccountStateChangedNotification::class, 2);
    }

    #[Test]
    public function waba_verification_notification_resumes_after_six_hour_cooldown_expires(): void
    {
        Cache::flush();
        Notification::fake();

        $this->applyWebhookChange('verification', 'VERIFIED', time: 1000);
        $this->applyWebhookChange('verification', 'NOT_VERIFIED', time: 2000);
        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 2);

        $this->travel(361)->minutes();

        $this->applyWebhookChange('verification', 'VERIFIED', time: 3000);
        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 3);
        Notification::assertSentToTimes($this->manager, WhatsAppAccountStateChangedNotification::class, 3);
    }

    #[Test]
    public function mixed_dispatch_with_suppressed_verification_still_sends_non_verification_changes(): void
    {
        Cache::flush();
        Notification::fake();

        NotifyWhatsAppAccountStateChanges::dispatchSync($this->gym->id, [
            [
                'label' => WhatsAppStateChangeDiff::VERIFICATION_LABEL,
                'previous' => 'Not Verified',
                'current' => 'Verified',
            ],
        ]);
        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 1);

        NotifyWhatsAppAccountStateChanges::dispatchSync($this->gym->id, [
            [
                'label' => WhatsAppStateChangeDiff::VERIFICATION_LABEL,
                'previous' => 'Not Verified',
                'current' => 'Verified',
            ],
            [
                'label' => 'Account information',
                'previous' => 'Old FitZone WABA',
                'current' => 'New FitZone WABA',
            ],
        ]);

        Notification::assertSentToTimes($this->owner, WhatsAppAccountStateChangedNotification::class, 2);
        Notification::assertSentToTimes($this->manager, WhatsAppAccountStateChangedNotification::class, 2);

        $sent = Notification::sent($this->owner, WhatsAppAccountStateChangedNotification::class);
        /** @var WhatsAppAccountStateChangedNotification $latest */
        $latest = $sent->last();
        $introText = implode(' ', $latest->toMail($this->owner)->introLines);

        $this->assertStringContainsString('Account information', $introText);
        $this->assertStringNotContainsString(WhatsAppStateChangeDiff::VERIFICATION_LABEL, $introText);
        $this->assertSame([
            [
                'label' => 'Account information',
                'previous' => 'Old FitZone WABA',
                'current' => 'New FitZone WABA',
            ],
        ], $latest->changes);
    }

    #[Test]
    public function database_notification_uses_plain_text_while_mail_keeps_markdown(): void
    {
        $notification = new WhatsAppAccountStateChangedNotification($this->gym, [
            [
                'label' => WhatsAppStateChangeDiff::VERIFICATION_LABEL,
                'previous' => 'Not Verified',
                'current' => 'Verified',
            ],
        ], isOwner: true);

        $database = $notification->toDatabase($this->owner);
        $mail = $notification->toMail($this->owner);
        $introText = implode(' ', $mail->introLines);

        $this->assertStringContainsString('WABA verification: Not Verified → Verified', $database['body']);
        $this->assertStringNotContainsString('**', $database['body']);
        $this->assertStringContainsString('**WABA verification:** Not Verified → Verified', $introText);
    }

    #[Test]
    public function sync_waba_status_logs_verification_status_changes_with_source_and_masked_waba_id(): void
    {
        $this->configurePollingAccount();

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $provider */
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('getWabaDetails')
            ->once()
            ->with('waba_state_notice', 'EAABTESTTOKEN')
            ->andReturn([
                'success' => true,
                'data' => [
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                    'business_verification_status' => 'VERIFIED',
                ],
            ]);
        $provider->shouldReceive('syncWabaPhoneNumbers')->once()->andReturn(['success' => true]);
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Log::spy();
        Notification::fake();

        (new SyncWabaStatus($this->account->id))->handle();

        Log::shouldHaveReceived('info')
            ->withArgs(function (string $message, array $context = []): bool {
                return $message === 'WhatsApp verification status changed'
                    && ($context['source'] ?? null) === 'sync_waba_status'
                    && ($context['account_id'] ?? null) === $this->account->id
                    && ($context['waba_id'] ?? null) === WhatsAppSanitizer::maskMessageId('waba_state_notice')
                    && ($context['waba_id'] ?? null) !== 'waba_state_notice'
                    && ($context['previous'] ?? null) === WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED->value
                    && ($context['current'] ?? null) === WhatsAppAccountVerificationStatusEnum::VERIFIED->value
                    && ($context['raw_meta_status'] ?? null) === 'VERIFIED';
            });
    }

    #[Test]
    public function sync_waba_status_does_not_log_verification_change_when_status_is_unchanged(): void
    {
        $this->configurePollingAccount();
        $this->account->forceFill([
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ])->save();

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $provider */
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('getWabaDetails')
            ->once()
            ->with('waba_state_notice', 'EAABTESTTOKEN')
            ->andReturn([
                'success' => true,
                'data' => [
                    'name' => 'FitZone WABA',
                    'account_review_status' => 'APPROVED',
                    'business_verification_status' => 'VERIFIED',
                ],
            ]);
        $provider->shouldReceive('syncWabaPhoneNumbers')->once()->andReturn(['success' => true]);
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Log::spy();
        Notification::fake();

        (new SyncWabaStatus($this->account->id))->handle();

        Log::shouldNotHaveReceived('info', static fn (string $message): bool => $message === 'WhatsApp verification status changed');
    }

    #[Test]
    public function meta_account_state_ingestion_logs_verification_status_changes_with_webhook_source(): void
    {
        Log::spy();
        Notification::fake();

        $applied = (new MetaAccountStateIngestion())->applyChanges([
            self::change('verification', 'APPROVED'),
        ]);

        $this->assertSame(1, $applied);

        Log::shouldHaveReceived('info')
            ->withArgs(function (string $message, array $context = []): bool {
                return $message === 'WhatsApp verification status changed'
                    && ($context['source'] ?? null) === 'webhook'
                    && ($context['account_id'] ?? null) === $this->account->id
                    && ($context['waba_id'] ?? null) === WhatsAppSanitizer::maskMessageId('waba_state_notice')
                    && ($context['waba_id'] ?? null) !== 'waba_state_notice'
                    && ($context['previous'] ?? null) === WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED->value
                    && ($context['current'] ?? null) === WhatsAppAccountVerificationStatusEnum::VERIFIED->value
                    && ($context['raw_meta_status'] ?? null) === 'APPROVED';
            });
    }

    private static function change(string $kind, string $value, string $identifier = 'waba_state_notice'): MetaAccountStateChange
    {
        return new MetaAccountStateChange(
            WhatsAppAccountStateChangeKindEnum::from($kind),
            'waba_state_notice',
            1000,
            $value,
            $identifier,
        );
    }

    private function applyWebhookChange(string $kind, string $value, string $wabaId = 'waba_state_notice', int $time = 1000): void
    {
        ProcessMetaAccountStateWebhook::dispatch([
            new MetaAccountStateChange(
                WhatsAppAccountStateChangeKindEnum::from($kind),
                $wabaId,
                $time,
                $value,
                $wabaId,
            ),
        ]);
    }

    private function configurePollingAccount(): void
    {
        $this->account->forceFill([
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createPhone(array $attributes = []): WhatsAppPhoneNumber
    {
        return WhatsAppPhoneNumber::query()->create(array_merge([
            'whatsapp_account_id' => $this->account->id,
            'phone_number' => '+15551234567',
            'country_code' => 'US',
            'status' => 'active',
            'type' => 'local',
        ], $attributes));
    }

    private function staffUser(DefaultRole $role): User
    {
        $user = User::factory()->create(['status' => UserStatus::ACTIVE]);
        $this->gym->users()->attach($user->id, ['role' => $role->value, 'active' => true]);

        return $user;
    }

    private function putSetting(string $key, bool $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $this->gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean'],
        );
    }
}

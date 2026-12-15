<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Models\WhatsAppTemplate;
use App\Notifications\WhatsAppChannel;
use App\Services\NotificationChannelResolver;
use Illuminate\Database\LazyLoadingViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Regression tests for the lazy-loading violation raised when
 * NotificationChannelResolver accessed the `whatsAppAccount` relation on a Gym
 * that had not eager loaded it. Prevention is active in non-production, so the
 * test env surfaces any unloaded access as a LazyLoadingViolationException.
 */
class NotificationChannelResolverTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private function createConfiguredWhatsAppAccount(Gym $gym): WhatsAppAccount
    {
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'twilio_account_sid' => 'ACtest123',
            'twilio_auth_token' => 'test_token',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+14155551234',
            'formatted_number' => '(415) 555-1234',
            'twilio_phone_number_sid' => 'PNtest123',
            'verification_status' => 'verified',
            'country_code' => 'US',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
        ]);

        return $account;
    }

    public function test_get_channels_for_gym_does_not_trigger_lazy_loading_violation(): void
    {
        $gym = Gym::factory()->create();

        $this->saveChannelSetting($gym, 'whatsapp_notifications', true);

        $this->createConfiguredWhatsAppAccount($gym);

        /** Deliberately not eager-loaded, mirroring the production bug. */
        $channels = NotificationChannelResolver::getChannelsForGym($gym, 'general');

        $this->assertContains(WhatsAppChannel::class, $channels);
        $this->assertContains('mail', $channels);
    }

    public function test_is_whatsapp_configured_returns_false_without_account_and_no_exception(): void
    {
        $gym = Gym::factory()->create();

        $this->saveChannelSetting($gym, 'whatsapp_notifications', true);

        $this->assertFalse(
            NotificationChannelResolver::isWhatsAppConfigured($gym),
        );
    }

    public function test_whatsapp_channel_excluded_when_globally_disabled(): void
    {
        $gym = Gym::factory()->create();

        $this->saveChannelSetting($gym, 'whatsapp_notifications', false);

        $this->createConfiguredWhatsAppAccount($gym);

        $channels = NotificationChannelResolver::getChannelsForGym($gym, 'general');

        $this->assertNotContains(WhatsAppChannel::class, $channels);
    }

    public function test_lazy_loading_violation_is_not_raised_when_relation_unloaded(): void
    {
        $gym = Gym::factory()->create();
        $this->createConfiguredWhatsAppAccount($gym);

        $this->expectNotToPerformAssertions();

        /** Without loadMissing this would throw LazyLoadingViolationException. */
        try {
            NotificationChannelResolver::isWhatsAppConfigured($gym);
        } catch (LazyLoadingViolationException $e) {
            $this->fail('Lazy loading violation was raised: ' . $e->getMessage());
        }
    }

    /**
     * The per-type setting is the whole-type gate: off means no channel at all,
     * including mail. The masters only decide which of the surviving channels
     * are available.
     */
    public function test_per_type_off_suppresses_every_channel_even_with_both_masters_on(): void
    {
        $gym = $this->gymWithChannelSettings([
            'whatsapp_notifications' => true,
            'email_notifications' => true,
            NotificationType::BIRTHDAY->value => false,
        ]);

        $this->assertSame(
            [],
            NotificationChannelResolver::getChannelsForGym($gym, NotificationType::BIRTHDAY),
        );
    }

    /**
     * @param  array<string, bool>  $settings
     * @param  array<int, string>  $expected
     */
    #[DataProvider('channelCombinationProvider')]
    public function test_channel_combinations(array $settings, array $expected): void
    {
        $gym = $this->gymWithChannelSettings($settings);

        $this->assertSame(
            $expected,
            NotificationChannelResolver::getChannelsForGym($gym, NotificationType::BIRTHDAY),
        );
    }

    /**
     * @return array<string, array{0: array<string, bool>, 1: array<int, string>}>
     */
    public static function channelCombinationProvider(): array
    {
        $type = NotificationType::BIRTHDAY->value;

        return [
            'both masters on' => [
                ['whatsapp_notifications' => true, 'email_notifications' => true, $type => true],
                [WhatsAppChannel::class, 'mail'],
            ],
            'whatsapp master off keeps mail' => [
                ['whatsapp_notifications' => false, 'email_notifications' => true, $type => true],
                ['mail'],
            ],
            'email master off keeps whatsapp' => [
                ['whatsapp_notifications' => true, 'email_notifications' => false, $type => true],
                [WhatsAppChannel::class],
            ],
            'both masters off' => [
                ['whatsapp_notifications' => false, 'email_notifications' => false, $type => true],
                [],
            ],
            'per type off with both masters on' => [
                ['whatsapp_notifications' => true, 'email_notifications' => true, $type => false],
                [],
            ],
            'per type off with whatsapp master off' => [
                ['whatsapp_notifications' => false, 'email_notifications' => true, $type => false],
                [],
            ],
            'per type off with email master off' => [
                ['whatsapp_notifications' => true, 'email_notifications' => false, $type => false],
                [],
            ],
            'per type off with both masters off' => [
                ['whatsapp_notifications' => false, 'email_notifications' => false, $type => false],
                [],
            ],
        ];
    }

    public function test_email_channel_is_available_when_no_email_master_row_is_stored(): void
    {
        $gym = Gym::factory()->create();

        GymSetting::query()->where('gym_id', $gym->id)->where('key', 'email_notifications')->delete();

        $this->saveChannelSetting($gym, NotificationType::BIRTHDAY->value, true);
        $this->createConfiguredWhatsAppAccount($gym);

        $channels = NotificationChannelResolver::getChannelsForGym($gym, NotificationType::BIRTHDAY);

        $this->assertContains('mail', $channels);
    }

    public function test_email_channel_is_available_when_email_master_value_is_blank(): void
    {
        $gym = Gym::factory()->create();

        GymSetting::query()->where('gym_id', $gym->id)->where('key', 'email_notifications')
            ->update(['value' => null]);

        $this->saveChannelSetting($gym, NotificationType::BIRTHDAY->value, true);
        $this->createConfiguredWhatsAppAccount($gym);

        $channels = NotificationChannelResolver::getChannelsForGym($gym, NotificationType::BIRTHDAY);

        $this->assertContains('mail', $channels);
    }

    public function test_new_gym_has_class_welcome_and_promotional_notifications_disabled(): void
    {
        $gym = Gym::factory()->create();
        $this->createConfiguredWhatsAppAccount($gym);

        foreach ([
            NotificationType::CLASS_REMINDER,
            NotificationType::WELCOME,
            NotificationType::PROMOTIONAL,
        ] as $type) {
            $this->assertFalse(
                NotificationChannelResolver::isNotificationEnabled($gym, $type),
                "Expected {$type->value} to be disabled for a new gym.",
            );
            $this->assertSame([], NotificationChannelResolver::getChannelsForGym($gym, $type));
        }
    }

    /**
     * @return array<string, array{0: NotificationType}>
     */
    public static function newPerTypeProvider(): array
    {
        return [
            'class reminders' => [NotificationType::CLASS_REMINDER],
            'welcome notifications' => [NotificationType::WELCOME],
            'promotional notifications' => [NotificationType::PROMOTIONAL],
        ];
    }

    #[DataProvider('newPerTypeProvider')]
    public function test_class_welcome_and_promotional_notifications_follow_their_per_type_setting(NotificationType $type): void
    {
        $gym = $this->gymWithChannelSettings([
            'whatsapp_notifications' => true,
            'email_notifications' => true,
            $type->value => true,
        ]);

        $this->assertSame(
            [WhatsAppChannel::class, 'mail'],
            NotificationChannelResolver::getChannelsForGym($gym, $type),
        );

        $this->saveChannelSetting($gym, $type->value, false);

        $this->assertSame([], NotificationChannelResolver::getChannelsForGym($gym, $type));
    }

    public function test_per_type_notification_setting_keys_exclude_qr_checkin_otp(): void
    {
        $keys = NotificationChannelResolver::perTypeNotificationSettingKeys();

        $this->assertSame(
            array_map(static fn (NotificationType $type): string => $type->value, NotificationType::cases()),
            $keys,
        );
        $this->assertNotContains('qr_checkin_otp_enabled', $keys);
    }

    public function test_low_balance_alerts_are_enabled_by_default_when_setting_is_missing(): void
    {
        $gym = Gym::factory()->create();

        GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', 'enable_low_balance_alerts')
            ->delete();

        $this->assertTrue(NotificationChannelResolver::areLowBalanceAlertsEnabled($gym));
    }

    public function test_low_balance_alerts_follow_the_low_balance_setting(): void
    {
        $gym = Gym::factory()->create();

        $this->saveChannelSetting($gym, 'enable_low_balance_alerts', false);
        $this->assertFalse(NotificationChannelResolver::areLowBalanceAlertsEnabled($gym));

        $this->saveChannelSetting($gym, 'enable_low_balance_alerts', true);
        $this->assertTrue(NotificationChannelResolver::areLowBalanceAlertsEnabled($gym));
    }

    /**
     * @param  array<string, bool>  $settings
     */
    private function gymWithChannelSettings(array $settings): Gym
    {
        $gym = Gym::factory()->create();

        foreach ($settings as $key => $value) {
            $this->saveChannelSetting($gym, $key, $value);
        }

        $this->createConfiguredWhatsAppAccount($gym);

        foreach (NotificationChannelResolver::perTypeNotificationSettingKeys() as $key) {
            if (($settings[$key] ?? false) === true) {
                $this->createMatchingTemplate($gym, $key);
            }
        }

        return $gym;
    }

    private function createMatchingTemplate(Gym $gym, string $name): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gym->id,
            'name' => $name,
            'display_name' => $name,
            'body' => 'Template body',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);

        $template->meta_template_id = 'meta_' . fake()->unique()->numerify('##########');
        $template->save();

        return $template->refresh();
    }

    private function saveChannelSetting(Gym $gym, string $key, bool $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean'],
        );
    }
}

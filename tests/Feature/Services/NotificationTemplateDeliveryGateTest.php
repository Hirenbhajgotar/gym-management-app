<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\NotificationType;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\GymSetting;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Models\WhatsAppTemplate;
use App\Notifications\BirthdayNotification;
use App\Notifications\WhatsAppChannel;
use App\Providers\WhatsAppProviderFactory;
use App\Services\NotificationChannelResolver;
use App\Services\NotificationTemplateAvailability;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class NotificationTemplateDeliveryGateTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
    }

    public function test_approved_active_template_with_identifier_allows_whatsapp_and_mail(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            identifiers: ['twilio_template_sid' => 'HXapproved123'],
        );

        $this->assertNull(
            NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY)
        );
        $this->assertTrue(
            NotificationChannelResolver::canSendNotificationViaWhatsApp($this->gym, NotificationType::BIRTHDAY)
        );
        $this->assertSame(
            [WhatsAppChannel::class, 'mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY),
        );
    }

    /**
     * @return array<string, array{0: WhatsAppTemplateStatusEnum}>
     */
    public static function nonApprovedStatuses(): array
    {
        return [
            'draft' => [WhatsAppTemplateStatusEnum::DRAFT],
            'pending' => [WhatsAppTemplateStatusEnum::PENDING],
            'rejected' => [WhatsAppTemplateStatusEnum::REJECTED],
            'disabled' => [WhatsAppTemplateStatusEnum::DISABLED],
            'in review' => [WhatsAppTemplateStatusEnum::IN_REVIEW],
            'unsubmitted' => [WhatsAppTemplateStatusEnum::UNSUBMITTED],
        ];
    }

    #[DataProvider('nonApprovedStatuses')]
    public function test_non_approved_template_skips_whatsapp_but_keeps_mail(WhatsAppTemplateStatusEnum $status): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $this->createTemplate($status, identifiers: ['twilio_template_sid' => 'HXnotapproved123']);

        $this->assertFalse(
            NotificationChannelResolver::canSendNotificationViaWhatsApp($this->gym, NotificationType::BIRTHDAY)
        );

        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);

        $this->assertIsString($failure);
        $this->assertStringContainsString('WhatsApp delivery waits for Meta approval', $failure);
        $this->assertSame(
            ['mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY),
            'The template gate must affect WhatsApp only; mail still follows the email setting.'
        );
    }

    public function test_approved_template_with_null_active_flag_allows_whatsapp(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $template = $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            isActive: null,
            identifiers: ['twilio_template_sid' => 'HXnullactive123'],
        );

        $this->assertNull($template->is_active);
        $this->assertNull(
            NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY)
        );
        $this->assertTrue(
            NotificationChannelResolver::canSendNotificationViaWhatsApp($this->gym, NotificationType::BIRTHDAY)
        );
        $this->assertSame(
            [WhatsAppChannel::class, 'mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY)
        );
        $this->assertNotNull(
            NotificationTemplateAvailability::resolveDeliverable($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_approved_but_inactive_template_skips_whatsapp_but_keeps_mail(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            isActive: false,
            identifiers: ['twilio_template_sid' => 'HXinactive123'],
        );

        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);

        $this->assertIsString($failure);
        $this->assertStringContainsString('inactive', $failure);
        $this->assertSame(
            ['mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY)
        );
    }

    public function test_approved_active_template_without_twilio_identifier_skips_whatsapp_but_keeps_mail(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED);

        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);

        $this->assertIsString($failure);
        $this->assertStringContainsString('Twilio content SID', $failure);
        $this->assertFalse(
            NotificationTemplateAvailability::canDeliverViaWhatsApp($this->gym->id, NotificationType::BIRTHDAY)
        );
        $this->assertSame(
            ['mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY)
        );
    }

    public function test_meta_gym_requires_meta_identifier_even_when_twilio_sid_exists(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::WABA);
        $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            identifiers: ['twilio_template_sid' => 'HXwrongprovider123'],
        );

        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);

        $this->assertIsString($failure);
        $this->assertStringContainsString('Meta template ID', $failure);
        $this->assertSame(
            ['mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY)
        );
    }

    public function test_meta_gym_accepts_approved_active_template_with_meta_identifier(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::WABA);
        $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            identifiers: ['meta_template_id' => '998877665544'],
        );

        $this->assertTrue(
            NotificationChannelResolver::canSendNotificationViaWhatsApp($this->gym, NotificationType::BIRTHDAY)
        );
        $this->assertSame(
            [WhatsAppChannel::class, 'mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY)
        );
    }

    public function test_soft_deleted_template_skips_whatsapp_but_keeps_mail(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $template = $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            identifiers: ['twilio_template_sid' => 'HXdeleted123'],
        );
        $template->delete();

        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);

        $this->assertIsString($failure);
        $this->assertStringContainsString('No Gym template named', $failure);
        $this->assertSame(
            ['mail'],
            NotificationChannelResolver::getChannelsForGym($this->gym, NotificationType::BIRTHDAY)
        );
    }

    public function test_gate_failure_explains_each_blocking_setting_condition(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            identifiers: ['twilio_template_sid' => 'HXsettings123'],
        );

        $this->saveBooleanSetting('whatsapp_notifications', false);
        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);
        $this->assertIsString($failure);
        $this->assertStringContainsString('WhatsApp notifications are switched off', $failure);

        $this->saveBooleanSetting('whatsapp_notifications', true);
        $this->saveBooleanSetting(NotificationType::BIRTHDAY->value, false);
        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);
        $this->assertIsString($failure);
        $this->assertStringContainsString('notification type is switched off', $failure);

        $this->saveBooleanSetting(NotificationType::BIRTHDAY->value, true);
        $this->assertNull(
            NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY)
        );
    }

    public function test_gate_failure_explains_missing_or_inactive_whatsapp_account(): void
    {
        $this->saveBooleanSetting('whatsapp_notifications', true);
        $this->saveBooleanSetting(NotificationType::BIRTHDAY->value, true);

        $failure = NotificationChannelResolver::notificationWhatsAppGateFailure($this->gym, NotificationType::BIRTHDAY);
        $this->assertIsString($failure);
        $this->assertStringContainsString('No active WhatsApp account', $failure);
    }

    public function test_base_notification_via_skips_whatsapp_until_template_is_approved_and_keeps_mail(): void
    {
        $this->configureGym(WhatsAppProviderTypeEnum::TWILIO);
        $template = $this->createTemplate(
            WhatsAppTemplateStatusEnum::DRAFT,
            identifiers: ['twilio_template_sid' => 'HXdraft123'],
        );

        $member = GymMember::factory()->create([
            'gym_id' => $this->gym->id,
            'is_archived' => false,
            'allow_whatsapp_marketing' => true,
        ]);

        $notification = new BirthdayNotification($member);

        $this->assertSame(['mail'], $notification->via($member));

        $template->status = WhatsAppTemplateStatusEnum::APPROVED;
        $template->save();

        $this->assertSame(
            [WhatsAppChannel::class, 'mail'],
            $notification->via($member),
            'Once the template is approved and dispatchable, WhatsApp re-enters the channel list.'
        );
    }

    private function configureGym(WhatsAppProviderTypeEnum $provider): void
    {
        $this->saveBooleanSetting('whatsapp_notifications', true);
        $this->saveBooleanSetting('email_notifications', true);
        $this->saveBooleanSetting(NotificationType::BIRTHDAY->value, true);

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'provider_type' => $provider,
            'twilio_account_sid' => 'AC' . fake()->unique()->numerify('######################'),
            'twilio_auth_token' => 'token',
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+1555' . fake()->unique()->numerify('#######'),
            'country_code' => 'US',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
        ]);

        WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);
    }

    /**
     * @param  array<string, mixed>  $identifiers
     */
    private function createTemplate(
        WhatsAppTemplateStatusEnum $status,
        ?bool $isActive = true,
        array $identifiers = [],
        string $name = 'birthday_notifications',
    ): WhatsAppTemplate {
        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'name' => $name,
            'display_name' => 'Birthday Notification',
            'body' => 'Happy birthday {{1}}',
            'status' => $status,
            'is_active' => $isActive,
        ]);

        foreach ($identifiers as $column => $value) {
            $template->{$column} = $value;
        }

        $template->save();

        return $template->refresh();
    }

    private function saveBooleanSetting(string $key, bool $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $this->gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean']
        );
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\ProcessMetaTemplateWebhook;
use App\Jobs\ProcessTwilioTemplateWebhook;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Notifications\WhatsAppTemplateApprovedNotification;
use App\Notifications\WhatsAppTemplateRejectedNotification;
use App\Notifications\WhatsAppTemplateStatusChangedNotification;
use App\Services\NotificationChannelResolver;
use Illuminate\Notifications\Notification as LaravelNotification;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class TemplateStatusNotificationSettingsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        $this->owner = User::factory()->create();
        $this->gym->users()->attach($this->owner->id, ['role' => DefaultRole::GYM_OWNER->value]);
    }

    #[Test]
    public function template_status_notifications_default_on_and_use_mail_and_database(): void
    {
        $this->assertSame(
            ['mail', 'database'],
            NotificationChannelResolver::getTemplateStatusNotificationChannels($this->gym),
        );

        foreach ($this->statusNotifications() as $notification) {
            $this->assertSame(['mail', 'database'], $notification->via($this->owner));
        }
    }

    #[Test]
    public function switching_template_status_notifications_off_suppresses_both_channels(): void
    {
        $this->putSetting('template_status_notifications', false);

        $this->assertSame(
            [],
            NotificationChannelResolver::getTemplateStatusNotificationChannels($this->gym),
        );

        foreach ($this->statusNotifications() as $notification) {
            $this->assertSame([], $notification->via($this->owner));
        }
    }

    #[Test]
    public function switching_the_email_master_off_keeps_only_the_database_channel(): void
    {
        $this->putSetting('email_notifications', false);

        $this->assertSame(
            ['database'],
            NotificationChannelResolver::getTemplateStatusNotificationChannels($this->gym),
        );

        foreach ($this->statusNotifications() as $notification) {
            $this->assertSame(['database'], $notification->via($this->owner));
        }
    }

    #[Test]
    public function missing_or_blank_template_status_and_email_rows_fall_back_to_on(): void
    {
        GymSetting::query()
            ->where('gym_id', $this->gym->id)
            ->whereIn('key', ['template_status_notifications', 'email_notifications'])
            ->delete();

        $this->assertSame(
            ['mail', 'database'],
            NotificationChannelResolver::getTemplateStatusNotificationChannels($this->gym),
        );

        GymSetting::query()
            ->where('gym_id', $this->gym->id)
            ->whereIn('key', ['template_status_notifications', 'email_notifications'])
            ->update(['value' => null]);

        $this->assertSame(
            ['mail', 'database'],
            NotificationChannelResolver::getTemplateStatusNotificationChannels($this->gym),
        );
    }

    #[Test]
    public function template_status_off_suppresses_channels_even_when_email_master_is_off(): void
    {
        $this->putSetting('template_status_notifications', false);
        $this->putSetting('email_notifications', false);

        $this->assertSame(
            [],
            NotificationChannelResolver::getTemplateStatusNotificationChannels($this->gym),
        );
    }

    #[Test]
    public function meta_webhook_notifies_the_owner_with_mail_and_database_by_default(): void
    {
        Notification::fake();

        $template = $this->metaTemplate();

        (new ProcessMetaTemplateWebhook('waba_439', 'meta_439', 'APPROVED'))->handle();

        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $template->refresh()->status);

        Notification::assertSentTo(
            $this->owner,
            WhatsAppTemplateApprovedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['mail', 'database'],
        );
    }

    #[Test]
    public function meta_webhook_suppresses_the_notification_when_template_status_notifications_are_off(): void
    {
        Notification::fake();
        $this->putSetting('template_status_notifications', false);

        $template = $this->metaTemplate();

        (new ProcessMetaTemplateWebhook('waba_439', 'meta_439', 'APPROVED'))->handle();

        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $template->refresh()->status);
        Notification::assertNothingSent();
    }

    #[Test]
    public function meta_webhook_keeps_only_the_database_channel_when_the_email_master_is_off(): void
    {
        Notification::fake();
        $this->putSetting('email_notifications', false);

        $this->metaTemplate();

        (new ProcessMetaTemplateWebhook('waba_439', 'meta_439', 'APPROVED'))->handle();

        Notification::assertSentTo(
            $this->owner,
            WhatsAppTemplateApprovedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
    }

    #[Test]
    public function twilio_webhook_suppresses_the_notification_when_template_status_notifications_are_off(): void
    {
        Notification::fake();
        $this->putSetting('template_status_notifications', false);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtwilio_439_off',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        (new ProcessTwilioTemplateWebhook('HXtwilio_439_off', 'approved'))->handle();

        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $template->refresh()->status);
        Notification::assertNothingSent();
    }

    #[Test]
    public function twilio_webhook_keeps_only_the_database_channel_when_the_email_master_is_off(): void
    {
        Notification::fake();
        $this->putSetting('email_notifications', false);

        WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtwilio_439_email_off',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        (new ProcessTwilioTemplateWebhook('HXtwilio_439_email_off', 'approved'))->handle();

        Notification::assertSentTo(
            $this->owner,
            WhatsAppTemplateApprovedNotification::class,
            fn ($notification, array $channels): bool => $channels === ['database'],
        );
    }

    #[Test]
    #[DataProvider('statusNotificationClassProvider')]
    public function each_status_notification_class_respects_the_shared_channels(string $notificationClass): void
    {
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $this->gym->id]);
        $notification = $this->makeStatusNotification($notificationClass, $template);

        $this->assertSame(['mail', 'database'], $notification->via($this->owner));

        $this->putSetting('email_notifications', false);
        $this->assertSame(['database'], $notification->via($this->owner));

        $this->putSetting('template_status_notifications', false);
        $this->assertSame([], $notification->via($this->owner));
    }

    /**
     * @return array<string, array{0: class-string<LaravelNotification>}>
     */
    public static function statusNotificationClassProvider(): array
    {
        return [
            'approved' => [WhatsAppTemplateApprovedNotification::class],
            'rejected' => [WhatsAppTemplateRejectedNotification::class],
            'status changed' => [WhatsAppTemplateStatusChangedNotification::class],
        ];
    }

    /**
     * @return list<LaravelNotification>
     */
    private function statusNotifications(): array
    {
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $this->gym->id]);

        return [
            new WhatsAppTemplateApprovedNotification($template),
            new WhatsAppTemplateRejectedNotification($template),
            new WhatsAppTemplateStatusChangedNotification(
                $template,
                WhatsAppTemplateStatusEnum::PENDING,
                'DRAFT',
            ),
        ];
    }

    /**
     * @param  class-string<LaravelNotification>  $notificationClass
     */
    private function makeStatusNotification(string $notificationClass, WhatsAppTemplate $template): LaravelNotification
    {
        return match ($notificationClass) {
            WhatsAppTemplateApprovedNotification::class => new WhatsAppTemplateApprovedNotification($template),
            WhatsAppTemplateRejectedNotification::class => new WhatsAppTemplateRejectedNotification($template),
            default => new WhatsAppTemplateStatusChangedNotification(
                $template,
                WhatsAppTemplateStatusEnum::PENDING,
                'DRAFT',
            ),
        };
    }

    private function metaTemplate(): WhatsAppTemplate
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'waba_id' => 'waba_439',
            'status' => 'active',
            'verification_status' => 'verified',
        ]);

        return WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'meta_439',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);
    }

    private function putSetting(string $key, bool $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $this->gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean'],
        );
    }
}

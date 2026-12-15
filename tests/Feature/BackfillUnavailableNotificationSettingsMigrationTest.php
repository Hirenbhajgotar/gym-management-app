<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppTemplate;
use Illuminate\Database\Migrations\Migration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class BackfillUnavailableNotificationSettingsMigrationTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    /**
     * @var list<string>
     */
    private const PER_TYPE_KEYS = [
        'birthday_notifications',
        'membership_expiry_notifications',
        'attendance_reminders',
        'class_reminders',
        'payment_reminders',
        'followup_reminders',
        'lead_reminders_notifications',
        'welcome_notifications',
        'promotional_notifications',
        'biometric_consent_notifications',
    ];

    #[Test]
    public function it_switches_off_stored_on_settings_that_have_no_matching_template(): void
    {
        $gym = Gym::factory()->create();

        foreach (self::PER_TYPE_KEYS as $key) {
            $this->putSetting($gym, $key, 'true');
        }

        $this->runMigrationUp();

        foreach (self::PER_TYPE_KEYS as $key) {
            $this->assertFalse(
                $this->settingValue($gym, $key),
                "Expected {$key} to be switched off because no matching Gym template exists.",
            );
        }
    }

    /**
     * @return array<string, array{0: WhatsAppTemplateStatusEnum}>
     */
    public static function templateStatusProvider(): array
    {
        return [
            'draft' => [WhatsAppTemplateStatusEnum::DRAFT],
            'pending' => [WhatsAppTemplateStatusEnum::PENDING],
            'approved' => [WhatsAppTemplateStatusEnum::APPROVED],
            'rejected' => [WhatsAppTemplateStatusEnum::REJECTED],
        ];
    }

    #[Test]
    #[DataProvider('templateStatusProvider')]
    public function it_keeps_a_setting_on_when_a_non_deleted_gym_template_matches_regardless_of_status(
        WhatsAppTemplateStatusEnum $status,
    ): void {
        $gym = Gym::factory()->create();

        WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'class_reminders',
            'status' => $status,
        ]);

        $this->putSetting($gym, 'class_reminders', 'true');

        $this->runMigrationUp();

        $this->assertTrue($this->settingValue($gym, 'class_reminders'));
    }

    #[Test]
    public function it_switches_off_a_setting_when_the_matching_template_is_soft_deleted(): void
    {
        $gym = Gym::factory()->create();

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'class_reminders',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $template->delete();
        $this->putSetting($gym, 'class_reminders', 'true');

        $this->runMigrationUp();

        $this->assertFalse($this->settingValue($gym, 'class_reminders'));
    }

    #[Test]
    public function it_ignores_another_gyms_template_and_default_blueprints(): void
    {
        $gym = Gym::factory()->create();
        $otherGym = Gym::factory()->create();

        WhatsAppTemplate::factory()->create([
            'gym_id' => $otherGym->id,
            'name' => 'class_reminders',
        ]);

        WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'class_reminders',
        ]);

        $this->putSetting($gym, 'class_reminders', 'true');

        $this->runMigrationUp();

        $this->assertFalse($this->settingValue($gym, 'class_reminders'));
    }

    #[Test]
    public function it_does_not_touch_master_or_non_per_type_settings(): void
    {
        $gym = Gym::factory()->create();

        $this->putSetting($gym, 'email_notifications', 'true');
        $this->putSetting($gym, 'whatsapp_notifications', 'true');
        $this->putSetting($gym, 'template_status_notifications', 'true');
        $this->putSetting($gym, 'enable_low_balance_alerts', 'true');

        $this->runMigrationUp();

        $this->assertTrue($this->settingValue($gym, 'email_notifications'));
        $this->assertTrue($this->settingValue($gym, 'whatsapp_notifications'));
        $this->assertTrue($this->settingValue($gym, 'template_status_notifications'));
        $this->assertTrue($this->settingValue($gym, 'enable_low_balance_alerts'));
    }

    #[Test]
    public function it_leaves_settings_that_are_already_off_off(): void
    {
        $gym = Gym::factory()->create();

        $this->putSetting($gym, 'class_reminders', 'false');

        $this->runMigrationUp();

        $this->assertFalse($this->settingValue($gym, 'class_reminders'));
    }

    private function migration(): Migration
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_15_000000_disable_unavailable_notification_settings.php');

        return $migration;
    }

    private function runMigrationUp(): void
    {
        $migration = $this->migration();

        $this->assertTrue(method_exists($migration, 'up'));
        call_user_func([$migration, 'up']);
    }

    private function putSetting(Gym $gym, string $key, string $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean'],
        );
    }

    private function settingValue(Gym $gym, string $key): ?bool
    {
        return GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', $key)
            ->first()
            ?->value;
    }
}

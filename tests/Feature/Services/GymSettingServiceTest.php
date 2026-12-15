<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Gym;
use App\Models\GymSetting;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class GymSettingServiceTest extends TestCase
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

    public function test_new_gym_seeds_email_notifications_master_on(): void
    {
        $gym = Gym::factory()->create();

        $setting = GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', 'email_notifications')
            ->first();

        $this->assertNotNull($setting);
        $this->assertTrue($setting->value);
    }

    #[Test]
    public function test_new_gym_seeds_template_status_notifications_on(): void
    {
        $gym = Gym::factory()->create();

        $setting = GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', 'template_status_notifications')
            ->first();

        $this->assertNotNull($setting);
        $this->assertTrue($setting->value);
    }

    #[Test]
    public function test_new_gym_seeds_every_per_type_notification_setting_off(): void
    {
        $gym = Gym::factory()->create();

        foreach (self::PER_TYPE_KEYS as $key) {
            $setting = GymSetting::query()
                ->where('gym_id', $gym->id)
                ->where('key', $key)
                ->first();

            $this->assertNotNull($setting, "Expected new gym seeding to create {$key}.");
            $this->assertFalse($setting->value, "Expected {$key} to be seeded off.");
        }
    }

    #[Test]
    public function test_new_gym_seeds_class_welcome_and_promotional_settings(): void
    {
        $gym = Gym::factory()->create();

        foreach (['class_reminders', 'welcome_notifications', 'promotional_notifications'] as $key) {
            $this->assertDatabaseHas('gym_settings', [
                'gym_id' => $gym->id,
                'key' => $key,
                'type' => 'boolean',
            ]);
        }
    }
}

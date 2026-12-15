<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Gym;
use App\Models\GymSetting;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class GymSettingServiceTest extends TestCase
{
    use ReusesMigratedTestDatabase;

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
}

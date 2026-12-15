<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\Gym;
use App\Models\GymSetting;

class GymSettingService
{
    public function createDefaultSettings(Gym $gym): void
    {
        $settings = [
            NotificationChannelResolver::EMAIL_NOTIFICATIONS_KEY => true,
            NotificationChannelResolver::WHATSAPP_NOTIFICATIONS_KEY => true,
            NotificationChannelResolver::TEMPLATE_STATUS_NOTIFICATIONS_KEY => true,
            'enable_low_balance_alerts' => true,
        ];

        foreach (NotificationType::cases() as $type) {
            $settings[$type->value] = false;
        }

        foreach ($settings as $key => $value) {
            GymSetting::query()->updateOrCreate(['gym_id' => $gym->id, 'key' => $key], ['value' => $value, 'type' => gettype($value)]);
        }
    }
}

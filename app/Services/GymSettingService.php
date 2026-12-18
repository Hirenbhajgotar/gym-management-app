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
            NotificationChannelResolver::LOW_BALANCE_ALERTS_KEY => true,
        ];

        foreach (NotificationType::cases() as $type) {
            $settings[$type->value] = false;
        }

        foreach ($settings as $key => $value) {
            $this->setSetting($gym->id, $key, $value);
        }
    }

    public function setSetting(int $gymId, string $key, mixed $value): void
    {
        $type = match (true) {
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'float',
            default => gettype($value),
        };

        $storedValue = is_scalar($value) && ! is_bool($value) ? (string) $value : $value;

        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gymId, 'key' => $key],
            ['value' => $storedValue, 'type' => $type],
        );
    }
}

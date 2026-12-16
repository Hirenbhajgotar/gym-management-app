<?php

declare(strict_types=1);

namespace App\Actions\WhatsAppTemplate;

use App\Jobs\DeleteProviderTemplateJob;
use App\Models\WhatsAppTemplate;
use App\Services\GymSettingService;
use App\Services\NotificationChannelResolver;

/**
 * Single deletion seam for Gym templates and Default blueprints.
 *
 * Gym templates switch off their matching notification setting, soft-delete the
 * local row immediately (retained for the 30-day name cooldown) and queue the
 * provider-side deletion. Default blueprints are local-only and never touch a
 * provider account.
 */
final class DeleteTemplateAction
{
    public function __construct(
        private readonly GymSettingService $gymSettings,
    ) {}

    public function __invoke(WhatsAppTemplate $template, bool $queueProviderDeletion = true): bool
    {
        if ($template->is_default || blank($template->gym_id)) {
            return (bool) $template->delete();
        }

        $this->disableMatchingNotificationSetting($template);

        if (! $template->trashed()) {
            $template->delete();
        }

        if ($queueProviderDeletion) {
            DeleteProviderTemplateJob::dispatch($template->id);
        }

        return true;
    }

    private function disableMatchingNotificationSetting(WhatsAppTemplate $template): void
    {
        $key = $template->name;

        if (! in_array($key, NotificationChannelResolver::perTypeNotificationSettingKeys(), true)) {
            return;
        }

        $this->gymSettings->setSetting((int) $template->gym_id, $key, false);
    }
}

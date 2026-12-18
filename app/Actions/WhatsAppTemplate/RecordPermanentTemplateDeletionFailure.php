<?php

declare(strict_types=1);

namespace App\Actions\WhatsAppTemplate;

use App\Models\WhatsAppTemplate;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;

/**
 * Persists a permanent provider-deletion failure on a Gym template and notifies
 * administrators once, so cleanup and job redelivery stop retrying and stop
 * repeating the alert.
 */
final class RecordPermanentTemplateDeletionFailure
{
    public function __invoke(WhatsAppTemplate $template, string $reason): bool
    {
        if ($template->provider_deletion_permanent_failure_at !== null) {
            return false;
        }

        $template->provider_deletion_permanent_failure_at = now();
        $template->provider_deletion_failure_reason = $reason;
        $template->save();

        Log::error('WhatsApp template deletion failed permanently', [
            'template_id' => $template->id,
            'gym_id' => $template->gym_id,
            'name' => $template->name,
            'error' => $reason,
        ]);

        NotificationService::notifyAdmins(
            'WhatsApp template deletion failed permanently',
            "The provider template \"{$template->name}\" could not be permanently deleted: {$reason}. The local record remains soft-deleted.",
            'danger',
        );

        return true;
    }
}

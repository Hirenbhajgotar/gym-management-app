<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\WhatsAppTemplate;
use Illuminate\Support\Carbon;

/**
 * Meta and Twilio lock a deleted template name for 30 days.
 *
 * The soft-deleted row is retained for that window and doubles as the local
 * cooldown guard. Validation consults deleted_at rather than the cleanup
 * command schedule, so a name becomes reusable after 30 days even when the
 * nightly cleanup has not force-deleted the row yet.
 */
final class TemplateNameCooldown
{
    public const COOLDOWN_DAYS = 30;

    public static function availableAfter(int $gymId, string $name): ?Carbon
    {
        if (blank($name)) {
            return null;
        }

        $threshold = now()->subDays(self::COOLDOWN_DAYS);

        $deleted = WhatsAppTemplate::onlyTrashed()
            ->where('gym_id', $gymId)
            ->where('name', $name)
            ->where('deleted_at', '>', $threshold)
            ->orderByDesc('deleted_at')
            ->first();

        if (! $deleted?->deleted_at) {
            return null;
        }

        return $deleted->deleted_at->copy()->addDays(self::COOLDOWN_DAYS);
    }

    public static function message(string $name, Carbon $availableAfter): string
    {
        return sprintf(
            'The template name "%s" was deleted recently and is locked by Meta and Twilio for %d days. It can be reused after %s.',
            $name,
            self::COOLDOWN_DAYS,
            $availableAfter->toDateString(),
        );
    }
}

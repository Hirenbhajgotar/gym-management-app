<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

/**
 * Inspects signed Meta webhook envelopes without applying any state.
 */
final class MetaWebhookPayload
{
    /**
     * Whether the envelope contains at least one delivery-status entry:
     * entry -> changes -> field: messages -> value.statuses.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function hasDeliveryStatusChanges(array $payload): bool
    {
        $entries = $payload['entry'] ?? null;

        if (! is_array($entries)) {
            return false;
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $changes = $entry['changes'] ?? null;

            if (! is_array($changes)) {
                continue;
            }

            foreach ($changes as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (! is_array($value)) {
                    continue;
                }

                $statuses = $value['statuses'] ?? null;

                if (is_array($statuses) && $statuses !== []) {
                    return true;
                }
            }
        }

        return false;
    }
}

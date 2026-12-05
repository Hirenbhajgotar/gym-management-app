<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;

/**
 * The provider-neutral delivery vocabulary shared by Meta and Twilio.
 *
 * The enum stays local to the ingestion service: it owns the mapping from one
 * provider status to the recipient and usage-log statuses, so the two write
 * targets cannot drift apart.
 */
enum DeliveryStatus: string
{
    case SENT = 'sent';
    case DELIVERED = 'delivered';
    case READ = 'read';
    case FAILED = 'failed';
    case UNDELIVERED = 'undelivered';

    public static function fromProviderStatus(string $status): ?self
    {
        return self::tryFrom(strtolower(trim($status)));
    }

    public function isFailure(): bool
    {
        return $this === self::FAILED || $this === self::UNDELIVERED;
    }

    public function isDeliveredOrRead(): bool
    {
        return $this === self::DELIVERED || $this === self::READ;
    }

    public function recipientStatus(): WhatsAppBroadcastRecipientStatusEnum
    {
        return match ($this) {
            self::SENT => WhatsAppBroadcastRecipientStatusEnum::SENT,
            self::DELIVERED => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            self::READ => WhatsAppBroadcastRecipientStatusEnum::READ,
            self::FAILED, self::UNDELIVERED => WhatsAppBroadcastRecipientStatusEnum::FAILED,
        };
    }

    public function usageLogStatus(): WhatsAppUsageLogStatusEnum
    {
        return match ($this) {
            self::SENT => WhatsAppUsageLogStatusEnum::SENT,
            self::DELIVERED, self::READ => WhatsAppUsageLogStatusEnum::DELIVERED,
            self::FAILED, self::UNDELIVERED => WhatsAppUsageLogStatusEnum::FAILED,
        };
    }
}

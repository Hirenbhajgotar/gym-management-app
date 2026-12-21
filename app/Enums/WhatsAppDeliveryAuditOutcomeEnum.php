<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What the shared delivery-status ingestion did with a provider callback.
 */
enum WhatsAppDeliveryAuditOutcomeEnum: string
{
    case APPLIED = 'applied';
    case UNCHANGED = 'unchanged';
    case UNMATCHED = 'unmatched';
}

<?php

declare(strict_types=1);

namespace App\ValueObjects\WhatsApp;

use App\Enums\WhatsAppAccountStateChangeKindEnum;

/**
 * One validated account or phone-number state change parsed from a signed
 * Meta webhook envelope.
 *
 * The identifier is the phone number for phone-scoped changes and the WABA id
 * for account-scoped changes. It is used to resolve the phone inside the
 * owning tenant and is always masked in logs.
 */
final readonly class MetaAccountStateChange
{
    public function __construct(
        public WhatsAppAccountStateChangeKindEnum $kind,
        public string $wabaId,
        public int $time,
        public string $value,
        public string $identifier,
    ) {}
}

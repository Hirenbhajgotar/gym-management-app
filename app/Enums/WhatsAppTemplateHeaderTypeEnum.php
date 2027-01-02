<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Header modality for a WhatsApp template.
 *
 * Stored as a plain nullable string column with a PHP enum cast; never a
 * native database enum.
 */
enum WhatsAppTemplateHeaderTypeEnum: string implements HasDescription, HasLabel
{
    case NONE = 'none';
    case TEXT = 'text';
    case IMAGE = 'image';
    case DOCUMENT = 'document';

    public function getLabel(): string
    {
        return match ($this) {
            self::NONE => 'None',
            self::TEXT => 'Text',
            self::IMAGE => 'Image',
            self::DOCUMENT => 'Document',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::NONE => 'Body-only message with no header.',
            self::TEXT => 'A short title above the message body.',
            self::IMAGE => 'An image above the message body.',
            self::DOCUMENT => 'A document above the message body.',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function toSelectArray(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case): array => [$case->value => $case->getLabel()])
            ->all();
    }
}

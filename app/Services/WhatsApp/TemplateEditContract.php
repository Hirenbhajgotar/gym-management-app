<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\WhatsAppTemplate;
use Illuminate\Validation\ValidationException;

/**
 * Shared edit rules for Gym templates.
 *
 * A Gym template keeps its provider-facing name for life, and its content can
 * only change while it is DRAFT or REJECTED so the local copy cannot drift
 * from what Meta approved.
 */
final class TemplateEditContract
{
    public const IMMUTABLE_NAME_MESSAGE = 'The internal name cannot be changed once a template is created.';

    /**
     * @var array<int, WhatsAppTemplateStatusEnum>
     */
    public const EDITABLE_CONTENT_STATUSES = [
        WhatsAppTemplateStatusEnum::DRAFT,
        WhatsAppTemplateStatusEnum::REJECTED,
    ];

    /**
     * @var array<int, string>
     */
    public const LOCKED_CONTENT_FIELDS = [
        'body',
        'display_name',
        'category',
        'header_type',
        'header_text',
        'footer',
        'media_path',
        'media_filename',
        'media_mime',
        'media_size',
        'variable_placeholder',
        'variables',
        'variable_count',
    ];

    public static function isGymOwned(?WhatsAppTemplate $record): bool
    {
        return $record !== null && filled($record->gym_id);
    }

    public static function canEditContent(?WhatsAppTemplate $record): bool
    {
        if ($record === null || ! self::isGymOwned($record)) {
            return true;
        }

        return in_array($record->status, self::EDITABLE_CONTENT_STATUSES, true);
    }

    public static function isContentLocked(?WhatsAppTemplate $record): bool
    {
        return self::isGymOwned($record) && ! self::canEditContent($record);
    }

    /**
     * Enforce the edit contract on the server so a tampered payload cannot
     * rename a Gym template or change content while Meta owns a copy of it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function enforceEditConstraints(?WhatsAppTemplate $record, array $data): array
    {
        if ($record === null || ! self::isGymOwned($record)) {
            return $data;
        }

        if (array_key_exists('name', $data) && $data['name'] !== $record->name) {
            throw ValidationException::withMessages([
                'name' => self::IMMUTABLE_NAME_MESSAGE,
            ]);
        }

        if (! self::canEditContent($record)) {
            foreach (self::LOCKED_CONTENT_FIELDS as $field) {
                $data[$field] = $record->getAttribute($field);
            }
        }

        return $data;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use Illuminate\Validation\ValidationException;

/**
 * Shared provider- and status-aware edit rules for Gym templates.
 *
 * A Gym template keeps its provider-facing name for life. Draft and Rejected
 * templates are editable on both providers; Approved Meta templates unlock
 * every content group for re-approval (ADR-0025 DEC-002 amendment) while
 * Pending, In Review, Disabled, and Unsubmitted templates stay read-only.
 */
final class TemplateEditContract
{
    public const IMMUTABLE_NAME_MESSAGE = 'The internal name cannot be changed once a template is created.';

    public const META_CATEGORY_LOCKED_MESSAGE = 'The Meta category cannot be changed once the template is Approved.';

    public const READ_ONLY_HINT_SUFFIX = 'Only Draft and Rejected templates can be edited, plus Approved Meta templates for re-approval (ADR-0025 DEC-002 amendment).';

    public const META_REAPPROVAL_HINT = 'This template is Approved. You can edit the body, header, footer, and media together. Saving changes sends the full template to Meta for re-approval and marks it Pending until review completes. The internal name and Meta category stay locked (ADR-0025 DEC-002 amendment).';

    /**
     * @var array<int, WhatsAppTemplateStatusEnum>
     */
    public const EDITABLE_CONTENT_STATUSES = [
        WhatsAppTemplateStatusEnum::DRAFT,
        WhatsAppTemplateStatusEnum::REJECTED,
    ];

    /**
     * Content fields restored from the stored record whenever content is
     * read-only, so a tampered payload cannot mutate them.
     *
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

    /**
     * Resolve the provider that owns a template row, falling back to the
     * caller-supplied tenant provider and then the gym's current provider.
     */
    public static function resolveProviderType(?WhatsAppTemplate $record, ?string $providerType = null): ?string
    {
        if ($record === null) {
            return $providerType;
        }

        $fallback = $providerType;

        if ($fallback === null && self::isGymOwned($record)) {
            $fallback = WhatsAppProviderFactory::getProviderForGym((int) $record->gym_id);
        }

        return WhatsAppProviderFactory::providerTypeForTemplate($record, $fallback) ?? $fallback;
    }

    public static function canEditContent(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        if ($record === null || ! self::isGymOwned($record)) {
            return true;
        }

        if (in_array($record->status, self::EDITABLE_CONTENT_STATUSES, true)) {
            return true;
        }

        return $record->status === WhatsAppTemplateStatusEnum::APPROVED
            && self::resolveProviderType($record, $providerType) === WhatsAppProviderTypeEnum::WABA->value;
    }

    public static function isContentLocked(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        return self::isGymOwned($record) && ! self::canEditContent($record, $providerType);
    }

    public static function canEditCategory(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        if (! self::canEditContent($record, $providerType)) {
            return false;
        }

        if ($record === null || ! self::isGymOwned($record)) {
            return true;
        }

        if ($record->status !== WhatsAppTemplateStatusEnum::APPROVED) {
            return true;
        }

        return self::resolveProviderType($record, $providerType) !== WhatsAppProviderTypeEnum::WABA->value;
    }

    public static function isCategoryLocked(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        return self::isGymOwned($record) && ! self::canEditCategory($record, $providerType);
    }

    /**
     * Enforce the edit contract on the server so a tampered payload cannot
     * rename a Gym template or change content while the provider owns a copy
     * of it. The Meta category also stays locked once the template is
     * Approved, even while its content becomes editable for re-approval.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function enforceEditConstraints(?WhatsAppTemplate $record, array $data, ?string $providerType = null): array
    {
        if ($record === null || ! self::isGymOwned($record)) {
            return $data;
        }

        if (array_key_exists('name', $data) && $data['name'] !== $record->name) {
            throw ValidationException::withMessages([
                'name' => self::IMMUTABLE_NAME_MESSAGE,
            ]);
        }

        if (! self::canEditContent($record, $providerType)) {
            foreach (self::LOCKED_CONTENT_FIELDS as $field) {
                $data[$field] = $record->getAttribute($field);
            }

            return $data;
        }

        if (! self::canEditCategory($record, $providerType)) {
            $data['category'] = $record->getAttribute('category');
        }

        return $data;
    }

    public static function readOnlyHint(?WhatsAppTemplate $record, ?string $providerType = null): ?string
    {
        if (! self::isContentLocked($record, $providerType)) {
            return null;
        }

        $statusLabel = $record?->status?->getLabel() ?? 'this status';

        return 'This template is ' . $statusLabel . '. Template content is read-only while it is '
            . $statusLabel . ' so your local copy cannot drift from what the provider approved. '
            . self::READ_ONLY_HINT_SUFFIX;
    }

    public static function reapprovalHint(?WhatsAppTemplate $record, ?string $providerType = null): ?string
    {
        if ($record === null || ! self::isGymOwned($record)) {
            return null;
        }

        if ($record->status !== WhatsAppTemplateStatusEnum::APPROVED) {
            return null;
        }

        if (self::resolveProviderType($record, $providerType) !== WhatsAppProviderTypeEnum::WABA->value) {
            return null;
        }

        return self::META_REAPPROVAL_HINT;
    }
}

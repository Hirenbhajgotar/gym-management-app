<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Facades\Log;

enum WhatsAppTemplateStatusEnum: string implements HasColor, HasDescription, HasLabel
{
    case DRAFT = 'draft';
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case DISABLED = 'disabled';
    case UNSUBMITTED = 'unsubmitted';
    case IN_REVIEW = 'in_review';

    public function getLabel(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::PENDING => 'Pending',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
            self::DISABLED => 'Disabled',
            self::UNSUBMITTED => 'Unsubmitted',
            self::IN_REVIEW => 'In Review',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::DRAFT => 'gray',
            self::PENDING => 'warning',
            self::APPROVED => 'success',
            self::REJECTED => 'danger',
            self::DISABLED => 'gray',
            self::UNSUBMITTED => 'gray',
            self::IN_REVIEW => 'gray',
        };
    }

    /**
     * Short, state-specific hint under the status badge, named after the
     * provider that owns the template when one is known. The owning resource
     * decides whether a draft is actually submittable before asking.
     */
    public function getDescription(?WhatsAppProviderTypeEnum $provider = null): ?string
    {
        return match ($this) {
            self::DRAFT => 'Not submitted — submit it for approval.',
            self::PENDING => match ($provider) {
                WhatsAppProviderTypeEnum::WABA => 'Waiting for Meta review — usually a few hours.',
                WhatsAppProviderTypeEnum::TWILIO => 'Waiting for Twilio approval — usually a few hours.',
                default => 'Waiting for review — usually a few hours.',
            },
            self::IN_REVIEW => match ($provider) {
                WhatsAppProviderTypeEnum::WABA => 'Under Meta review — no action needed.',
                WhatsAppProviderTypeEnum::TWILIO => 'Under Twilio review — no action needed.',
                default => 'Under review — no action needed.',
            },
            self::REJECTED => match ($provider) {
                WhatsAppProviderTypeEnum::WABA => 'Meta rejected it — fix the content, then resubmit.',
                WhatsAppProviderTypeEnum::TWILIO => 'Twilio rejected it — fix the content, then resubmit.',
                default => 'Rejected — fix the content, then resubmit.',
            },
            self::DISABLED => match ($provider) {
                WhatsAppProviderTypeEnum::WABA => 'Paused or disabled by Meta — not usable.',
                WhatsAppProviderTypeEnum::TWILIO => 'Paused or disabled by Twilio — not usable.',
                default => 'Paused or disabled — not usable.',
            },
            self::APPROVED, self::UNSUBMITTED => null,
        };
    }

    public static function fromMetaTemplateStatus(?string $status): self
    {
        if ($status === null || $status === '' || strtoupper($status) === 'NONE') {
            return self::DRAFT;
        }

        return match (strtoupper($status)) {
            'APPROVED', 'ACTIVE' => self::APPROVED,
            'REJECTED' => self::REJECTED,
            'PENDING' => self::PENDING,
            'IN_REVIEW' => self::IN_REVIEW,
            'DISABLED', 'IN_APPEAL', 'PAUSED', 'LIMIT_EXCEEDED', 'PENDING_DELETION' => self::DISABLED,
            default => self::logAndFallback($status),
        };
    }

    private static function logAndFallback(?string $status): self
    {
        Log::warning('Unknown Meta Template Manager status encountered', [
            'status' => $status,
            'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5),
        ]);

        return self::DRAFT;
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Facades\Log;

enum WhatsAppAccountVerificationStatusEnum: string implements HasColor, HasIcon, HasLabel
{
    case PENDING = 'pending';
    case IN_REVIEW = 'in_review';
    case VERIFIED = 'verified';
    case NOT_VERIFIED = 'not_verified';
    case REJECTED = 'rejected';
    case FAILED = 'failed';
    case EXPIRED = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
            self::IN_REVIEW => 'In Review',
            self::VERIFIED => 'Verified',
            self::NOT_VERIFIED => 'Not Verified',
            self::REJECTED => 'Rejected',
            self::FAILED => 'Failed',
            self::EXPIRED => 'Expired',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::IN_REVIEW => 'info',
            self::VERIFIED => 'success',
            self::NOT_VERIFIED => 'warning',
            self::REJECTED => 'danger',
            self::FAILED => 'danger',
            self::EXPIRED => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::PENDING => 'heroicon-o-pause',
            self::IN_REVIEW => 'heroicon-o-clock',
            self::VERIFIED => 'heroicon-o-check-circle',
            self::NOT_VERIFIED => 'heroicon-o-exclamation-triangle',
            self::REJECTED => 'heroicon-o-x-mark',
            self::FAILED => 'heroicon-o-x-mark',
            self::EXPIRED => 'heroicon-o-x-mark',
        };
    }

    /**
     * Map Meta WABA verification status to WhatsAppAccountVerificationStatusEnum.
     */
    public static function fromMetaVerificationStatus(?string $status): self
    {
        if ($status === null || $status === '' || strtoupper($status) === 'NONE') {
            return self::NOT_VERIFIED;
        }

        return match (strtoupper($status)) {
            'VERIFIED', 'APPROVED' => self::VERIFIED,
            'NOT_VERIFIED', 'UNVERIFIED', 'DISCARDED' => self::NOT_VERIFIED,
            'IN_REVIEW', 'PENDING' => self::IN_REVIEW,
            'REJECTED', 'REVOKED' => self::REJECTED,
            'FAILED' => self::FAILED,
            'EXPIRED' => self::EXPIRED,
            default => self::logAndFallback($status),
        };
    }

    private static function logAndFallback(?string $status): self
    {
        Log::warning('Unknown Meta WABA verification status encountered', [
            'status' => $status,
            'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5),
        ]);

        return self::NOT_VERIFIED;
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum WhatsAppBroadcastStatusEnum: string implements HasColor, HasIcon, HasLabel
{
    case DRAFT = 'draft';
    case SCHEDULED = 'scheduled';
    case SENDING = 'sending';
    case COMPLETED = 'completed';
    case COMPLETED_WITH_ERRORS = 'completed_with_errors';
    case CANCELLED = 'cancelled';
    case FAILED = 'failed';
    case SKIPPED = 'skipped';

    public function getLabel(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::SCHEDULED => 'Scheduled',
            self::SENDING => 'Sending',
            self::COMPLETED => 'Completed',
            self::COMPLETED_WITH_ERRORS => 'Completed with Errors',
            self::CANCELLED => 'Cancelled',
            self::FAILED => 'Failed',
            self::SKIPPED => 'Skipped',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::DRAFT => 'gray',
            self::SCHEDULED => 'blue',
            self::SENDING => 'warning',
            self::COMPLETED => 'success',
            self::COMPLETED_WITH_ERRORS => 'warning',
            self::CANCELLED => 'danger',
            self::FAILED => 'danger',
            self::SKIPPED => 'warning',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::DRAFT => 'heroicon-m-pencil-square',
            self::SCHEDULED => 'heroicon-m-clock',
            self::SENDING => 'heroicon-m-paper-airplane',
            self::COMPLETED => 'heroicon-m-check-circle',
            self::COMPLETED_WITH_ERRORS => 'heroicon-m-exclamation-triangle',
            self::CANCELLED => 'heroicon-m-x-circle',
            self::FAILED => 'heroicon-m-x-circle',
            self::SKIPPED => 'heroicon-m-forward',
        };
    }

    /**
     * A broadcast is "non-counting" when it has not consumed a send slot yet
     * (never sent / failed / cancelled). These statuses are excluded from the
     * daily-quota count and cooldown calculation.
     */
    public function isNonCounting(): bool
    {
        return in_array($this, [self::DRAFT, self::CANCELLED, self::FAILED, self::SKIPPED], true);
    }

    /**
     * A broadcast is "finished" once it has reached a terminal completed/cancelled
     * state and should not be dispatched again.
     */
    public function isFinished(): bool
    {
        return in_array($this, [self::COMPLETED, self::COMPLETED_WITH_ERRORS, self::CANCELLED, self::FAILED, self::SKIPPED], true);
    }

    /**
     * Compute terminal status from sent, failed, and target counts.
     */
    public static function fromCounts(int $sent, int $failed, int $target): self
    {
        if ($sent > 0 && $failed > 0) {
            return self::COMPLETED_WITH_ERRORS;
        }

        if ($sent > 0) {
            return self::COMPLETED;
        }

        if ($failed > 0 || $target > 0) {
            return self::FAILED;
        }

        return self::COMPLETED;
    }

    /**
     * @return array<int, string>
     */
    public static function nonCountingValues(): array
    {
        return [self::DRAFT->value, self::CANCELLED->value, self::FAILED->value, self::SKIPPED->value];
    }
}

<?php

declare(strict_types=1);

namespace App\DTOs\WhatsAppTemplates;

readonly class TemplateDeletionResult
{
    public function __construct(
        public bool $success,
        public bool $permanentFailure = false,
        public ?string $error = null,
    ) {}

    public static function success(): self
    {
        return new self(success: true);
    }

    public static function transientFailure(string $error): self
    {
        return new self(success: false, error: $error);
    }

    public static function permanentFailure(string $error): self
    {
        return new self(success: false, permanentFailure: true, error: $error);
    }

    public function isTransientFailure(): bool
    {
        return ! $this->success && ! $this->permanentFailure;
    }
}

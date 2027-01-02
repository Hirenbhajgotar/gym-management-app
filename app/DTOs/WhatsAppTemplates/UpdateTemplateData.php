<?php

declare(strict_types=1);

namespace App\DTOs\WhatsAppTemplates;

use App\Enums\WhatsAppTemplateHeaderTypeEnum;

readonly class UpdateTemplateData
{
    /**
     * @param  string|null  $language  Optional template language code. When null, excluded by toArray() so existing language remains unchanged.
     * @param  array<string, mixed>|null  $variable_placeholder
     * @param  array<int, array<string, mixed>>|null  $variables
     */
    public function __construct(
        public ?string $name = null,
        public ?string $display_name = null,
        public ?string $body = null,
        public ?string $category = null,
        public ?string $language = null,
        public ?array $variable_placeholder = null,
        public ?array $variables = null,
        public ?int $variable_count = null,
        public ?bool $is_default = null,
        public WhatsAppTemplateHeaderTypeEnum|string|null $header_type = null,
        public ?string $header_text = null,
        public ?string $footer = null,
        public ?string $media_path = null,
        public ?string $media_filename = null,
        public ?string $media_mime = null,
        public ?int $media_size = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'display_name' => $this->display_name,
            'body' => $this->body,
            'category' => $this->category,
            'language' => $this->language,
            'variable_placeholder' => $this->variable_placeholder,
            'variables' => $this->variables,
            'variable_count' => $this->variable_count,
            'is_default' => $this->is_default,
            'header_type' => $this->header_type instanceof WhatsAppTemplateHeaderTypeEnum
                ? $this->header_type->value
                : $this->header_type,
            'header_text' => $this->header_text,
            'footer' => $this->footer,
            'media_path' => $this->media_path,
            'media_filename' => $this->media_filename,
            'media_mime' => $this->media_mime,
            'media_size' => $this->media_size,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $headerType = $data['header_type'] ?? null;

        return new self(
            name: $data['name'] ?? null,
            display_name: $data['display_name'] ?? null,
            body: $data['body'] ?? null,
            category: $data['category'] ?? null,
            language: is_string($data['language'] ?? null) ? $data['language'] : null,
            variable_placeholder: $data['variable_placeholder'] ?? null,
            variables: $data['variables'] ?? null,
            variable_count: $data['variable_count'] ?? null,
            is_default: $data['is_default'] ?? null,
            header_type: $headerType instanceof WhatsAppTemplateHeaderTypeEnum || is_string($headerType) ? $headerType : null,
            header_text: is_string($data['header_text'] ?? null) ? $data['header_text'] : null,
            footer: is_string($data['footer'] ?? null) ? $data['footer'] : null,
            media_path: is_string($data['media_path'] ?? null) ? $data['media_path'] : null,
            media_filename: is_string($data['media_filename'] ?? null) ? $data['media_filename'] : null,
            media_mime: is_string($data['media_mime'] ?? null) ? $data['media_mime'] : null,
            media_size: isset($data['media_size']) && is_numeric($data['media_size']) ? (int) $data['media_size'] : null,
        );
    }
}

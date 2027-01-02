<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Services\WhatsApp\TemplateContentNormalizer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateContentNormalizerTest extends TestCase
{
    #[Test]
    public function it_defaults_missing_header_modality_to_none(): void
    {
        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hello {{1}}',
        ]);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::NONE->value, $normalized['header_type']);
        $this->assertNull($normalized['header_text']);
        $this->assertSame([], $normalized['variable_placeholder']['header']);
    }

    #[Test]
    public function it_clears_header_text_for_non_text_modalities(): void
    {
        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hello',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'header_text' => 'Stale header text',
        ]);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE->value, $normalized['header_type']);
        $this->assertNull($normalized['header_text']);
        $this->assertSame([], $normalized['variable_placeholder']['header']);
    }

    #[Test]
    public function it_builds_the_canonical_header_placeholder_map_for_a_text_header_variable(): void
    {
        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hi {{1}}',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Reminder for {{1}}',
        ]);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT->value, $normalized['header_type']);
        $this->assertSame('Reminder for {{1}}', $normalized['header_text']);
        $this->assertSame(['header', 'body'], array_keys($normalized['variable_placeholder']));

        $header = $normalized['variable_placeholder']['header'];
        $this->assertArrayHasKey(1, $header);
        $this->assertSame('{{1}}', $header[1]['variable']);
        $this->assertSame('member_name', $header[1]['name']);
        $this->assertSame('John Doe', $header[1]['example']);

        $body = $normalized['variable_placeholder']['body'];
        $this->assertArrayHasKey(1, $body);
        $this->assertSame('{{1}}', $body[1]['variable']);
    }

    #[Test]
    public function it_preserves_existing_header_placeholder_values(): void
    {
        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hello',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Hi {{1}}',
            'variable_placeholder' => [
                'header' => [
                    '1' => [
                        'source' => 'gym.name',
                        'placeholder' => 'Gym',
                        'example' => 'FitZone',
                        'type' => 'text',
                        'name' => 'gym_name',
                    ],
                ],
            ],
        ]);

        $header = $normalized['variable_placeholder']['header'];
        $this->assertSame('gym.name', $header[1]['source']);
        $this->assertSame('Gym', $header[1]['placeholder']);
        $this->assertSame('FitZone', $header[1]['example']);
        $this->assertSame('gym_name', $header[1]['name']);
    }

    #[Test]
    public function it_removes_the_header_placeholder_map_when_a_text_header_has_no_variable(): void
    {
        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hello',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Static header',
            'variable_placeholder' => [
                'header' => [
                    '1' => ['placeholder' => 'Stale'],
                ],
            ],
        ]);

        $this->assertSame([], $normalized['variable_placeholder']['header']);
    }

    #[Test]
    public function it_preserves_invalid_header_modalities_for_the_validator_to_reject(): void
    {
        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hello',
            'header_type' => 'video',
            'header_text' => 'Ignored',
        ]);

        $this->assertSame('video', $normalized['header_type']);
        $this->assertNull($normalized['header_text']);
    }

    #[Test]
    public function it_merges_submitted_variable_fields_over_unrendered_stored_map_keys(): void
    {
        $merged = TemplateContentNormalizer::mergeStoredVariableMap([
            'body' => 'Hi {{1}}, visit {{2}}.',
            'variable_placeholder' => [
                'body' => [
                    1 => ['placeholder' => 'Updated Name', 'example' => 'Jane'],
                    2 => ['placeholder' => 'Visit Day', 'example' => 'Friday'],
                ],
            ],
        ], [
            'header' => [
                1 => ['source' => 'member.name', 'placeholder' => 'Header Name', 'example' => 'John Doe'],
            ],
            'body' => [
                1 => ['source' => 'member.name', 'name' => 'member_name', 'placeholder' => 'Member Name', 'example' => 'John Doe', 'type' => 'text'],
                2 => ['source' => 'custom', 'name' => 'visit_day', 'placeholder' => 'Visit Day', 'example' => 'Friday', 'type' => 'text'],
            ],
        ]);

        $bodyMap = $merged['variable_placeholder']['body'];

        $this->assertSame('Updated Name', $bodyMap[1]['placeholder']);
        $this->assertSame('Jane', $bodyMap[1]['example']);
        $this->assertSame('member.name', $bodyMap[1]['source']);
        $this->assertSame('member_name', $bodyMap[1]['name']);
        $this->assertSame('custom', $bodyMap[2]['source']);
        $this->assertSame('visit_day', $bodyMap[2]['name']);
        $this->assertSame(
            'member.name',
            $merged['variable_placeholder']['header'][1]['source'],
        );
    }
}

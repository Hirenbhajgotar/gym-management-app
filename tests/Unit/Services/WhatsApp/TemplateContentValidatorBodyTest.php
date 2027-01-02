<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Services\WhatsApp\TemplateContentValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateContentValidatorBodyTest extends TestCase
{
    #[Test]
    public function it_accepts_a_body_at_the_1024_character_marker_limit(): void
    {
        $body = 'Hi *' . str_repeat('a', 1019) . '*';

        $this->assertSame(1024, mb_strlen($body, 'UTF-8'));
        $this->assertSame([], TemplateContentValidator::bodyErrors($body));
    }

    #[Test]
    public function it_counts_emoji_as_characters_in_the_marker_body(): void
    {
        $body = str_repeat('💪', 1024);

        $this->assertSame([], TemplateContentValidator::bodyErrors($body));
        $this->assertSame(
            [TemplateContentValidator::BODY_TOO_LONG_MESSAGE],
            TemplateContentValidator::bodyErrors($body . 'a')['body'] ?? [],
        );
    }

    /**
     * @return array<string, array{body: string, message: string}>
     */
    public static function invalidBodies(): array
    {
        return [
            'over 1024 characters' => [
                'body' => str_repeat('a', 1025),
                'message' => TemplateContentValidator::BODY_TOO_LONG_MESSAGE,
            ],
            'starts with variable' => [
                'body' => '{{1}} Hello there',
                'message' => TemplateContentValidator::BODY_STARTS_WITH_VARIABLE_MESSAGE,
            ],
            'ends with variable' => [
                'body' => 'Hello there {{2}}',
                'message' => TemplateContentValidator::BODY_ENDS_WITH_VARIABLE_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidBodies')]
    public function it_rejects_invalid_body_content(string $body, string $message): void
    {
        $this->assertSame(
            [$message],
            TemplateContentValidator::bodyErrors($body)['body'] ?? [],
        );
    }

    #[Test]
    public function it_ignores_empty_or_null_bodies_for_optional_validation(): void
    {
        $this->assertSame([], TemplateContentValidator::bodyErrors(null));
        $this->assertSame([], TemplateContentValidator::bodyErrors(''));
    }
}

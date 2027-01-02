<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentValidator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateContentValidatorTest extends TestCase
{
    #[Test]
    public function it_accepts_none_image_and_document_modalities_without_header_text(): void
    {
        foreach ([
            WhatsAppTemplateHeaderTypeEnum::NONE,
            WhatsAppTemplateHeaderTypeEnum::IMAGE,
            WhatsAppTemplateHeaderTypeEnum::DOCUMENT,
        ] as $modality) {
            $errors = TemplateContentValidator::headerErrors($modality->value, null, WhatsAppProviderTypeEnum::WABA->value);

            $this->assertSame([], $errors, "Modality {$modality->value} should be valid without header text.");
        }
    }

    #[Test]
    public function it_accepts_a_valid_meta_text_header_with_one_variable(): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'Payment reminder for {{1}}',
            WhatsAppProviderTypeEnum::WABA->value,
        );

        $this->assertSame([], $errors);
    }

    #[Test]
    public function it_accepts_a_60_character_header(): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            str_repeat('a', 60),
            WhatsAppProviderTypeEnum::WABA->value,
        );

        $this->assertSame([], $errors);
    }

    #[Test]
    public function it_rejects_an_invalid_header_modality(): void
    {
        $errors = TemplateContentValidator::headerErrors('video', null, WhatsAppProviderTypeEnum::WABA->value);

        $this->assertSame(
            [TemplateContentValidator::INVALID_HEADER_TYPE_MESSAGE],
            $errors['header_type'] ?? [],
        );
    }

    #[Test]
    public function it_rejects_text_headers_for_twilio_gyms_with_an_explanation(): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'Hello',
            WhatsAppProviderTypeEnum::TWILIO->value,
        );

        $this->assertSame(
            [TemplateContentValidator::TWILIO_TEXT_HEADER_MESSAGE],
            $errors['header_type'] ?? [],
        );
    }

    #[Test]
    public function it_rejects_header_text_longer_than_60_characters(): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            str_repeat('a', 61),
            WhatsAppProviderTypeEnum::WABA->value,
        );

        $this->assertSame(
            [TemplateContentValidator::HEADER_TEXT_TOO_LONG_MESSAGE],
            $errors['header_text'] ?? [],
        );
    }

    #[Test]
    public function it_requires_header_text_when_the_text_modality_is_selected(): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            '   ',
            WhatsAppProviderTypeEnum::WABA->value,
        );

        $this->assertSame(
            [TemplateContentValidator::HEADER_TEXT_REQUIRED_MESSAGE],
            $errors['header_text'] ?? [],
        );
    }

    /**
     * @return array<string, array{headerText: string, message: string}>
     */
    public static function invalidVariableHeaders(): array
    {
        return [
            'two identical variables' => [
                'headerText' => 'Hello {{1}} {{1}}',
                'message' => TemplateContentValidator::HEADER_TEXT_TOO_MANY_VARIABLES_MESSAGE,
            ],
            'two distinct variables' => [
                'headerText' => 'Hello {{1}} {{2}}',
                'message' => TemplateContentValidator::HEADER_TEXT_TOO_MANY_VARIABLES_MESSAGE,
            ],
            'wrong variable number' => [
                'headerText' => 'Hello {{2}}',
                'message' => TemplateContentValidator::HEADER_TEXT_INVALID_VARIABLE_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidVariableHeaders')]
    public function it_rejects_invalid_header_variables(string $headerText, string $message): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            $headerText,
            WhatsAppProviderTypeEnum::WABA->value,
        );

        $this->assertSame([$message], $errors['header_text'] ?? []);
    }

    /**
     * @return array<string, array{headerText: string}>
     */
    public static function markdownHeaders(): array
    {
        return [
            'bold' => ['headerText' => '*Bold* header'],
            'italic' => ['headerText' => '_Italic_ header'],
            'strikethrough' => ['headerText' => '~Strike~ header'],
            'code' => ['headerText' => '`Code` header'],
        ];
    }

    #[Test]
    #[DataProvider('markdownHeaders')]
    public function it_rejects_markdown_special_characters_on_meta(string $headerText): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            $headerText,
            WhatsAppProviderTypeEnum::WABA->value,
        );

        $this->assertSame(
            [TemplateContentValidator::HEADER_TEXT_MARKDOWN_MESSAGE],
            $errors['header_text'] ?? [],
        );
    }

    #[Test]
    public function it_rejects_header_text_when_the_modality_is_not_text(): void
    {
        $errors = TemplateContentValidator::headerErrors(
            WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'Unexpected text',
            WhatsAppProviderTypeEnum::WABA->value,
        );

        $this->assertSame(
            [TemplateContentValidator::HEADER_TEXT_NOT_ALLOWED_MESSAGE],
            $errors['header_text'] ?? [],
        );
    }

    #[Test]
    public function assert_header_data_throws_validation_exception_with_field_errors(): void
    {
        try {
            TemplateContentValidator::assertHeaderData([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => '*Invalid*',
            ], WhatsAppProviderTypeEnum::WABA->value);

            $this->fail('Invalid header data should throw a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateContentValidator::HEADER_TEXT_MARKDOWN_MESSAGE],
                $exception->errors()['header_text'] ?? [],
            );
        }
    }

    #[Test]
    public function assert_template_valid_rejects_a_tampered_stored_template(): void
    {
        $template = new WhatsAppTemplate([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => str_repeat('a', 61),
        ]);

        $this->expectException(ValidationException::class);

        TemplateContentValidator::assertTemplateValid($template, WhatsAppProviderTypeEnum::WABA->value);
    }

    #[Test]
    public function it_accepts_a_static_60_character_footer_without_variables(): void
    {
        foreach ([WhatsAppProviderTypeEnum::WABA->value, WhatsAppProviderTypeEnum::TWILIO->value, null] as $providerType) {
            $errors = TemplateContentValidator::footerErrors('Reply STOP to opt out. ' . str_repeat('a', 37), $providerType);

            $this->assertSame([], $errors, 'A 60-character static footer should be valid.');
        }
    }

    #[Test]
    public function it_rejects_a_footer_longer_than_60_characters(): void
    {
        $errors = TemplateContentValidator::footerErrors(str_repeat('a', 61), WhatsAppProviderTypeEnum::WABA->value);

        $this->assertSame(
            [TemplateContentValidator::FOOTER_TOO_LONG_MESSAGE],
            $errors['footer'] ?? [],
        );
    }

    /**
     * @return array<string, array{footer: string}>
     */
    public static function footerVariables(): array
    {
        return [
            'positional token' => ['footer' => 'Replies stop for {{1}}'],
            'repeated token' => ['footer' => 'Hi {{1}} / {{1}}'],
            'named token' => ['footer' => 'Hi {{member_name}}'],
        ];
    }

    #[Test]
    #[DataProvider('footerVariables')]
    public function it_rejects_variables_in_a_footer(string $footer): void
    {
        foreach ([WhatsAppProviderTypeEnum::WABA->value, WhatsAppProviderTypeEnum::TWILIO->value, null] as $providerType) {
            $errors = TemplateContentValidator::footerErrors($footer, $providerType);

            $this->assertSame(
                [TemplateContentValidator::FOOTER_VARIABLES_MESSAGE],
                $errors['footer'] ?? [],
            );
        }
    }

    #[Test]
    public function it_rejects_newlines_in_a_footer_on_twilio_only(): void
    {
        $footer = "Reply STOP\nto opt out";

        $this->assertSame(
            [TemplateContentValidator::FOOTER_TWILIO_NEWLINES_MESSAGE],
            TemplateContentValidator::footerErrors($footer, WhatsAppProviderTypeEnum::TWILIO->value)['footer'] ?? [],
        );
        $this->assertSame(
            [],
            TemplateContentValidator::footerErrors($footer, WhatsAppProviderTypeEnum::WABA->value),
        );
    }

    /**
     * @return array<string, array{footer: string}>
     */
    public static function footerEmojis(): array
    {
        return [
            'smiley' => ['footer' => 'Thanks 😊'],
            'flag' => ['footer' => 'India 🇮🇳'],
            'keycap' => ['footer' => 'Press 1️⃣'],
        ];
    }

    #[Test]
    #[DataProvider('footerEmojis')]
    public function it_rejects_emojis_in_a_footer_on_twilio_only(string $footer): void
    {
        $this->assertSame(
            [TemplateContentValidator::FOOTER_TWILIO_EMOJI_MESSAGE],
            TemplateContentValidator::footerErrors($footer, WhatsAppProviderTypeEnum::TWILIO->value)['footer'] ?? [],
        );
        $this->assertSame(
            [],
            TemplateContentValidator::footerErrors($footer, WhatsAppProviderTypeEnum::WABA->value),
        );
    }

    #[Test]
    public function it_accepts_copyright_and_decorative_symbols_in_a_twilio_footer(): void
    {
        $errors = TemplateContentValidator::footerErrors(
            '© 2027 FitZone • Reply STOP to opt out',
            WhatsAppProviderTypeEnum::TWILIO->value,
        );

        $this->assertSame([], $errors);
    }

    #[Test]
    public function assert_content_data_throws_validation_exception_with_footer_errors(): void
    {
        try {
            TemplateContentValidator::assertContentData([
                'footer' => 'Thanks 😊',
            ], WhatsAppProviderTypeEnum::TWILIO->value);

            $this->fail('Invalid footer data should throw a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateContentValidator::FOOTER_TWILIO_EMOJI_MESSAGE],
                $exception->errors()['footer'] ?? [],
            );
        }
    }

    #[Test]
    public function assert_template_valid_rejects_a_tampered_stored_footer(): void
    {
        $template = new WhatsAppTemplate([
            'footer' => "Reply STOP\nto opt out",
        ]);

        $this->expectException(ValidationException::class);

        TemplateContentValidator::assertTemplateValid($template, WhatsAppProviderTypeEnum::TWILIO->value);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\DTOs\WhatsAppTemplates\CreateTemplateData;
use App\DTOs\WhatsAppTemplates\UpdateTemplateData;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsAppTemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateHeaderPersistenceTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplateService $templateService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $this->templateService = resolve(WhatsAppTemplateService::class);
    }

    #[Test]
    public function schema_uses_plain_nullable_header_columns_with_an_enum_cast(): void
    {
        foreach (['header_type', 'header_text'] as $column) {
            /** @var object{data_type: string, column_type: string, is_nullable: string}|null $info */
            $info = DB::selectOne(
                'SELECT data_type AS data_type, column_type AS column_type, is_nullable AS is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                ['whatsapp_templates', $column],
            );

            $this->assertNotNull($info, "Column {$column} should exist.");
            $this->assertStringNotContainsString('enum', strtolower($info->column_type));
            $this->assertSame('YES', $info->is_nullable);
        }

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Stored header',
        ]);

        $reloaded = WhatsAppTemplate::query()->findOrFail($template->id);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $reloaded->header_type);
        $this->assertSame('Stored header', $reloaded->header_text);

        /** @var WhatsAppTemplate $legacy */
        $legacy = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
        ]);

        DB::table('whatsapp_templates')
            ->where('id', $legacy->id)
            ->update(['header_type' => null, 'header_text' => null]);

        $legacy->refresh();
        $this->assertNull($legacy->header_type);
        $this->assertNull($legacy->header_text);
    }

    #[Test]
    public function create_template_dto_persists_text_header_and_header_variable_map(): void
    {
        $dto = CreateTemplateData::fromArray([
            'name' => 'header_reminder',
            'display_name' => 'Header Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'language' => 'en_US',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Reminder for {{1}}',
        ]);

        $this->assertSame([
            'name' => 'header_reminder',
            'display_name' => 'Header Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'language' => 'en_US',
            'header_type' => 'text',
            'header_text' => 'Reminder for {{1}}',
        ], $dto->toArray());

        $template = $this->templateService->createTemplate($this->gym->id, $dto);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->header_type);
        $this->assertSame('Reminder for {{1}}', $template->header_text);
        $this->assertSame(1, $template->variable_count);
        $this->assertArrayHasKey(1, $template->getHeaderPlaceholders());
        $this->assertSame('{{1}}', $template->getHeaderPlaceholders()[1]['variable']);
        $this->assertArrayHasKey(1, $template->getVariablePlaceholders());
    }

    #[Test]
    public function update_template_dto_persists_header_and_clears_text_for_non_text_modalities(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'header_update',
            'display_name' => 'Header Update',
            'body' => 'Body text',
            'category' => 'utility',
            'header_type' => 'text',
            'header_text' => 'Initial header {{1}}',
        ]));

        $updated = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => 'document',
        ]));

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::DOCUMENT, $updated?->header_type);
        $this->assertNull($updated?->header_text);
        $this->assertSame([], $updated?->getHeaderPlaceholders());

        $updatedAgain = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => 'text',
            'header_text' => 'Updated header',
        ]));

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $updatedAgain?->header_type);
        $this->assertSame('Updated header', $updatedAgain?->header_text);
    }

    /**
     * @return array<string, array{headerText: string, message: string}>
     */
    public static function invalidHeaderTexts(): array
    {
        return [
            'over 60 chars' => [
                'headerText' => str_repeat('a', 61),
                'message' => TemplateContentValidator::HEADER_TEXT_TOO_LONG_MESSAGE,
            ],
            'two variables' => [
                'headerText' => 'Hi {{1}} {{2}}',
                'message' => TemplateContentValidator::HEADER_TEXT_TOO_MANY_VARIABLES_MESSAGE,
            ],
            'wrong variable number' => [
                'headerText' => 'Hi {{2}}',
                'message' => TemplateContentValidator::HEADER_TEXT_INVALID_VARIABLE_MESSAGE,
            ],
            'markdown on Meta' => [
                'headerText' => '*Bold* header',
                'message' => TemplateContentValidator::HEADER_TEXT_MARKDOWN_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidHeaderTexts')]
    public function service_rejects_invalid_header_text(string $headerText, string $message): void
    {
        try {
            $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
                'name' => 'invalid_header',
                'display_name' => 'Invalid Header',
                'body' => 'Body text',
                'category' => 'utility',
                'header_type' => 'text',
                'header_text' => $headerText,
            ]));

            $this->fail('Invalid header text should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame([$message], $exception->errors()['header_text'] ?? []);
        }

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'invalid_header',
        ]);
    }

    #[Test]
    public function service_rejects_an_invalid_header_modality(): void
    {
        try {
            $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
                'name' => 'invalid_modality',
                'display_name' => 'Invalid Modality',
                'body' => 'Body text',
                'category' => 'utility',
                'header_type' => 'video',
            ]));

            $this->fail('Invalid header modality should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateContentValidator::INVALID_HEADER_TYPE_MESSAGE],
                $exception->errors()['header_type'] ?? [],
            );
        }

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'invalid_modality',
        ]);
    }

    #[Test]
    public function service_rejects_text_headers_for_twilio_provisioned_gyms(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);
        WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);

        try {
            $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
                'name' => 'twilio_text_header',
                'display_name' => 'Twilio Text Header',
                'body' => 'Body text',
                'category' => 'utility',
                'header_type' => 'text',
                'header_text' => 'Hello',
            ]));

            $this->fail('Twilio text headers should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateContentValidator::TWILIO_TEXT_HEADER_MESSAGE],
                $exception->errors()['header_type'] ?? [],
            );
        }

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'twilio_text_header',
        ]);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Tampered Twilio header',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);

        try {
            $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
                'body' => 'Updated body',
            ]));

            // Updating unrelated content on an existing tampered row is rejected when the row is validated.
            $this->fail('Tampered Twilio text header should be rejected on update.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateContentValidator::TWILIO_TEXT_HEADER_MESSAGE],
                $exception->errors()['header_type'] ?? [],
            );
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\DTOs\WhatsAppTemplates\CreateTemplateData;
use App\DTOs\WhatsAppTemplates\UpdateTemplateData;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use App\Services\WhatsApp\TemplateContentNormalizer;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsAppTemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateFooterPersistenceTest extends TestCase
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
    public function footer_column_is_plain_nullable_varchar_and_persists_through_the_model(): void
    {
        /** @var object{data_type: string, column_type: string, is_nullable: string}|null $info */
        $info = DB::selectOne(
            'SELECT data_type AS data_type, column_type AS column_type, is_nullable AS is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
            ['whatsapp_templates', 'footer'],
        );

        $this->assertNotNull($info, 'The footer column should exist.');
        $this->assertSame('varchar', $info->data_type);
        $this->assertStringNotContainsString('enum', strtolower($info->column_type));
        $this->assertSame('YES', $info->is_nullable);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'footer' => 'Reply STOP to opt out',
        ]);

        $this->assertSame('Reply STOP to opt out', $template->fresh()?->footer);

        $template->update(['footer' => null]);
        $this->assertNull($template->fresh()?->footer);
    }

    #[Test]
    public function normalizer_normalizes_blank_footers_to_null_and_keeps_static_text(): void
    {
        $this->assertNull(TemplateContentNormalizer::normalizeFooter(null));
        $this->assertNull(TemplateContentNormalizer::normalizeFooter('   '));

        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hi {{1}}',
            'footer' => "Reply STOP\nto opt out",
        ]);

        $this->assertSame("Reply STOP\nto opt out", $normalized['footer']);

        $cleared = TemplateContentNormalizer::normalize([
            'body' => 'Hi {{1}}',
            'footer' => '',
        ]);

        $this->assertNull($cleared['footer']);
    }

    #[Test]
    public function create_template_dto_and_service_persist_a_static_footer(): void
    {
        $dto = CreateTemplateData::fromArray([
            'name' => 'footer_reminder',
            'display_name' => 'Footer Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'language' => 'en_US',
            'footer' => 'Reply STOP to opt out',
        ]);

        $this->assertSame('Reply STOP to opt out', $dto->toArray()['footer']);

        $template = $this->templateService->createTemplate($this->gym->id, $dto);

        $this->assertSame('Reply STOP to opt out', $template->footer);
        $this->assertSame('Reply STOP to opt out', $template->fresh()?->footer);
    }

    #[Test]
    public function update_template_dto_and_service_update_and_clear_the_footer(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'footer_update',
            'display_name' => 'Footer Update',
            'body' => 'Body text',
            'category' => 'utility',
            'footer' => 'Initial footer',
        ]));

        $updateDto = UpdateTemplateData::fromArray([
            'footer' => 'Updated footer',
        ]);

        $this->assertSame('Updated footer', $updateDto->toArray()['footer']);

        $updated = $this->templateService->updateTemplate($template, $updateDto);
        $this->assertSame('Updated footer', $updated?->footer);

        $cleared = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'footer' => '',
        ]));
        $this->assertNull($cleared?->footer);
    }

    /**
     * @return array<string, array{footer: string, provider: ?string, message: string}>
     */
    public static function invalidFooterInputs(): array
    {
        return [
            'over 60 characters' => [
                'footer' => str_repeat('a', 61),
                'provider' => null,
                'message' => TemplateContentValidator::FOOTER_TOO_LONG_MESSAGE,
            ],
            'variables' => [
                'footer' => 'Reply to {{1}}',
                'provider' => null,
                'message' => TemplateContentValidator::FOOTER_VARIABLES_MESSAGE,
            ],
            'twilio newlines' => [
                'footer' => "Reply STOP\nto opt out",
                'provider' => WhatsAppProviderTypeEnum::TWILIO->value,
                'message' => TemplateContentValidator::FOOTER_TWILIO_NEWLINES_MESSAGE,
            ],
            'twilio emojis' => [
                'footer' => 'Thanks 😊',
                'provider' => WhatsAppProviderTypeEnum::TWILIO->value,
                'message' => TemplateContentValidator::FOOTER_TWILIO_EMOJI_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidFooterInputs')]
    public function service_rejects_invalid_footer_input(string $footer, ?string $provider, string $message): void
    {
        if ($provider === WhatsAppProviderTypeEnum::TWILIO->value) {
            WhatsAppAccount::query()->create([
                'gym_id' => $this->gym->id,
                'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
                'status' => WhatsAppAccountStatusEnum::ACTIVE,
                'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            ]);
            WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);
        }

        try {
            $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
                'name' => 'invalid_footer',
                'display_name' => 'Invalid Footer',
                'body' => 'Body text',
                'category' => 'utility',
                'footer' => $footer,
            ]));

            $this->fail('Invalid footer input should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame([$message], $exception->errors()['footer'] ?? []);
        }

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'invalid_footer',
        ]);
    }

    #[Test]
    public function service_rejects_an_invalid_stored_footer_on_update(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'tampered_footer',
            'display_name' => 'Tampered Footer',
            'body' => 'Body text',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'footer' => 'Thanks 😊',
        ]);

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);
        WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);

        try {
            $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
                'body' => 'Updated body',
            ]));

            $this->fail('A tampered stored footer should be rejected on update.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateContentValidator::FOOTER_TWILIO_EMOJI_MESSAGE],
                $exception->errors()['footer'] ?? [],
            );
        }
    }

    #[Test]
    public function locked_statuses_keep_the_footer_read_only_on_server_side_updates(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'locked_footer',
            'display_name' => 'Locked Footer',
            'body' => 'Body text',
            'category' => 'utility',
            'footer' => 'Original footer',
        ]));

        $template->update(['status' => WhatsAppTemplateStatusEnum::PENDING]);

        $updated = $this->templateService->updateTemplate($template->fresh(), UpdateTemplateData::fromArray([
            'footer' => 'Tampered footer',
        ]));

        $this->assertSame('Original footer', $updated?->footer);
    }
}

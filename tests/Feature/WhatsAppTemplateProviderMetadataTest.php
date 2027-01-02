<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\DTOs\WhatsAppTemplates\CreateTemplateData;
use App\DTOs\WhatsAppTemplates\UpdateTemplateData;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsAppTemplateService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateProviderMetadataTest extends TestCase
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
    public function provider_metadata_is_a_nullable_json_column_cast_to_an_array(): void
    {
        /** @var object{data_type: string, column_type: string, is_nullable: string}|null $info */
        $info = DB::selectOne(
            'SELECT data_type AS data_type, column_type AS column_type, is_nullable AS is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
            ['whatsapp_templates', 'provider_metadata'],
        );

        $this->assertNotNull($info, 'The provider_metadata column should exist.');
        $this->assertSame('json', $info->data_type);
        $this->assertSame('YES', $info->is_nullable);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
        ]);

        $this->assertNull($template->fresh()?->provider_metadata);

        $metadata = [
            'meta' => [
                'header_handle' => '4::aW1hZ2UvcG5n:handle',
                'send_media_id' => 'media_123',
                'link' => 'https://cdn.example.com/templates/header.png',
            ],
            'twilio' => [
                'media_url' => 'https://cdn.example.com/templates/header.png',
            ],
        ];

        $template->provider_metadata = $metadata;
        $template->save();

        $reloaded = WhatsAppTemplate::query()->findOrFail($template->id);

        $this->assertEquals($metadata, $reloaded->provider_metadata);

        $raw = DB::table('whatsapp_templates')->where('id', $template->id)->value('provider_metadata');
        $this->assertIsString($raw);
        $this->assertEquals($metadata, json_decode($raw, true, 512, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function provider_metadata_is_never_mass_assignable_or_user_editable(): void
    {
        $template = new WhatsAppTemplate([
            'gym_id' => $this->gym->id,
            'name' => 'metadata_guard',
            'display_name' => 'Metadata Guard',
            'body' => 'Hello {{1}}',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_active' => true,
            'provider_metadata' => [
                'meta' => ['header_handle' => 'forged_handle'],
            ],
        ]);
        $template->save();

        $this->assertNull($template->fresh()?->provider_metadata);

        $template->provider_metadata = ['meta' => ['header_handle' => 'system_handle']];
        $template->save();

        $template->update([
            'provider_metadata' => ['meta' => ['header_handle' => 'edited_handle']],
        ]);

        $this->assertEquals(
            ['meta' => ['header_handle' => 'system_handle']],
            $template->fresh()?->provider_metadata,
        );

        $createDto = CreateTemplateData::fromArray([
            'name' => 'metadata_dto',
            'display_name' => 'Metadata DTO',
            'body' => 'Body text',
            'provider_metadata' => ['twilio' => ['media_url' => 'forged']],
        ]);
        $updateDto = UpdateTemplateData::fromArray([
            'body' => 'Updated body',
            'provider_metadata' => ['twilio' => ['media_url' => 'forged']],
        ]);

        $this->assertArrayNotHasKey('provider_metadata', $createDto->toArray());
        $this->assertArrayNotHasKey('provider_metadata', $updateDto->toArray());

        $created = $this->templateService->createTemplate($this->gym->id, $createDto);
        $updated = $this->templateService->updateTemplate($created, $updateDto);

        $this->assertNull($created->fresh()?->provider_metadata);
        $this->assertNull($updated?->fresh()?->provider_metadata);
    }

    #[Test]
    public function content_edits_leave_system_managed_provider_metadata_untouched(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'metadata_preserved',
            'body' => 'Hello {{1}}',
        ]);
        $template->status = WhatsAppTemplateStatusEnum::DRAFT;
        $template->provider_metadata = [
            'meta' => ['header_handle' => 'system_handle'],
        ];
        $template->save();

        $updated = $this->templateService->updateTemplate(
            $template,
            UpdateTemplateData::fromArray([
                'body' => 'Updated body {{1}}',
                'header_type' => 'text',
                'header_text' => 'Header {{1}}',
                'footer' => 'Static footer',
            ]),
        );

        $this->assertEquals(
            ['meta' => ['header_handle' => 'system_handle']],
            $updated?->fresh()?->provider_metadata,
        );
    }
}

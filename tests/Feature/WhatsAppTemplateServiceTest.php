<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\DTOs\WhatsAppTemplates\CreateTemplateData;
use App\DTOs\WhatsAppTemplates\UpdateTemplateData;
use App\Enums\NotificationType;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use App\Services\Meta\MetaTemplateService;
use App\Services\WhatsApp\TemplateEditContract;
use App\Services\WhatsAppTemplateService;
use Database\Seeders\WhatsAppDefaultTemplatesSeeder;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppTemplateServiceTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected WhatsAppTemplateService $templateService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(WhatsAppDefaultTemplatesSeeder::class);
        $this->gym = Gym::factory()->create();
        $this->templateService = resolve(WhatsAppTemplateService::class);
    }

    // ========== DEFAULT TEMPLATES ==========

    #[Test]
    public function it_creates_default_templates_for_gym(): void
    {
        $this->templateService->createDefaultTemplates($this->gym->id);

        $templates = WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->get();

        $this->assertCount(10, $templates);

        $templates->each(function ($template) {
            $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $template->status);
            $this->assertSame($this->gym->id, $template->gym_id);
            $this->assertFalse($template->is_default);
            $this->assertTrue($template->is_active);
        });
    }

    #[Test]
    public function default_copy_service_skips_existing_and_soft_deleted_gym_template_names(): void
    {
        $existing = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => NotificationType::WELCOME->value,
            'display_name' => 'Custom Welcome',
            'body' => 'Custom body',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);

        $deleted = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => NotificationType::BIRTHDAY->value,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
        ]);
        $deleted->delete();

        $this->templateService->createDefaultTemplates($this->gym->id);

        $existing->refresh();
        $this->assertSame('Custom Welcome', $existing->display_name);
        $this->assertSame('Custom body', $existing->body);
        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $existing->status);

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->count());
        $this->assertSame(10, WhatsAppTemplate::withTrashed()->where('gym_id', $this->gym->id)->count());
        $this->assertTrue(WhatsAppTemplate::withTrashed()->whereKey($deleted->id)->exists());
        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => NotificationType::BIRTHDAY->value,
            'deleted_at' => null,
        ]);
    }

    #[Test]
    public function default_copy_service_copies_only_active_default_templates(): void
    {
        WhatsAppTemplate::query()
            ->withoutGlobalScopes()
            ->whereNull('gym_id')
            ->where('name', NotificationType::WELCOME->value)
            ->update(['is_active' => false]);

        $this->templateService->createDefaultTemplates($this->gym->id);

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->count());
        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => NotificationType::WELCOME->value,
        ]);
    }

    #[Test]
    public function default_templates_are_idempotent(): void
    {
        $this->templateService->createDefaultTemplates($this->gym->id);
        $firstCount = WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->count();

        // Calling again should not duplicate templates
        $this->templateService->createDefaultTemplates($this->gym->id);
        $secondCount = WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->count();

        $this->assertEquals(10, $firstCount);
        $this->assertEquals($firstCount, $secondCount);
    }

    #[Test]
    public function it_creates_templates_with_correct_names(): void
    {
        $this->templateService->createDefaultTemplates($this->gym->id);

        $expectedNames = [
            NotificationType::WELCOME->value,
            NotificationType::MEMBERSHIP_EXPIRY->value,
            NotificationType::PAYMENT_REMINDER->value,
            NotificationType::CLASS_REMINDER->value,
            NotificationType::BIRTHDAY->value,
        ];

        $templates = WhatsAppTemplate::query()->where('gym_id', $this->gym->id)
            ->pluck('name')
            ->toArray();

        foreach ($expectedNames as $name) {
            $this->assertContains($name, $templates, "Template '{$name}' was not created");
        }
    }

    #[Test]
    public function it_creates_templates_with_valid_categories(): void
    {
        $this->templateService->createDefaultTemplates($this->gym->id);

        $templates = WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->get();

        $templates->each(function ($template) {
            $category = $template->category->value ?? $template->category;
            $this->assertContains($category, ['utility', 'marketing', 'authentication']);
        });
    }

    #[Test]
    public function it_creates_templates_with_variables(): void
    {
        $this->templateService->createDefaultTemplates($this->gym->id);

        $templates = WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->get();

        $templates->each(function ($template) {
            $this->assertNotNull($template->body);
            $this->assertGreaterThanOrEqual(0, $template->variable_count);
        });
    }

    #[Test]
    public function shared_default_query_excludes_soft_deleted_blueprints(): void
    {
        $live = $this->createBlueprint('live_blueprint');
        $deleted = $this->createBlueprint('deleted_blueprint');
        $deleted->delete();

        $defaults = WhatsAppTemplate::getDefaults();

        $this->assertTrue($defaults->contains('id', $live->id));
        $this->assertFalse($defaults->contains('id', $deleted->id));
        $this->assertTrue(WhatsAppTemplate::withTrashed()->whereKey($deleted->id)->exists());
    }

    #[Test]
    public function default_copy_service_skips_soft_deleted_blueprints(): void
    {
        $deleted = $this->createBlueprint('deleted_blueprint');
        $deleted->delete();

        $this->templateService->createDefaultTemplates($this->gym->id);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'deleted_blueprint',
        ]);
        $this->assertSame(10, WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->count());
    }

    // ========== TEMPLATE RETRIEVAL ==========

    #[Test]
    public function it_retrieves_approved_templates_for_gym(): void
    {
        WhatsAppTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'name' => 'test_template',
            'display_name' => 'Test Template',
            'body' => 'Hello {{1}}, welcome to {{2}}!',
            'category' => 'utility',
            'variables' => [['name' => 'member_name'], ['name' => 'gym_name']],
            'variable_count' => 2,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);

        WhatsAppTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'name' => 'pending_template',
            'display_name' => 'Pending Template',
            'body' => 'Hello {{1}}!',
            'category' => 'utility',
            'variables' => [['name' => 'member_name']],
            'variable_count' => 1,
            'status' => WhatsAppTemplateStatusEnum::PENDING,
            'is_default' => false,
            'is_active' => true,
        ]);

        $approved = $this->templateService->getApprovedTemplates($this->gym->id);

        $this->assertCount(1, $approved);
        $this->assertEquals('test_template', $approved->first()?->name);
    }

    // ========== TEMPLATE CREATION ==========

    #[Test]
    public function it_creates_custom_template(): void
    {
        $templateData = [
            'name' => 'custom_notification',
            'display_name' => 'Custom Notification',
            'body' => 'Hey {{1}}, your session at {{2}} is at {{3}}.',
            'category' => 'utility',
            'variables' => [
                ['name' => 'member_name', 'example' => 'John'],
                ['name' => 'gym_name', 'example' => 'FitZone'],
                ['name' => 'time', 'example' => '5:00 PM'],
            ],
        ];

        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray($templateData));

        $this->assertInstanceOf(WhatsAppTemplate::class, $template);
        $this->assertEquals('custom_notification', $template->name);
        $this->assertEquals($this->gym->id, $template->gym_id);
        $this->assertEquals(3, $template->variable_count);
        $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $template->status);
    }

    #[Test]
    public function create_template_rejects_a_name_deleted_within_the_last_30_days_with_the_available_after_date(): void
    {
        $this->travelTo(now()->startOfSecond());
        $deletedAt = now()->subDays(5);
        $deleted = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'recently_deleted_name',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $deleted->delete();
        WhatsAppTemplate::withTrashed()->whereKey($deleted->id)->update(['deleted_at' => $deletedAt]);

        $availableAfter = $deletedAt->copy()->addDays(30)->toDateString();

        try {
            $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
                'name' => 'recently_deleted_name',
                'display_name' => 'Reused Name',
                'body' => 'Hello',
                'category' => 'utility',
            ]));
            $this->fail('A name deleted within the last 30 days must not be reusable yet.');
        } catch (ValidationException $exception) {
            $message = implode(' ', $exception->errors()['name'] ?? []);
            $this->assertStringContainsString($availableAfter, $message);
        }

        $this->assertSame(0, WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'recently_deleted_name')
            ->count());
    }

    #[Test]
    public function create_template_reuses_a_name_deleted_more_than_30_days_ago_even_before_cleanup_runs(): void
    {
        $this->travelTo(now()->startOfSecond());
        $deletedAt = now()->subDays(31);
        $deleted = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'expired_cooldown_name',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $deleted->delete();
        WhatsAppTemplate::withTrashed()->whereKey($deleted->id)->update(['deleted_at' => $deletedAt]);

        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'expired_cooldown_name',
            'display_name' => 'Reused Name',
            'body' => 'Hello',
            'category' => 'utility',
        ]));

        $this->assertSame('expired_cooldown_name', $template->name);
        $this->assertFalse($template->trashed());
        $this->assertTrue(WhatsAppTemplate::withTrashed()->whereKey($deleted->id)->exists());
        $this->assertSame(2, WhatsAppTemplate::withTrashed()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'expired_cooldown_name')
            ->count());
    }

    #[Test]
    public function default_copy_service_still_skips_names_deleted_more_than_30_days_ago(): void
    {
        $deleted = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => NotificationType::WELCOME->value,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
        ]);
        $deleted->delete();
        WhatsAppTemplate::withTrashed()->whereKey($deleted->id)->update(['deleted_at' => now()->subDays(45)]);

        $this->templateService->createDefaultTemplates($this->gym->id);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => NotificationType::WELCOME->value,
            'deleted_at' => null,
        ]);
        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $this->gym->id)->count());
    }

    // ========== TEMPLATE DELETION ==========

    #[Test]
    public function it_creates_template_with_default_and_explicit_language(): void
    {
        $defaultTemplate = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'default_lang',
            'display_name' => 'Default Lang',
            'body' => 'Hello',
            'category' => 'utility',
        ]));

        $this->assertEquals(MetaTemplateService::defaultTemplateLanguage(), $defaultTemplate->language);

        $customTemplate = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'custom_lang',
            'display_name' => 'Custom Lang',
            'body' => 'Hola',
            'category' => 'utility',
            'language' => 'es_ES',
        ]));

        $this->assertEquals('es_ES', $customTemplate->language);
    }

    #[Test]
    public function it_updates_template_while_preserving_or_updating_language(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'test_lang',
            'display_name' => 'Test Lang',
            'body' => 'Original body',
            'category' => 'utility',
            'language' => 'en_US',
        ]));

        // Update without language preserves existing language
        $updated = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'display_name' => 'Updated Name',
        ]));

        $this->assertEquals('en_US', $updated?->language);
        $this->assertEquals('Updated Name', $updated?->display_name);

        // Update with explicit language changes language
        $updatedWithLang = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'language' => 'es_ES',
        ]));

        $this->assertEquals('es_ES', $updatedWithLang?->language);
    }

    #[Test]
    public function update_template_rejects_renaming_a_gym_owned_template(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'immutable_name_template',
            'display_name' => 'Immutable Name',
            'body' => 'Hello',
            'category' => 'utility',
        ]));

        try {
            $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
                'name' => 'renamed_template',
                'display_name' => 'Changed Display Name',
            ]));
            $this->fail('Renaming a Gym template through updateTemplate must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateEditContract::IMMUTABLE_NAME_MESSAGE],
                $exception->errors()['name'] ?? []
            );
        }

        $template->refresh();
        $this->assertSame('immutable_name_template', $template->name);
        $this->assertSame('Immutable Name', $template->display_name);
    }

    #[Test]
    public function update_template_discards_content_changes_for_locked_statuses(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'locked_content_template',
            'display_name' => 'Original Display Name',
            'body' => 'Original body',
            'category' => 'utility',
        ]));
        $template->status = WhatsAppTemplateStatusEnum::APPROVED;
        $template->save();

        $updated = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'display_name' => 'Tampered Display Name',
            'body' => 'Tampered body',
            'category' => 'marketing',
        ]));

        $this->assertSame('Original Display Name', $updated?->display_name);
        $this->assertSame('Original body', $updated?->body);
        $this->assertSame('utility', $updated?->category?->value);
        $this->assertSame('locked_content_template', $updated?->name);
    }

    #[Test]
    public function it_deletes_a_template(): void
    {
        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'name' => 'to_delete',
            'display_name' => 'To Delete',
            'body' => 'Test',
            'category' => 'utility',
            'variable_count' => 0,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->templateService->softDeleteTemplate($template);

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
    }

    private function createBlueprint(string $name): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => $name,
            'display_name' => ucwords(str_replace('_', ' ', $name)),
            'body' => 'Body for ' . $name,
            'category' => 'utility',
            'language' => 'en_US',
            'variables' => [],
            'variable_count' => 0,
            'variable_placeholder' => [],
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
            'is_active' => true,
        ]);

        $template->is_default = true;
        $template->save();

        return $template;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\WhatsAppTemplate\DeleteTemplateAction;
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
use App\Services\Twilio\TwilioContext;
use App\Services\Twilio\TwilioTemplateService;
use App\Services\WhatsAppTemplateService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateMediaCleanupTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplateService $templateService;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public', [
            'url' => 'https://cdn.example.test/storage',
            'visibility' => 'public',
        ]);
        config([
            'filesystems.disks.public.visibility' => 'public',
        ]);

        $this->gym = Gym::factory()->create();
        $this->templateService = resolve(WhatsAppTemplateService::class);
    }

    #[Test]
    public function replacing_media_deletes_the_old_unreferenced_file(): void
    {
        $this->storeImage('whatsapp-templates/old.jpg');
        $this->storeImage('whatsapp-templates/new.jpg');

        $template = $this->createImageTemplate('whatsapp-templates/old.jpg', 'old.jpg');

        $updated = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'media_path' => 'whatsapp-templates/new.jpg',
            'media_filename' => 'new.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 1024,
        ]));

        $this->assertSame('whatsapp-templates/new.jpg', $updated?->media_path);
        Storage::disk('public')->assertMissing('whatsapp-templates/old.jpg');
        Storage::disk('public')->assertExists('whatsapp-templates/new.jpg');
    }

    #[Test]
    public function clearing_media_deletes_the_old_unreferenced_file(): void
    {
        $this->storeImage('whatsapp-templates/old.jpg');

        $template = $this->createImageTemplate('whatsapp-templates/old.jpg', 'old.jpg');

        $updated = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Text header now',
        ]));

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $updated?->header_type);
        $this->assertNull($updated?->media_path);
        Storage::disk('public')->assertMissing('whatsapp-templates/old.jpg');
    }

    #[Test]
    public function replacing_media_keeps_a_file_that_another_template_or_blueprint_references(): void
    {
        $this->storeImage('whatsapp-templates/shared.jpg');
        $this->storeImage('whatsapp-templates/new.jpg');

        $this->createImageBlueprint('whatsapp-templates/shared.jpg', 'shared.jpg');
        $template = $this->createImageTemplate('whatsapp-templates/shared.jpg', 'shared.jpg');

        $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'media_path' => 'whatsapp-templates/new.jpg',
            'media_filename' => 'new.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 1024,
        ]));

        Storage::disk('public')->assertExists('whatsapp-templates/shared.jpg');
        Storage::disk('public')->assertExists('whatsapp-templates/new.jpg');
    }

    #[Test]
    public function clearing_media_keeps_a_file_that_a_blueprint_still_references(): void
    {
        $this->storeImage('whatsapp-templates/shared.jpg');

        $blueprint = $this->createImageBlueprint('whatsapp-templates/shared.jpg', 'shared.jpg');
        $template = $this->createImageTemplate('whatsapp-templates/shared.jpg', 'shared.jpg');

        $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE->value,
        ]));

        Storage::disk('public')->assertExists('whatsapp-templates/shared.jpg');

        $this->templateService->updateTemplate($blueprint, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Blueprint text header',
        ]));

        Storage::disk('public')->assertMissing('whatsapp-templates/shared.jpg');
    }

    #[Test]
    public function deleting_a_template_keeps_shared_media_until_the_last_reference_is_removed(): void
    {
        $this->storeImage('whatsapp-templates/shared.jpg');

        $blueprint = $this->createImageBlueprint('whatsapp-templates/shared.jpg', 'shared.jpg');
        $template = $this->createImageTemplate('whatsapp-templates/shared.jpg', 'shared.jpg');

        resolve(DeleteTemplateAction::class)($template);

        Storage::disk('public')->assertExists('whatsapp-templates/shared.jpg');

        resolve(DeleteTemplateAction::class)($blueprint);

        Storage::disk('public')->assertMissing('whatsapp-templates/shared.jpg');
    }

    #[Test]
    public function service_soft_delete_removes_an_unreferenced_media_file(): void
    {
        $this->storeImage('whatsapp-templates/only.jpg');

        $template = $this->createImageTemplate('whatsapp-templates/only.jpg', 'only.jpg');

        $this->templateService->softDeleteTemplate($template);

        Storage::disk('public')->assertMissing('whatsapp-templates/only.jpg');
    }

    #[Test]
    public function blueprint_media_is_copied_by_reference_and_survives_gym_copy_creation(): void
    {
        $this->storeImage('whatsapp-templates/blueprint-header.jpg');

        $blueprint = $this->createImageBlueprint('whatsapp-templates/blueprint-header.jpg', 'blueprint-header.jpg');

        $this->templateService->createDefaultTemplates($this->gym->id);

        $copy = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', $blueprint->name)
            ->firstOrFail();

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $copy->header_type);
        $this->assertSame($blueprint->media_path, $copy->media_path);
        $this->assertSame($blueprint->media_filename, $copy->media_filename);
        $this->assertSame($blueprint->media_mime, $copy->media_mime);
        $this->assertSame($blueprint->media_size, $copy->media_size);
        Storage::disk('public')->assertExists('whatsapp-templates/blueprint-header.jpg');
    }

    #[Test]
    public function provider_rejection_retains_the_uploaded_file_for_retry(): void
    {
        $this->storeImage('whatsapp-templates/rejected.jpg');
        $template = $this->createImageTemplate('whatsapp-templates/rejected.jpg', 'rejected.jpg');

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACtest_cleanup_sid',
            'twilio_auth_token' => 'test_cleanup_token',
            'waba_id' => 'waba_cleanup_490',
            'status' => 'active',
            'verification_status' => 'verified',
        ]);

        $template->meta_template_id = 'meta_rejected_490';
        $template->status = WhatsAppTemplateStatusEnum::PENDING;
        $template->save();

        (new \App\Jobs\ProcessMetaTemplateWebhook(
            'waba_cleanup_490',
            'meta_rejected_490',
            'REJECTED',
            'Unsupported content',
            'PENDING',
        ))->handle();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateStatusEnum::REJECTED, $template->status);
        $this->assertSame('whatsapp-templates/rejected.jpg', $template->media_path);
        Storage::disk('public')->assertExists('whatsapp-templates/rejected.jpg');
    }

    #[Test]
    public function provider_submission_failure_retains_the_uploaded_file_for_retry(): void
    {
        Config::set('services.twilio.use_sandbox', false);
        Config::set('services.twilio.master_sid', 'ACmaster_cleanup_490');
        Config::set('services.twilio.master_token', 'master_token_cleanup_490');

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACsub_cleanup_490',
            'twilio_auth_token' => 'sub_token_cleanup_490',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
        ]);

        $this->storeImage('whatsapp-templates/retry.jpg');
        $template = $this->createImageTemplate('whatsapp-templates/retry.jpg', 'retry.jpg');

        Http::fake([
            'https://content.twilio.com/v1/Content' => Http::response(['message' => 'Provider unavailable'], 500),
        ]);

        $service = new TwilioTemplateService(
            new TwilioContext($this->gym->id),
            $this->templateService,
        );

        $result = $service->submitTemplate($template);

        $this->assertFalse($result->success);
        $template->refresh();
        $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $template->status);
        $this->assertSame('whatsapp-templates/retry.jpg', $template->media_path);
        Storage::disk('public')->assertExists('whatsapp-templates/retry.jpg');
    }

    private function createImageTemplate(string $path, string $filename): WhatsAppTemplate
    {
        return $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'media_cleanup_template',
            'display_name' => 'Media Cleanup Template',
            'body' => 'Hello there',
            'category' => 'utility',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'media_path' => $path,
            'media_filename' => $filename,
            'media_mime' => 'image/jpeg',
            'media_size' => 1024,
        ]));
    }

    private function createImageBlueprint(string $path, string $filename): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_media_cleanup',
            'display_name' => 'Blueprint Media Cleanup',
            'body' => 'Blueprint body',
            'category' => 'utility',
            'language' => 'en_US',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => $path,
            'media_filename' => $filename,
            'media_mime' => 'image/jpeg',
            'media_size' => Storage::disk('public')->size($path),
        ]);
        $template->is_default = true;
        $template->save();

        return $template;
    }

    private function storeImage(string $path): void
    {
        $file = UploadedFile::fake()->image('header.jpg', 20, 20);
        Storage::disk('public')->put($path, (string) file_get_contents($file->getRealPath()));
    }
}

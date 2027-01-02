<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentValidator;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateMediaAuthoringTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private User $owner;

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
        $this->owner = User::factory()->create();
        $this->gym->users()->attach($this->owner->id, ['role' => DefaultRole::GYM_OWNER->value]);

        setPermissionsTeamId($this->gym->id);
        $role = Role::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $this->owner->assignRole($role);
        $this->syncPermissions($role, [
            'view_any_whatsapp_template',
            'view_whatsapp_template',
            'create_whatsapp_template',
            'update_whatsapp_template',
        ]);

        $this->actingAs($this->owner);
        Filament::setTenant($this->gym);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[Test]
    public function create_form_reveals_the_media_upload_only_for_image_and_document_modalities(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('media_path')
            ->assertFormFieldIsHidden('media_path')
            ->fillForm(['header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value])
            ->assertFormFieldIsVisible('media_path')
            ->fillForm(['header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value])
            ->assertFormFieldIsVisible('media_path')
            ->fillForm(['header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value])
            ->assertFormFieldIsHidden('media_path')
            ->fillForm(['header_type' => WhatsAppTemplateHeaderTypeEnum::NONE->value])
            ->assertFormFieldIsHidden('media_path');
    }

    #[Test]
    public function image_and_document_modalities_require_an_uploaded_file(): void
    {
        foreach ([WhatsAppTemplateHeaderTypeEnum::IMAGE->value, WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value] as $modality) {
            Livewire::test(CreateWhatsAppTemplate::class)
                ->fillForm([
                    'name' => 'missing_media_' . $modality,
                    'display_name' => 'Missing Media',
                    'body' => 'Body text',
                    'category' => 'utility',
                    'header_type' => $modality,
                ])
                ->call('create')
                ->assertHasFormErrors(['media_path' => TemplateContentValidator::MEDIA_REQUIRED_MESSAGE]);

            $this->assertDatabaseMissing('whatsapp_templates', [
                'gym_id' => $this->gym->id,
                'name' => 'missing_media_' . $modality,
            ]);
        }
    }

    #[Test]
    public function admin_can_create_a_template_with_an_uploaded_image_header(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'image_header_template',
                'display_name' => 'Image Header Template',
                'body' => 'Hi {{1}}, check this out.',
                'category' => 'utility',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'media_path' => UploadedFile::fake()->image('header.jpg', 40, 30),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'image_header_template')
            ->firstOrFail();

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $template->header_type);
        $this->assertIsString($template->media_path);
        $this->assertStringStartsWith('whatsapp-templates/', $template->media_path);
        $this->assertStringEndsWith('.jpg', $template->media_path);
        $this->assertSame('header.jpg', $template->media_filename);
        $this->assertSame('image/jpeg', $template->media_mime);
        $this->assertGreaterThan(0, $template->media_size);
        $this->assertTrue(Storage::disk('public')->exists($template->media_path));
        $this->assertStringStartsWith('https://cdn.example.test/storage/whatsapp-templates/', (string) $template->mediaPublicUrl());
    }

    #[Test]
    public function admin_can_create_a_template_with_an_uploaded_pdf_document_header(): void
    {
        $pdf = UploadedFile::fake()->createWithContent(
            'brochure.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF\n",
        );

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'document_header_template',
                'display_name' => 'Document Header Template',
                'body' => 'Please see the attached notice.',
                'category' => 'utility',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
                'media_path' => $pdf,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'document_header_template')
            ->firstOrFail();

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::DOCUMENT, $template->header_type);
        $this->assertIsString($template->media_path);
        $this->assertStringEndsWith('.pdf', $template->media_path);
        $this->assertSame('brochure.pdf', $template->media_filename);
        $this->assertSame('application/pdf', $template->media_mime);
        $this->assertGreaterThan(0, $template->media_size);
        $this->assertTrue(Storage::disk('public')->exists($template->media_path));
    }

    #[Test]
    public function admin_upload_validation_rejects_invalid_mime_types_and_sizes(): void
    {
        $invalidUploads = [
            'image modality with gif' => [
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'file' => UploadedFile::fake()->image('photo.gif', 20, 20),
            ],
            'image modality with pdf' => [
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'file' => UploadedFile::fake()->createWithContent(
                    'document.pdf',
                    "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF\n",
                ),
            ],
            'document modality with png' => [
                'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
                'file' => UploadedFile::fake()->image('photo.png', 20, 20),
            ],
            'image over 5 MB' => [
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'file' => UploadedFile::fake()->image('big.jpg', 20, 20)->size(5121),
            ],
            'document over 16 MB' => [
                'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
                'file' => UploadedFile::fake()->create('big.pdf', 16385, 'application/pdf'),
            ],
        ];

        foreach ($invalidUploads as $label => $case) {
            Livewire::test(CreateWhatsAppTemplate::class)
                ->fillForm([
                    'name' => 'invalid_media_upload',
                    'display_name' => 'Invalid Media Upload',
                    'body' => 'Body text',
                    'category' => 'utility',
                    'header_type' => $case['header_type'],
                    'media_path' => $case['file'],
                ])
                ->call('create')
                ->assertHasFormErrors(['media_path']);

            $this->assertDatabaseMissing('whatsapp_templates', [
                'gym_id' => $this->gym->id,
                'name' => 'invalid_media_upload',
            ]);
        }
    }

    #[Test]
    public function changing_modality_to_none_or_text_clears_media_and_deletes_the_unreferenced_old_files(): void
    {
        $template = $this->createStoredImageTemplate();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Now a text header',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->header_type);
        $this->assertSame('Now a text header', $template->header_text);
        $this->assertNull($template->media_path);
        $this->assertNull($template->media_filename);
        $this->assertNull($template->media_mime);
        $this->assertNull($template->media_size);
        Storage::disk('public')->assertMissing('whatsapp-templates/header-photo.jpg');

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'media_path' => UploadedFile::fake()->image('new.png', 20, 20),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $template->header_type);
        $this->assertStringEndsWith('.png', (string) $template->media_path);
        $this->assertSame('new.png', $template->media_filename);
        $this->assertSame('image/png', $template->media_mime);
        $newPath = (string) $template->media_path;
        Storage::disk('public')->assertExists($newPath);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm(['header_type' => WhatsAppTemplateHeaderTypeEnum::NONE->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::NONE, $template->header_type);
        $this->assertNull($template->media_path);
        $this->assertNull($template->media_mime);
        Storage::disk('public')->assertMissing($newPath);
    }

    #[Test]
    public function editing_other_fields_keeps_the_stored_media_metadata_and_original_filename(): void
    {
        $template = $this->createStoredImageTemplate();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm(['body' => 'Updated body without changing the file.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame('whatsapp-templates/header-photo.jpg', $template->media_path);
        $this->assertSame('photo.jpg', $template->media_filename);
        $this->assertSame('image/jpeg', $template->media_mime);
        $this->assertGreaterThan(0, $template->media_size);
    }

    #[Test]
    public function tampered_media_state_is_rejected_on_edit_and_keeps_the_saved_file(): void
    {
        $template = $this->createStoredImageTemplate();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->set('data.media_path', ['tampered' => 'whatsapp-templates/evil.php'])
            ->set('data.media_filename', 'evil.php')
            ->call('save')
            ->assertHasFormErrors(['media_path']);

        $template->refresh();
        $this->assertSame('whatsapp-templates/header-photo.jpg', $template->media_path);
        $this->assertSame('photo.jpg', $template->media_filename);
        $this->assertSame('image/jpeg', $template->media_mime);
    }

    #[Test]
    public function locked_templates_show_media_read_only_and_ignore_tampered_values(): void
    {
        $template = $this->createStoredImageTemplate(WhatsAppTemplateStatusEnum::PENDING);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('media_path')
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE->value,
            ])
            ->set('data.media_path', ['tampered' => 'whatsapp-templates/tampered.png'])
            ->set('data.media_filename', 'tampered.png')
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $template->header_type);
        $this->assertSame('whatsapp-templates/header-photo.jpg', $template->media_path);
        $this->assertSame('photo.jpg', $template->media_filename);
        $this->assertSame('image/jpeg', $template->media_mime);
        $this->assertSame(204800, $template->media_size);
    }

    #[Test]
    public function creating_from_a_default_blueprint_copies_the_shared_media_reference(): void
    {
        $file = UploadedFile::fake()->image('blueprint-header.jpg', 20, 20);
        Storage::disk('public')->put(
            'whatsapp-templates/blueprint-header.jpg',
            (string) file_get_contents($file->getRealPath()),
        );

        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_image_header',
            'display_name' => 'Blueprint Image Header',
            'body' => 'Blueprint body.',
            'category' => 'utility',
            'language' => 'en_US',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/blueprint-header.jpg',
            'media_filename' => 'blueprint-header.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => Storage::disk('public')->size('whatsapp-templates/blueprint-header.jpg'),
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm(['_default_template' => $blueprint->name])
            ->assertFormSet([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $gymTemplate = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', $blueprint->name)
            ->firstOrFail();

        $this->assertSame('whatsapp-templates/blueprint-header.jpg', $gymTemplate->media_path);
        $this->assertSame('blueprint-header.jpg', $gymTemplate->media_filename);
        $this->assertSame('image/jpeg', $gymTemplate->media_mime);
        Storage::disk('public')->assertExists('whatsapp-templates/blueprint-header.jpg');
    }

    #[Test]
    public function editing_a_shared_media_template_keeps_the_blueprint_file(): void
    {
        $file = UploadedFile::fake()->image('shared.jpg', 20, 20);
        Storage::disk('public')->put(
            'whatsapp-templates/shared.jpg',
            (string) file_get_contents($file->getRealPath()),
        );

        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'shared_media_blueprint',
            'display_name' => 'Shared Media Blueprint',
            'body' => 'Blueprint body.',
            'category' => 'utility',
            'language' => 'en_US',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/shared.jpg',
            'media_filename' => 'shared.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => Storage::disk('public')->size('whatsapp-templates/shared.jpg'),
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'shared_media_copy',
            'display_name' => 'Shared Media Copy',
            'body' => 'Gym template body.',
            'category' => 'utility',
            'is_default' => false,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/shared.jpg',
            'media_filename' => 'shared.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => Storage::disk('public')->size('whatsapp-templates/shared.jpg'),
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm(['header_type' => WhatsAppTemplateHeaderTypeEnum::NONE->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::NONE, $template->fresh()?->header_type);
        Storage::disk('public')->assertExists('whatsapp-templates/shared.jpg');
    }

    #[Test]
    public function importing_a_default_blueprint_copies_the_shared_media_reference(): void
    {
        $file = UploadedFile::fake()->image('import-header.jpg', 20, 20);
        Storage::disk('public')->put(
            'whatsapp-templates/import-header.jpg',
            (string) file_get_contents($file->getRealPath()),
        );

        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_import_media',
            'display_name' => 'Blueprint Import Media',
            'body' => 'Blueprint body.',
            'category' => 'utility',
            'language' => 'en_US',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/import-header.jpg',
            'media_filename' => 'import-header.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => Storage::disk('public')->size('whatsapp-templates/import-header.jpg'),
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('importDefault', data: [
                'template_names' => [$blueprint->name],
            ])
            ->assertHasNoActionErrors();

        $copy = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', $blueprint->name)
            ->firstOrFail();

        $this->assertSame('whatsapp-templates/import-header.jpg', $copy->media_path);
        $this->assertSame('import-header.jpg', $copy->media_filename);
        $this->assertSame('image/jpeg', $copy->media_mime);
        Storage::disk('public')->assertExists('whatsapp-templates/import-header.jpg');
    }

    private function createStoredImageTemplate(WhatsAppTemplateStatusEnum $status = WhatsAppTemplateStatusEnum::DRAFT): WhatsAppTemplate
    {
        $file = UploadedFile::fake()->image('photo.jpg', 20, 20);
        Storage::disk('public')->put(
            'whatsapp-templates/header-photo.jpg',
            (string) file_get_contents($file->getRealPath()),
        );

        return WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'stored_image_template',
            'display_name' => 'Stored Image Template',
            'body' => 'Hi {{1}}, check this out.',
            'category' => 'utility',
            'is_default' => false,
            'status' => $status,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'header_text' => null,
            'media_path' => 'whatsapp-templates/header-photo.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 204800,
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function syncPermissions(Role $role, array $permissions): void
    {
        $ids = [];

        foreach ($permissions as $name) {
            $ids[] = SpatiePermission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }

        $role->permissions()->syncWithoutDetaching($ids);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

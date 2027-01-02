<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\SuperAdmin;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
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

        $superAdmin = User::factory()->create();
        $role = Role::findOrCreate(DefaultRole::SUPER_ADMIN->value, 'web');
        $superAdmin->assignRole($role);

        $permissions = [];
        foreach ([
            'view_any_whatsapp_template',
            'view_whatsapp_template',
            'create_whatsapp_template',
            'update_whatsapp_template',
        ] as $name) {
            $permissions[] = SpatiePermission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }
        $role->permissions()->syncWithoutDetaching($permissions);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));
    }

    #[Test]
    public function super_admin_can_create_a_blueprint_with_an_uploaded_image_header(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('media_path')
            ->assertFormFieldIsHidden('media_path')
            ->fillForm([
                'name' => 'blueprint_image_header',
                'display_name' => 'Blueprint Image Header',
                'body' => 'Hi {{1}}, check this out.',
                'category' => 'utility',
                'status' => 'approved',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'media_path' => UploadedFile::fake()->image('blueprint.png', 30, 30),
            ])
            ->assertFormFieldIsVisible('media_path')
            ->call('create')
            ->assertHasNoFormErrors();

        $blueprint = WhatsAppTemplate::query()
            ->whereNull('gym_id')
            ->where('name', 'blueprint_image_header')
            ->firstOrFail();

        $this->assertTrue($blueprint->is_default);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $blueprint->header_type);
        $this->assertIsString($blueprint->media_path);
        $this->assertStringStartsWith('whatsapp-templates/', $blueprint->media_path);
        $this->assertSame('blueprint.png', $blueprint->media_filename);
        $this->assertSame('image/png', $blueprint->media_mime);
        $this->assertGreaterThan(0, $blueprint->media_size);
        $this->assertTrue(Storage::disk('public')->exists($blueprint->media_path));
        $this->assertNull($blueprint->provider_metadata);
    }

    #[Test]
    public function super_admin_blueprint_edit_clears_media_when_modality_changes_to_text(): void
    {
        $blueprint = $this->createStoredImageBlueprint();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Blueprint text header',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $blueprint->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $blueprint->header_type);
        $this->assertSame('Blueprint text header', $blueprint->header_text);
        $this->assertNull($blueprint->media_path);
        $this->assertNull($blueprint->media_filename);
        $this->assertNull($blueprint->media_mime);
        $this->assertNull($blueprint->media_size);
        $this->assertTrue(Storage::disk('public')->exists('whatsapp-templates/blueprint-photo.jpg'));
    }

    #[Test]
    public function super_admin_blueprint_rejects_invalid_media_uploads_and_tampered_state(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'blueprint_invalid_media',
                'display_name' => 'Blueprint Invalid Media',
                'body' => 'Blueprint body',
                'category' => 'utility',
                'status' => 'approved',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'media_path' => UploadedFile::fake()->image('photo.gif', 20, 20),
            ])
            ->call('create')
            ->assertHasFormErrors(['media_path']);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => null,
            'name' => 'blueprint_invalid_media',
        ]);

        $blueprint = $this->createStoredImageBlueprint();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->set('data.media_path', ['tampered' => 'whatsapp-templates/evil.php'])
            ->set('data.media_filename', 'evil.php')
            ->call('save')
            ->assertHasFormErrors(['media_path']);

        $this->assertSame('whatsapp-templates/blueprint-photo.jpg', $blueprint->fresh()?->media_path);
    }

    private function createStoredImageBlueprint(): WhatsAppTemplate
    {
        $file = UploadedFile::fake()->image('photo.jpg', 20, 20);
        Storage::disk('public')->put(
            'whatsapp-templates/blueprint-photo.jpg',
            (string) file_get_contents($file->getRealPath()),
        );

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_image_header',
            'display_name' => 'Blueprint Image Header',
            'body' => 'Hi {{1}}, blueprint body.',
            'category' => 'utility',
            'language' => 'en_US',
            'variables' => [],
            'variable_count' => 0,
            'variable_placeholder' => [],
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/blueprint-photo.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 204800,
        ]);
        $template->is_default = true;
        $template->save();

        return $template;
    }
}

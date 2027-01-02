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
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateFormPreviewTest extends TestCase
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
    public function super_admin_form_preview_renders_formatting_emoji_header_and_footer(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'blueprint_preview',
                'display_name' => 'Blueprint Preview',
                'body' => '<p>Hi <strong>{{1}}</strong>,</p><p><em>Remember</em> your <del>payment</del> today! 💪</p>',
                'category' => 'utility',
                'status' => 'approved',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Payment for {{1}}',
                'footer' => 'Reply STOP to opt out',
            ])
            ->assertSeeHtml('class="wa-tpl-preview-surface"')
            ->assertSeeHtml('Hi <strong>John Doe</strong>,<br><em>Remember</em> your <del>payment</del> today! 💪')
            ->assertSeeHtml('Payment for John Doe')
            ->assertSeeHtml('wa-tpl-preview-footer')
            ->assertSee('Reply STOP to opt out')
            ->assertDontSee('*John*');
    }

    #[Test]
    public function super_admin_edit_form_preview_shows_media_thumbnail_and_document_badge(): void
    {
        Storage::disk('public')->put('whatsapp-templates/blueprint.jpg', 'fake-jpg-content');

        $imageBlueprint = $this->createBlueprint([
            'name' => 'blueprint_image',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/blueprint.jpg',
            'media_filename' => 'blueprint.jpg',
            'media_mime' => 'image/jpeg',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $imageBlueprint->getRouteKey()])
            ->assertSeeHtml('class="wa-tpl-preview-media-img"')
            ->assertSeeHtml('https://cdn.example.test/storage/whatsapp-templates/blueprint.jpg');

        Storage::disk('public')->put('whatsapp-templates/guide.pdf', 'fake-pdf-content');

        $documentBlueprint = $this->createBlueprint([
            'name' => 'blueprint_document',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT,
            'media_path' => 'whatsapp-templates/guide.pdf',
            'media_filename' => 'guide.pdf',
            'media_mime' => 'application/pdf',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $documentBlueprint->getRouteKey()])
            ->assertSeeHtml('class="wa-tpl-preview-media-badge"')
            ->assertSee('guide.pdf')
            ->assertSee('Document header');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createBlueprint(array $attributes = []): WhatsAppTemplate
    {
        $blueprint = WhatsAppTemplate::factory()->create(array_merge([
            'gym_id' => null,
            'name' => 'blueprint_preview',
            'display_name' => 'Blueprint Preview',
            'body' => 'Blueprint body.',
            'category' => 'utility',
            'language' => 'en_US',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ], $attributes));
        $blueprint->is_default = true;
        $blueprint->save();

        return $blueprint;
    }
}

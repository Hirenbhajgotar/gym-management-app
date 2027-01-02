<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateFormPreviewTest extends TestCase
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
    public function admin_form_preview_renders_formatted_body_with_samples_emoji_and_newlines(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'body' => "Hello {{1}},\n*Bold* _italic_ ~strike~ 💪",
            'variable_placeholder' => [
                'header' => [],
                'body' => [
                    1 => ['example' => 'Riya Kapoor', 'placeholder' => 'Member Name'],
                ],
            ],
            'variable_count' => 1,
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertSeeHtml('Hello Riya Kapoor,<br><strong>Bold</strong> <em>italic</em> <del>strike</del> 💪')
            ->assertDontSee('*Bold*')
            ->assertDontSee('~strike~')
            ->fillForm([
                'body' => '<p>Updated <strong>{{1}}</strong> for _today_ ~only~ 🎉</p>',
            ])
            ->assertSeeHtml('Updated <strong>Riya Kapoor</strong> for <em>today</em> <del>only</del> 🎉');
    }

    #[Test]
    public function admin_form_preview_renders_text_header_with_resolved_sample_and_footer(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Reminder for {{1}}',
            'body' => 'Hello {{1}}, pay now.',
            'footer' => 'Reply STOP to opt out',
            'variable_placeholder' => [
                'header' => [
                    1 => ['example' => 'Header Person'],
                ],
                'body' => [
                    1 => ['example' => 'Body Person'],
                ],
            ],
            'variable_count' => 1,
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertSeeHtml('wa-tpl-preview-header')
            ->assertSeeHtml('Reminder for Header Person')
            ->assertSeeHtml('Hello Body Person, pay now.')
            ->assertSeeHtml('wa-tpl-preview-footer')
            ->assertSee('Reply STOP to opt out')
            ->fillForm([
                'header_text' => 'Updated for {{1}}',
                'footer' => 'New footer text',
            ])
            ->assertSeeHtml('Updated for Header Person')
            ->assertSee('New footer text');
    }

    #[Test]
    public function admin_form_preview_shows_an_image_thumbnail_for_image_headers(): void
    {
        Storage::disk('public')->put('whatsapp-templates/header-photo.jpg', 'fake-jpg-content');

        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/header-photo.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 2048,
            'body' => 'Check this photo out.',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertSeeHtml('class="wa-tpl-preview-media-img"')
            ->assertSeeHtml('https://cdn.example.test/storage/whatsapp-templates/header-photo.jpg')
            ->assertSee('photo.jpg');
    }

    #[Test]
    public function admin_form_preview_shows_a_document_badge_for_document_headers(): void
    {
        Storage::disk('public')->put('whatsapp-templates/brochure.pdf', 'fake-pdf-content');

        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT,
            'media_path' => 'whatsapp-templates/brochure.pdf',
            'media_filename' => 'brochure.pdf',
            'media_mime' => 'application/pdf',
            'media_size' => 4096,
            'body' => 'Please read the attached brochure.',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertSeeHtml('class="wa-tpl-preview-media-badge"')
            ->assertSee('brochure.pdf')
            ->assertSee('Document header')
            ->assertDontSeeHtml('class="wa-tpl-preview-media-img"');
    }

    #[Test]
    public function admin_form_preview_appears_for_header_and_footer_before_a_body_is_written(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'footer' => 'Reply STOP to opt out',
            ])
            ->assertSeeHtml('wa-tpl-preview-media-badge')
            ->assertSee('Reply STOP to opt out');
    }

    #[Test]
    public function admin_default_template_preview_uses_the_shared_renderer_for_header_body_and_footer(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_preview',
            'display_name' => 'Blueprint Preview',
            'body' => 'Hi *{{1}}*, welcome! 💪',
            'category' => 'utility',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Welcome {{1}}',
            'footer' => 'Managed by FitZone',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'variable_placeholder' => [
                'header' => [1 => ['example' => 'Header Name']],
                'body' => [1 => ['example' => 'Riya Kapoor']],
            ],
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm(['_default_template' => $blueprint->name])
            ->assertSeeHtml('Welcome Header Name')
            ->assertSeeHtml('Hi <strong>Riya Kapoor</strong>, welcome! 💪')
            ->assertSee('Managed by FitZone');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTemplate(WhatsAppTemplateStatusEnum $status, array $attributes = []): WhatsAppTemplate
    {
        return WhatsAppTemplate::factory()->create(array_merge([
            'gym_id' => $this->gym->id,
            'name' => 'preview_template',
            'display_name' => 'Preview Template',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'is_default' => false,
            'status' => $status,
            'footer' => null,
        ], $attributes));
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function syncPermissions(Role $role, array $permissions): void
    {
        $ids = [];

        foreach ($permissions as $name) {
            $ids[] = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }

        $role->permissions()->syncWithoutDetaching($ids);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

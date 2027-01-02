<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\SuperAdmin;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentValidator;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateFooterAuthoringTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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
    public function super_admin_can_create_a_blueprint_with_a_static_footer(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('footer')
            ->fillForm([
                'name' => 'blueprint_footer',
                'display_name' => 'Blueprint Footer',
                'body' => 'Hi {{1}}, this is a blueprint.',
                'category' => 'utility',
                'status' => 'approved',
                'footer' => 'Reply STOP to opt out',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $blueprint = WhatsAppTemplate::query()
            ->whereNull('gym_id')
            ->where('name', 'blueprint_footer')
            ->firstOrFail();

        $this->assertTrue($blueprint->is_default);
        $this->assertSame('Reply STOP to opt out', $blueprint->footer);
    }

    #[Test]
    public function super_admin_can_edit_and_clear_a_blueprint_footer(): void
    {
        $blueprint = $this->createBlueprint();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->assertFormFieldIsEnabled('footer')
            ->fillForm(['footer' => 'Updated blueprint footer'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Updated blueprint footer', $blueprint->fresh()?->footer);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->fillForm(['footer' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($blueprint->fresh()?->footer);
    }

    /**
     * @return array<string, array{footer: string, message: string}>
     */
    public static function invalidBlueprintFooters(): array
    {
        return [
            'over 60 characters' => [
                'footer' => str_repeat('a', 61),
                'message' => TemplateContentValidator::FOOTER_TOO_LONG_MESSAGE,
            ],
            'variables' => [
                'footer' => 'Reply STOP for {{1}}',
                'message' => TemplateContentValidator::FOOTER_VARIABLES_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidBlueprintFooters')]
    public function super_admin_footer_validation_rejects_invalid_input(string $footer, string $message): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'invalid_blueprint_footer',
                'display_name' => 'Invalid Blueprint Footer',
                'body' => 'Blueprint body',
                'category' => 'utility',
                'status' => 'approved',
                'footer' => $footer,
            ])
            ->call('create')
            ->assertHasFormErrors(['footer' => $message]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => null,
            'name' => 'invalid_blueprint_footer',
        ]);
    }

    #[Test]
    public function super_admin_blueprint_footer_allows_emoji_and_newlines_because_blueprints_are_db_only(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'blueprint_rich_footer',
                'display_name' => 'Blueprint Rich Footer',
                'body' => 'Blueprint body',
                'category' => 'utility',
                'status' => 'approved',
                'footer' => "Thanks 😊\nReply STOP to opt out",
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $blueprint = WhatsAppTemplate::query()
            ->whereNull('gym_id')
            ->where('name', 'blueprint_rich_footer')
            ->firstOrFail();

        $this->assertSame("Thanks 😊\nReply STOP to opt out", $blueprint->footer);
    }

    private function createBlueprint(): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_footer',
            'display_name' => 'Blueprint Footer',
            'body' => 'Hi {{1}}, blueprint body.',
            'category' => 'utility',
            'language' => 'en_US',
            'variables' => [],
            'variable_count' => 0,
            'variable_placeholder' => [],
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
            'footer' => 'Initial blueprint footer',
        ]);

        $template->is_default = true;
        $template->save();

        return $template;
    }
}

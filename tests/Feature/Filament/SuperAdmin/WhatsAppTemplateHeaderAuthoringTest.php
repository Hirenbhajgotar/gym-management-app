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
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateHeaderAuthoringTest extends TestCase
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
    public function super_admin_can_create_a_blueprint_with_a_text_header(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('header_type')
            ->assertFormFieldExists('header_text')
            ->fillForm([
                'name' => 'blueprint_header',
                'display_name' => 'Blueprint Header',
                'body' => 'Hi {{1}}, this is a blueprint.',
                'category' => 'utility',
                'status' => 'approved',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Welcome {{1}}',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $blueprint = WhatsAppTemplate::query()
            ->whereNull('gym_id')
            ->where('name', 'blueprint_header')
            ->firstOrFail();

        $this->assertTrue($blueprint->is_default);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $blueprint->header_type);
        $this->assertSame('Welcome {{1}}', $blueprint->header_text);
        $this->assertArrayHasKey(1, $blueprint->getHeaderPlaceholders());
        $this->assertSame('{{1}}', $blueprint->getHeaderPlaceholders()[1]['variable']);
    }

    #[Test]
    public function super_admin_can_edit_a_blueprint_header_and_changing_modality_clears_header_text(): void
    {
        $blueprint = $this->createBlueprint();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Updated blueprint {{1}}',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $blueprint->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $blueprint->header_type);
        $this->assertSame('Updated blueprint {{1}}', $blueprint->header_text);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $blueprint->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::DOCUMENT, $blueprint->header_type);
        $this->assertNull($blueprint->header_text);
        $this->assertSame([], $blueprint->getHeaderPlaceholders());
    }

    /**
     * @return array<string, array{headerType: string, headerText: ?string, errorField: string}>
     */
    public static function invalidBlueprintHeaders(): array
    {
        return [
            'over 60 characters' => [
                'headerType' => 'text',
                'headerText' => str_repeat('a', 61),
                'errorField' => 'header_text',
            ],
            'two variables' => [
                'headerType' => 'text',
                'headerText' => 'Hi {{1}} {{1}}',
                'errorField' => 'header_text',
            ],
            'markdown characters' => [
                'headerType' => 'text',
                'headerText' => '~Strike~ header',
                'errorField' => 'header_text',
            ],
            'invalid modality' => [
                'headerType' => 'video',
                'headerText' => null,
                'errorField' => 'header_type',
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidBlueprintHeaders')]
    public function super_admin_header_validation_rejects_invalid_input(string $headerType, ?string $headerText, string $errorField): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'invalid_blueprint_header',
                'display_name' => 'Invalid Blueprint Header',
                'body' => 'Blueprint body',
                'category' => 'utility',
                'status' => 'approved',
                'header_type' => $headerType,
                'header_text' => $headerText,
            ])
            ->call('create')
            ->assertHasFormErrors([$errorField]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => null,
            'name' => 'invalid_blueprint_header',
        ]);
    }

    #[Test]
    public function super_admin_blueprint_form_keeps_text_header_enabled_because_blueprints_are_db_only(): void
    {
        $component = Livewire::test(CreateWhatsAppTemplate::class);

        /** @var Select $field */
        $field = $component->instance()->form->getFlatFields(withHidden: true)['header_type'];

        $this->assertFalse($field->isOptionDisabled(WhatsAppTemplateHeaderTypeEnum::TEXT->value, 'Text'));
    }

    private function createBlueprint(): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_header',
            'display_name' => 'Blueprint Header',
            'body' => 'Hi {{1}}, blueprint body.',
            'category' => 'utility',
            'language' => 'en_US',
            'variables' => [],
            'variable_count' => 0,
            'variable_placeholder' => [],
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);

        $template->is_default = true;
        $template->save();

        return $template;
    }
}

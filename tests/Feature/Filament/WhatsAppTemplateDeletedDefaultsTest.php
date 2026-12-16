<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppTemplateDeletedDefaultsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $owner = User::factory()->create();
        $this->gym->users()->attach($owner->id, ['role' => DefaultRole::GYM_OWNER->value]);

        setPermissionsTeamId($this->gym->id);
        $role = Role::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $owner->assignRole($role);

        $permissions = [];
        foreach ([
            'view_any_whatsapp_template',
            'view_whatsapp_template',
            'create_whatsapp_template',
            'update_whatsapp_template',
        ] as $name) {
            $permissions[] = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }
        $role->permissions()->syncWithoutDetaching($permissions);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($owner);
        Filament::setTenant($this->gym);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[Test]
    public function import_action_does_not_offer_or_import_a_soft_deleted_default_template(): void
    {
        $this->createBlueprint('live_blueprint');
        $this->createBlueprint('deleted_blueprint', deleted: true);

        Livewire::test(ListWhatsAppTemplates::class)
            ->mountAction('importDefault')
            ->assertSee('Live Blueprint')
            ->assertDontSee('Deleted Blueprint');

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('importDefault', data: [
                'template_names' => ['deleted_blueprint'],
            ])
            ->assertNotified('No New Templates');

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'deleted_blueprint',
        ]);

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('importDefault', data: [
                'template_names' => ['live_blueprint', 'deleted_blueprint'],
            ])
            ->assertNotified('Templates Imported!');

        $this->assertDatabaseHas('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'live_blueprint',
            'status' => WhatsAppTemplateStatusEnum::DRAFT->value,
        ]);
        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'deleted_blueprint',
        ]);
    }

    #[Test]
    public function get_defaults_ignores_tenant_scope_and_excludes_soft_deleted_blueprints(): void
    {
        $this->createBlueprint('live_blueprint');
        $this->createBlueprint('deleted_blueprint', deleted: true);

        $originalGlobalScopes = WhatsAppTemplate::getAllGlobalScopes();
        $gym = $this->gym;
        WhatsAppTemplate::addGlobalScope(
            'test_tenant_scope',
            fn (Builder $query): Builder => $query->whereBelongsTo($gym),
        );

        try {
            $names = WhatsAppTemplate::getDefaults()->pluck('name')->all();

            $this->assertContains('live_blueprint', $names);
            $this->assertNotContains('deleted_blueprint', $names);
        } finally {
            WhatsAppTemplate::setAllGlobalScopes($originalGlobalScopes);
        }
    }

    #[Test]
    public function create_form_default_picker_excludes_soft_deleted_default_templates(): void
    {
        $this->createBlueprint('live_blueprint');
        $this->createBlueprint('deleted_blueprint', deleted: true);

        $formDefaults = WhatsAppTemplateResource::getDefaultTemplatesForForm();
        $this->assertArrayHasKey('live_blueprint', $formDefaults);
        $this->assertArrayNotHasKey('deleted_blueprint', $formDefaults);

        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertSuccessful()
            ->assertFormFieldExists('_default_template', function (Select $field): bool {
                $options = $field->getOptions();

                return array_key_exists('live_blueprint', $options)
                    && ! array_key_exists('deleted_blueprint', $options);
            });
    }

    #[Test]
    public function gym_owner_cannot_create_a_template_from_a_deleted_default_blueprint(): void
    {
        $this->createBlueprint('deleted_blueprint', deleted: true);

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                '_default_template' => 'deleted_blueprint',
                'name' => '',
                'display_name' => '',
                'body' => '',
            ])
            ->call('create')
            ->assertHasFormErrors(['name', 'display_name', 'body']);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'deleted_blueprint',
        ]);
    }

    private function createBlueprint(string $name, bool $deleted = false): WhatsAppTemplate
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

        if ($deleted) {
            $template->delete();
        }

        return $template;
    }
}

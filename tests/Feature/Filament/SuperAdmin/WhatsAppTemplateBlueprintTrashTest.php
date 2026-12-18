<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\SuperAdmin;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppTemplateBlueprintTrashTest extends TestCase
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
            'restore_whatsapp_template',
            'force_delete_whatsapp_template',
            'restore_any_whatsapp_template',
            'force_delete_any_whatsapp_template',
        ] as $name) {
            $permissions[] = Permission::query()->firstOrCreate([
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
    public function super_admin_can_see_trashed_blueprints_and_restore_one(): void
    {
        $blueprint = $this->createBlueprint('blueprint_to_restore');
        $blueprint->delete();

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSuccessful()
            ->assertCanNotSeeTableRecords([$blueprint])
            ->filterTable('trashed', false)
            ->assertCanSeeTableRecords([$blueprint])
            ->assertTableActionVisible('restore', $blueprint)
            ->assertTableActionVisible('forceDelete', $blueprint)
            ->callTableAction('restore', $blueprint);

        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $blueprint->id]);
        $this->assertTrue(WhatsAppTemplate::getDefaults()->contains('id', $blueprint->id));
    }

    #[Test]
    public function super_admin_can_permanently_delete_a_trashed_blueprint(): void
    {
        $blueprint = $this->createBlueprint('blueprint_to_force_delete');
        $blueprint->delete();

        Livewire::test(ListWhatsAppTemplates::class)
            ->filterTable('trashed', false)
            ->assertTableActionVisible('forceDelete', $blueprint)
            ->callTableAction('forceDelete', $blueprint);

        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $blueprint->id]);
    }

    #[Test]
    public function super_admin_can_bulk_restore_trashed_blueprints(): void
    {
        $first = $this->createBlueprint('first_blueprint');
        $second = $this->createBlueprint('second_blueprint');
        $first->delete();
        $second->delete();

        Livewire::test(ListWhatsAppTemplates::class)
            ->filterTable('trashed', false)
            ->callTableBulkAction('restore', [$first, $second]);

        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $first->id]);
        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $second->id]);
    }

    #[Test]
    public function super_admin_can_bulk_force_delete_trashed_blueprints(): void
    {
        $first = $this->createBlueprint('first_blueprint_to_purge');
        $second = $this->createBlueprint('second_blueprint_to_purge');
        $first->delete();
        $second->delete();

        Livewire::test(ListWhatsAppTemplates::class)
            ->filterTable('trashed', false)
            ->callTableBulkAction('forceDelete', [$first, $second]);

        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $first->id]);
        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $second->id]);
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

<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\SuperAdmin;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Filament\SuperAdmin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Jobs\DeleteProviderTemplateJob;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateBlueprintDeleteLocalOnlyTest extends TestCase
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
            'update_whatsapp_template',
            'delete_whatsapp_template',
            'delete_any_whatsapp_template',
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
    public function row_delete_of_a_default_blueprint_is_local_only(): void
    {
        Queue::fake();

        $blueprint = $this->createBlueprint('blueprint_row_443');

        Livewire::test(ListWhatsAppTemplates::class)
            ->callTableAction('delete', $blueprint)
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $blueprint->id]);
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function bulk_delete_of_default_blueprints_is_local_only(): void
    {
        Queue::fake();

        $first = $this->createBlueprint('blueprint_bulk_a_443');
        $second = $this->createBlueprint('blueprint_bulk_b_443');

        Livewire::test(ListWhatsAppTemplates::class)
            ->callTableBulkAction('delete', [$first, $second])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $first->id]);
        $this->assertSoftDeleted('whatsapp_templates', ['id' => $second->id]);
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function edit_page_delete_of_a_default_blueprint_is_local_only(): void
    {
        Queue::fake();

        $blueprint = $this->createBlueprint('blueprint_edit_443');

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->callAction('delete')
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $blueprint->id]);
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    private function createBlueprint(string $name): WhatsAppTemplate
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => $name,
            'display_name' => ucwords(str_replace('_', ' ', $name)),
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
            'is_active' => true,
        ]);
        $blueprint->meta_template_id = 'meta_' . $name;
        $blueprint->twilio_template_sid = 'HX_' . $name;
        $blueprint->save();

        return $blueprint;
    }
}

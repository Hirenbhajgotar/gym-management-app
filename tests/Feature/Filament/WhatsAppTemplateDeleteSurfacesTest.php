<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Jobs\DeleteProviderTemplateJob;
use App\Models\Gym;
use App\Models\GymSetting;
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

final class WhatsAppTemplateDeleteSurfacesTest extends TestCase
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
            'delete_whatsapp_template',
            'delete_any_whatsapp_template',
            'restore_whatsapp_template',
            'restore_any_whatsapp_template',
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
    public function row_delete_deletes_an_approved_gym_template_with_warning_and_orchestration(): void
    {
        Queue::fake();

        $template = $this->createTemplate('payment_reminders');
        $this->setSetting('payment_reminders', true);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertTableActionVisible('delete', $template)
            ->mountTableAction('delete', $template)
            ->assertSee('permanently deletes the provider template')
            ->assertSee('locked for 30 days')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        Queue::assertPushed(DeleteProviderTemplateJob::class, 1);
    }

    #[Test]
    public function bulk_delete_deletes_approved_gym_templates_consistently_with_warning(): void
    {
        Queue::fake();

        $first = $this->createTemplate('payment_reminders');
        $second = $this->createTemplate('birthday_notifications');
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        Livewire::test(ListWhatsAppTemplates::class)
            ->mountTableBulkAction('delete', [$first, $second])
            ->assertSee('permanently deletes the selected provider templates')
            ->assertSee('locked for 30 days')
            ->callMountedTableBulkAction()
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $first->id]);
        $this->assertSoftDeleted('whatsapp_templates', ['id' => $second->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        $this->assertFalse($this->settingValue('birthday_notifications'));
        Queue::assertPushed(DeleteProviderTemplateJob::class, 2);
    }

    #[Test]
    public function edit_page_delete_deletes_an_approved_gym_template_with_warning(): void
    {
        Queue::fake();

        $template = $this->createTemplate('payment_reminders');
        $this->setSetting('payment_reminders', true);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertActionVisible('delete')
            ->mountAction('delete')
            ->assertSee('permanently deletes the provider template')
            ->assertSee('locked for 30 days')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        Queue::assertPushed(DeleteProviderTemplateJob::class, 1);
    }

    private function createTemplate(string $name): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => $name,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->meta_template_id = 'meta_surface_' . $template->id;
        $template->save();

        return $template;
    }

    private function setSetting(string $key, bool $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $this->gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean'],
        );
    }

    private function settingValue(string $key): bool
    {
        return (bool) GymSetting::query()
            ->where('gym_id', $this->gym->id)
            ->where('key', $key)
            ->firstOrFail()
            ->value;
    }
}

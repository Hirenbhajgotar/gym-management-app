<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateNameCooldownTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-15 10:00:00'));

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
    public function create_form_rejects_a_name_deleted_within_30_days_and_shows_the_available_after_date(): void
    {
        $availableAfter = $this->createDeletedGymTemplate('payment_reminders', now()->subDays(5));

        $component = Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'payment_reminders',
                'display_name' => 'Payment Reminder',
                'body' => 'Hi {{1}}, your payment is due.',
            ])
            ->call('create')
            ->assertHasFormErrors(['name']);

        $this->assertStringContainsString($availableAfter, implode(' ', $component->errors()->all()));
        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'deleted_at' => null,
        ]);
    }

    #[Test]
    public function create_form_reuses_a_name_deleted_more_than_30_days_ago_before_cleanup_runs(): void
    {
        $this->createDeletedGymTemplate('payment_reminders', now()->subDays(31));

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'payment_reminders',
                'display_name' => 'Payment Reminder',
                'body' => 'Hi {{1}}, your payment is due.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'deleted_at' => null,
        ]);
        $this->assertSame(2, WhatsAppTemplate::withTrashed()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'payment_reminders')
            ->count());
    }

    #[Test]
    public function manual_import_blocks_a_name_deleted_within_30_days_and_shows_the_available_after_date(): void
    {
        $this->createBlueprint('payment_reminders');
        $availableAfter = $this->createDeletedGymTemplate('payment_reminders', now()->subDays(5));

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('importDefault', data: [
                'template_names' => ['payment_reminders'],
            ])
            ->assertNotified(
                Notification::make()
                    ->warning()
                    ->title('Template Name Unavailable')
                    ->body("The following template names are locked for 30 days after deletion: payment_reminders (available after {$availableAfter}).")
            );

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'deleted_at' => null,
        ]);
    }

    #[Test]
    public function manual_import_reuses_a_default_name_after_the_30_day_cooldown_before_cleanup_runs(): void
    {
        $this->createBlueprint('payment_reminders');
        $this->createDeletedGymTemplate('payment_reminders', now()->subDays(31));

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('importDefault', data: [
                'template_names' => ['payment_reminders'],
            ])
            ->assertNotified('Templates Imported!');

        $this->assertDatabaseHas('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'deleted_at' => null,
            'status' => WhatsAppTemplateStatusEnum::DRAFT->value,
        ]);
        $this->assertSame(2, WhatsAppTemplate::withTrashed()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'payment_reminders')
            ->count());
    }

    private function createDeletedGymTemplate(string $name, Carbon $deletedAt): string
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => $name,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->delete();
        WhatsAppTemplate::withTrashed()->whereKey($template->id)->update(['deleted_at' => $deletedAt]);

        return $deletedAt->copy()->addDays(30)->toDateString();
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

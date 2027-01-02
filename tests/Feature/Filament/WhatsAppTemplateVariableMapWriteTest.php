<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateVariableMapWriteTest extends TestCase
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
    public function importing_a_default_template_bulk_inserts_canonical_variable_map(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'payment_reminders',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'language' => 'en_US',
            'variable_count' => 1,
            'variables' => [['name' => 'member_name', 'format' => 'text', 'example' => 'Jane']],
            'variable_placeholder' => [
                '1' => ['placeholder' => 'Member Name', 'example' => 'Jane'],
            ],
            'status' => 'approved',
            'is_active' => true,
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        // Simulate a legacy blueprint stored as a numeric-key map at the raw layer.
        DB::table('whatsapp_templates')
            ->where('id', $blueprint->id)
            ->update([
                'variable_placeholder' => json_encode([
                    '1' => ['placeholder' => 'Member Name', 'example' => 'Jane'],
                ]),
            ]);

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('importDefault', data: [
                'template_names' => ['payment_reminders'],
            ])
            ->assertHasNoActionErrors();

        $raw = DB::table('whatsapp_templates')
            ->where('gym_id', $this->gym->id)
            ->where('name', 'payment_reminders')
            ->value('variable_placeholder');

        $this->assertIsString($raw);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('header', $decoded);
        $this->assertArrayHasKey('body', $decoded);
        $this->assertCount(2, $decoded);
        $this->assertSame([], $decoded['header']);
        $this->assertEquals([
            1 => ['placeholder' => 'Member Name', 'example' => 'Jane'],
        ], $decoded['body']);
    }

    #[Test]
    public function creating_from_a_legacy_stored_blueprint_writes_canonical_variable_map(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'payment_reminders',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'language' => 'en_US',
            'variable_count' => 1,
            'variables' => [['name' => 'member_name', 'format' => 'text', 'example' => 'Jane']],
            'variable_placeholder' => [
                '1' => ['placeholder' => 'Member Name', 'example' => 'Jane'],
            ],
            'status' => 'approved',
            'is_active' => true,
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        DB::table('whatsapp_templates')
            ->where('id', $blueprint->id)
            ->update([
                'variable_placeholder' => json_encode([
                    '1' => ['placeholder' => 'Member Name', 'example' => 'Jane'],
                ]),
            ]);

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                '_default_template' => 'payment_reminders',
                'name' => 'payment_reminders',
                'display_name' => 'Payment Reminder',
                'body' => 'Hi {{1}}, your payment is due.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $raw = DB::table('whatsapp_templates')
            ->where('gym_id', $this->gym->id)
            ->where('name', 'payment_reminders')
            ->value('variable_placeholder');

        $this->assertIsString($raw);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('header', $decoded);
        $this->assertArrayHasKey('body', $decoded);
        $this->assertCount(2, $decoded);
        $this->assertSame([], $decoded['header']);
        $this->assertEquals([
            1 => [
                'variable' => '{{1}}',
                'source' => 'member.name',
                'placeholder' => 'Member Name',
                'example' => 'Jane',
                'type' => 'text',
                'name' => 'member_name',
            ],
        ], $decoded['body']);
    }
}

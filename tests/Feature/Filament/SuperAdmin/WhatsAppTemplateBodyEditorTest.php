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
use Filament\Forms\Components\RichEditor;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateBodyEditorTest extends TestCase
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
    public function super_admin_body_editor_exposes_only_bold_italic_and_strikethrough_toolbar_buttons(): void
    {
        $component = Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('body');

        /** @var RichEditor $field */
        $field = $component->instance()->form->getFlatFields(withHidden: true)['body'];

        $this->assertInstanceOf(RichEditor::class, $field);
        $this->assertSame(['bold', 'italic', 'strike'], $field->getToolbarButtons());
    }

    #[Test]
    public function super_admin_can_save_formatted_body_as_markers_and_reopen_it_as_html(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'blueprint_rich_body',
                'display_name' => 'Blueprint Rich Body',
                'body' => '<p>Hi <strong>John</strong>,</p><p><em>Remember</em> your <del>payment</del> today! 😊</p>',
                'category' => 'utility',
                'status' => 'approved',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $blueprint = WhatsAppTemplate::query()
            ->whereNull('gym_id')
            ->where('name', 'blueprint_rich_body')
            ->firstOrFail();

        $this->assertTrue($blueprint->is_default);
        $this->assertSame(
            "Hi *John*,\n_Remember_ your ~payment~ today! 😊",
            $blueprint->body,
        );
        $this->assertStringNotContainsString('<', (string) $blueprint->body);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->assertFormSet([
                'body' => '<p>Hi <strong>John</strong>,</p><p><em>Remember</em> your <del>payment</del> today! 😊</p>',
            ]);
    }

    #[Test]
    public function super_admin_body_counter_measures_stored_markers_not_editor_html(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'blueprint_counter_body',
                'display_name' => 'Blueprint Counter Body',
                'body' => '<p>Hi <strong>John</strong>, pay {{1}}</p>',
                'category' => 'utility',
                'status' => 'approved',
            ])
            ->assertSeeHtml('Characters: <strong>20/' . TemplateContentValidator::BODY_MAX_LENGTH . '</strong>')
            ->assertSeeHtml('Variables detected: <strong>1</strong>');
    }

    #[Test]
    public function super_admin_body_over_1024_markers_is_rejected(): void
    {
        $html = '<p>Hi <strong>' . str_repeat('a', 1020) . '</strong></p>';

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'blueprint_over_limit_body',
                'display_name' => 'Blueprint Over Limit Body',
                'body' => $html,
                'category' => 'utility',
                'status' => 'approved',
            ])
            ->call('create')
            ->assertHasFormErrors(['body' => TemplateContentValidator::BODY_TOO_LONG_MESSAGE]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => null,
            'name' => 'blueprint_over_limit_body',
        ]);
    }

    /**
     * @return array<string, array{html: string, message: string}>
     */
    public static function edgeVariableBodies(): array
    {
        return [
            'starts with variable' => [
                'html' => '<p>{{1}} Hi there</p>',
                'message' => TemplateContentValidator::BODY_STARTS_WITH_VARIABLE_MESSAGE,
            ],
            'ends with variable' => [
                'html' => '<p>Hi there {{1}}</p>',
                'message' => TemplateContentValidator::BODY_ENDS_WITH_VARIABLE_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('edgeVariableBodies')]
    public function super_admin_body_cannot_start_or_end_with_a_variable(string $html, string $message): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'blueprint_edge_variable_body',
                'display_name' => 'Blueprint Edge Variable Body',
                'body' => $html,
                'category' => 'utility',
                'status' => 'approved',
            ])
            ->call('create')
            ->assertHasFormErrors(['body' => $message]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => null,
            'name' => 'blueprint_edge_variable_body',
        ]);
    }

    #[Test]
    public function super_admin_can_edit_a_legacy_plain_body_without_storing_html(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_legacy_body',
            'display_name' => 'Blueprint Legacy Body',
            'body' => 'Legacy blueprint body {{1}}.',
            'category' => 'utility',
            'language' => 'en_US',
            'variables' => [],
            'variable_count' => 0,
            'variable_placeholder' => [],
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->assertFormSet([
                'body' => '<p>Legacy blueprint body {{1}}.</p>',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Legacy blueprint body {{1}}.', $blueprint->fresh()?->body);
    }
}

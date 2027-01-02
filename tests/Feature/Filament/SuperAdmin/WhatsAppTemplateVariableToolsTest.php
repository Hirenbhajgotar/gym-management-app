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
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateVariableToolsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdmin = User::factory()->create();
        $role = Role::findOrCreate(DefaultRole::SUPER_ADMIN->value, 'web');
        $superAdmin->assignRole($role);

        $permissionIds = [];

        foreach ([
            'view_any_whatsapp_template',
            'view_whatsapp_template',
            'create_whatsapp_template',
            'update_whatsapp_template',
        ] as $name) {
            $permissionIds[] = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }

        $role->permissions()->syncWithoutDetaching($permissionIds);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));
    }

    #[Test]
    public function deleting_a_middle_blueprint_body_variable_densely_renumbers_tokens_and_rekeys_samples(): void
    {
        $blueprint = $this->createBlueprint([
            'body' => 'Hi {{1}}, visit {{2}} on {{3}}.',
            'variable_count' => 3,
            'variable_placeholder' => [
                'header' => [],
                'body' => [
                    1 => [
                        'variable' => '{{1}}',
                        'source' => 'member.name',
                        'placeholder' => 'Member Name',
                        'example' => 'John Doe',
                        'type' => 'text',
                        'name' => 'member_name',
                    ],
                    2 => [
                        'variable' => '{{2}}',
                        'source' => 'gym.name',
                        'placeholder' => 'Gym Name',
                        'example' => 'FitZone Gym',
                        'type' => 'text',
                        'name' => 'gym_name',
                    ],
                    3 => [
                        'variable' => '{{3}}',
                        'source' => 'custom',
                        'placeholder' => 'Visit Day',
                        'example' => 'Friday',
                        'type' => 'text',
                        'name' => 'visit_day',
                    ],
                ],
            ],
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->fillForm([
                'body' => '<p>Hi {{1}}, visit on {{3}}.</p>',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $blueprint->refresh();

        $this->assertSame('Hi {{1}}, visit on {{2}}.', $blueprint->body);

        $bodyMap = $blueprint->getVariablePlaceholders();
        $this->assertSame([1, 2], array_keys($bodyMap));
        $this->assertSame('{{2}}', $bodyMap[2]['variable']);
        $this->assertSame('custom', $bodyMap[2]['source']);
        $this->assertSame('Visit Day', $bodyMap[2]['placeholder']);
        $this->assertSame('Friday', $bodyMap[2]['example']);
        $this->assertSame('Hi John Doe, visit on Friday.', $blueprint->formatted_body);
    }

    #[Test]
    public function blueprint_header_and_body_add_variable_buttons_use_independent_maps(): void
    {
        $blueprint = $this->createBlueprint([
            'header_type' => 'text',
            'header_text' => 'News for ',
            'body' => 'Hello {{1}}, welcome to {{2}}!  Bye.',
            'variable_count' => 2,
            'variable_placeholder' => [
                'header' => [],
                'body' => [
                    1 => [
                        'variable' => '{{1}}',
                        'source' => 'member.name',
                        'placeholder' => 'Member Name',
                        'example' => 'John Doe',
                        'type' => 'text',
                        'name' => 'member_name',
                    ],
                    2 => [
                        'variable' => '{{2}}',
                        'source' => 'gym.name',
                        'placeholder' => 'Gym Name',
                        'example' => 'FitZone Gym',
                        'type' => 'text',
                        'name' => 'gym_name',
                    ],
                ],
            ],
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $blueprint->getRouteKey()])
            ->call('insertNextTemplateVariable', 'header')
            ->assertFormSet(['header_text' => 'News for {{1}}'])
            ->call('insertNextTemplateVariable', 'body', 31)
            ->assertFormSet(['body' => '<p>Hello {{1}}, welcome to {{2}}! {{3}} Bye.</p>'])
            ->call('save')
            ->assertHasNoFormErrors();

        $blueprint->refresh();

        $this->assertSame('News for {{1}}', $blueprint->header_text);
        $this->assertSame('Hello {{1}}, welcome to {{2}}! {{3}} Bye.', $blueprint->body);
        $this->assertSame([1], array_keys($blueprint->getHeaderPlaceholders()));
        $this->assertSame([1, 2, 3], array_keys($blueprint->getVariablePlaceholders()));
    }

    #[Test]
    public function super_admin_body_editor_renders_emoji_picker_and_add_variable_controls(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertSeeHtml('data-wa-tools-target="body"')
            ->assertSeeHtml('data-wa-template-body-editor="true"')
            ->assertSeeHtml('data-wa-emoji-picker')
            ->assertSeeHtml('data-wa-add-variable')
            ->assertSeeHtml('data-wa-emoji="💪"');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createBlueprint(array $attributes = []): WhatsAppTemplate
    {
        $blueprint = WhatsAppTemplate::factory()->create(array_merge([
            'gym_id' => null,
            'name' => 'blueprint_variables',
            'display_name' => 'Blueprint Variables',
            'body' => 'Hello {{1}}.',
            'category' => 'utility',
            'language' => 'en_US',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ], $attributes));

        $blueprint->is_default = true;
        $blueprint->save();

        return $blueprint;
    }
}

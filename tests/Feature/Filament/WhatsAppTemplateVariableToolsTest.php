<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Models\Gym;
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

    private Gym $gym;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $this->owner = User::factory()->create();
        $this->gym->users()->attach($this->owner->id, ['role' => DefaultRole::GYM_OWNER->value]);

        setPermissionsTeamId($this->gym->id);
        $role = Role::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $this->owner->assignRole($role);
        $this->syncPermissions($role, [
            'view_any_whatsapp_template',
            'view_whatsapp_template',
            'create_whatsapp_template',
            'update_whatsapp_template',
        ]);

        $this->actingAs($this->owner);
        Filament::setTenant($this->gym);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    #[Test]
    public function deleting_a_middle_body_variable_densely_renumbers_tokens_and_rekeys_the_mapping(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'body' => 'Hi {{1}}, your {{2}} plan at {{3}} ends soon.',
            'variable_count' => 3,
            'variables' => [
                ['name' => 'member_name', 'format' => 'text', 'example' => 'John Doe'],
                ['name' => 'plan_name', 'format' => 'text', 'example' => 'Premium Plan'],
                ['name' => 'membership_end', 'format' => 'text', 'example' => '2027-03-15'],
            ],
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
                        'source' => 'plan.name',
                        'placeholder' => 'Plan Name',
                        'example' => 'Premium Plan',
                        'type' => 'text',
                        'name' => 'plan_name',
                    ],
                    3 => [
                        'variable' => '{{3}}',
                        'source' => 'member.membership_end',
                        'placeholder' => 'Membership End',
                        'example' => '2027-03-15',
                        'type' => 'text',
                        'name' => 'membership_end',
                    ],
                ],
            ],
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'body' => '<p>Hi {{1}}, your plan at {{3}} ends soon.</p>',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Hi {{1}}, your plan at {{2}} ends soon.', $template->body);

        $bodyMap = $template->getVariablePlaceholders();
        $this->assertSame([1, 2], array_keys($bodyMap));
        $this->assertSame('member.name', $bodyMap[1]['source']);
        $this->assertSame('John Doe', $bodyMap[1]['example']);
        $this->assertSame('{{2}}', $bodyMap[2]['variable']);
        $this->assertSame('member.membership_end', $bodyMap[2]['source']);
        $this->assertSame('2027-03-15', $bodyMap[2]['example']);
        $this->assertSame('Membership End', $bodyMap[2]['placeholder']);
        $this->assertArrayNotHasKey(3, $bodyMap);

        $this->assertSame('Hi John Doe, your plan at 2027-03-15 ends soon.', $template->formatted_body);
        $this->assertSame(['member_name', 'membership_end'], array_column($template->variables, 'name'));
        $this->assertSame(['John Doe', '2027-03-15'], array_column($template->variables, 'example'));

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertSee('Hi John Doe, your plan at 2027-03-15 ends soon.')
            ->assertDontSee('Premium Plan');
    }

    #[Test]
    public function deleting_the_header_variable_clears_only_the_header_map(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'header_type' => 'text',
            'header_text' => 'Reminder for {{1}}',
            'body' => 'Hi {{1}}, pay {{2}} now.',
            'variable_count' => 2,
            'variable_placeholder' => [
                'header' => [
                    1 => [
                        'variable' => '{{1}}',
                        'source' => 'member.name',
                        'placeholder' => 'Member Name',
                        'example' => 'John Doe',
                        'type' => 'text',
                        'name' => 'member_name',
                    ],
                ],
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

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'header_text' => 'Reminder for ',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Reminder for ', $template->header_text);
        $this->assertSame([], $template->getHeaderPlaceholders());
        $this->assertSame([1, 2], array_keys($template->getVariablePlaceholders()));
        $this->assertSame('FitZone Gym', $template->getVariablePlaceholders()[2]['example']);
        $this->assertSame('Hi John Doe, pay FitZone Gym now.', $template->formatted_body);
    }

    #[Test]
    public function header_add_variable_inserts_its_own_first_token_independently_of_the_body_map(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'header_type' => 'text',
            'header_text' => 'Reminder for ',
            'body' => 'Hi {{1}}, pay {{2}} now ',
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

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->call('insertNextTemplateVariable', 'header')
            ->assertFormSet([
                'header_text' => 'Reminder for {{1}}',
                'body' => '<p>Hi {{1}}, pay {{2}} now </p>',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Reminder for {{1}}', $template->header_text);
        $this->assertSame('Hi {{1}}, pay {{2}} now ', $template->body);
        $this->assertSame([1], array_keys($template->getHeaderPlaceholders()));
        $this->assertSame('{{1}}', $template->getHeaderPlaceholders()[1]['variable']);
        $this->assertSame([1, 2], array_keys($template->getVariablePlaceholders()));
    }

    #[Test]
    public function body_add_variable_inserts_the_next_number_in_the_body_map_and_leaves_the_header_alone(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'header_type' => 'text',
            'header_text' => 'Reminder for {{1}}',
            'body' => 'Hi {{1}}, pay {{2}}  now.',
            'variable_count' => 2,
            'variable_placeholder' => [
                'header' => [
                    1 => [
                        'variable' => '{{1}}',
                        'source' => 'member.name',
                        'placeholder' => 'Member Name',
                        'example' => 'John Doe',
                        'type' => 'text',
                        'name' => 'member_name',
                    ],
                ],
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

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->call('insertNextTemplateVariable', 'body', 20)
            ->assertFormSet([
                'header_text' => 'Reminder for {{1}}',
                'body' => '<p>Hi {{1}}, pay {{2}} {{3}} now.</p>',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Hi {{1}}, pay {{2}} {{3}} now.', $template->body);
        $this->assertSame('Reminder for {{1}}', $template->header_text);
        $this->assertSame([1], array_keys($template->getHeaderPlaceholders()));
        $this->assertSame([1, 2, 3], array_keys($template->getVariablePlaceholders()));
        $this->assertSame('{{3}}', $template->getVariablePlaceholders()[3]['variable']);
        $this->assertSame(3, $template->variable_count);
    }

    #[Test]
    public function body_add_variable_inserts_first_token_when_the_body_map_is_empty(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'body' => 'Hello  there.',
            'variable_count' => 0,
            'variable_placeholder' => [
                'header' => [],
                'body' => [],
            ],
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->call('insertNextTemplateVariable', 'body', 6)
            ->assertFormSet([
                'body' => '<p>Hello {{1}} there.</p>',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Hello {{1}} there.', $template->body);
        $this->assertSame([1], array_keys($template->getVariablePlaceholders()));
        $this->assertSame('{{1}}', $template->getVariablePlaceholders()[1]['variable']);
    }

    #[Test]
    public function editor_renders_emoji_picker_and_add_variable_controls_for_header_and_body(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertSeeHtml('data-wa-tools-target="body"')
            ->assertSeeHtml('data-wa-template-body-editor="true"')
            ->assertSeeHtml('data-wa-emoji-picker')
            ->assertSeeHtml('data-wa-add-variable')
            ->assertSeeHtml('data-wa-emoji="💪"')
            ->fillForm(['header_type' => 'text'])
            ->assertSeeHtml('data-wa-tools-target="header"')
            ->assertSeeHtml('data-wa-template-header-input="true"');
    }

    #[Test]
    public function locked_templates_do_not_render_the_insertion_controls(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, [
            'body' => 'Hi {{1}}, your payment is due.',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertDontSeeHtml('data-wa-add-variable')
            ->assertDontSeeHtml('data-wa-emoji-picker');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTemplate(WhatsAppTemplateStatusEnum $status, array $attributes = []): WhatsAppTemplate
    {
        return WhatsAppTemplate::factory()->create(array_merge([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'language' => 'en_US',
            'is_default' => false,
            'status' => $status,
        ], $attributes));
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function syncPermissions(Role $role, array $permissions): void
    {
        $ids = [];

        foreach ($permissions as $name) {
            $ids[] = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }

        $role->permissions()->syncWithoutDetaching($ids);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

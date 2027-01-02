<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppTemplateEditabilityTest extends TestCase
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
        foreach (['view_any_whatsapp_template', 'view_whatsapp_template', 'update_whatsapp_template'] as $name) {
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
    public function draft_templates_are_editable_except_for_their_name(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsEnabled('body')
            ->assertFormFieldIsEnabled('display_name')
            ->assertFormFieldIsEnabled('category')
            ->assertDontSeeHtml('template-content-read-only-hint')
            ->assertDontSeeHtml('Meta Rejection Reason')
            ->assertActionHidden('resubmit');
    }

    #[Test]
    public function rejected_templates_keep_their_rejection_banner_and_resubmit_action_after_editing(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, [
            'rejection_reason' => 'Promotional language is not allowed in utility templates.',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsEnabled('body')
            ->assertFormFieldIsEnabled('display_name')
            ->assertFormFieldIsEnabled('category')
            ->assertSeeHtml('Meta Rejection Reason')
            ->assertSeeHtml('Promotional language is not allowed in utility templates.')
            ->assertDontSeeHtml('template-content-read-only-hint')
            ->assertActionVisible('resubmit')
            ->fillForm([
                'display_name' => 'Updated Payment Reminder',
                'body' => 'Hi {{1}}, your payment is now overdue.',
                'category' => 'marketing',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame('payment_reminder', $template->name);
        $this->assertSame('Updated Payment Reminder', $template->display_name);
        $this->assertSame('Hi {{1}}, your payment is now overdue.', $template->body);
        $this->assertSame('marketing', $template->category->value);
        $this->assertSame(WhatsAppTemplateStatusEnum::REJECTED, $template->status);
        $this->assertSame(
            'Promotional language is not allowed in utility templates.',
            $template->rejection_reason
        );

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertSeeHtml('Meta Rejection Reason')
            ->assertSeeHtml('Promotional language is not allowed in utility templates.')
            ->assertActionVisible('resubmit');
    }

    /**
     * @return array<string, array{status: WhatsAppTemplateStatusEnum}>
     */
    public static function lockedStatuses(): array
    {
        return [
            'pending' => ['status' => WhatsAppTemplateStatusEnum::PENDING],
            'in review' => ['status' => WhatsAppTemplateStatusEnum::IN_REVIEW],
            'disabled' => ['status' => WhatsAppTemplateStatusEnum::DISABLED],
            'unsubmitted' => ['status' => WhatsAppTemplateStatusEnum::UNSUBMITTED],
        ];
    }

    #[Test]
    #[DataProvider('lockedStatuses')]
    public function locked_templates_show_read_only_content_with_an_explanation(WhatsAppTemplateStatusEnum $status): void
    {
        $template = $this->createTemplate($status);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsDisabled('body')
            ->assertFormFieldIsReadOnly('display_name')
            ->assertFormFieldIsDisabled('category')
            ->assertSeeHtml('template-content-read-only-hint')
            ->assertSeeHtml('wa-template-readonly-hint')
            ->assertSeeHtml('Only Draft and Rejected templates can be edited, plus Approved Meta templates for re-approval')
            ->assertDontSeeHtml('template-meta-reapproval-hint');
    }

    /**
     * @return array<string, array{status: WhatsAppTemplateStatusEnum}>
     */
    public static function nameRejectionStatuses(): array
    {
        return [
            'draft' => ['status' => WhatsAppTemplateStatusEnum::DRAFT],
            'approved' => ['status' => WhatsAppTemplateStatusEnum::APPROVED],
        ];
    }

    #[Test]
    #[DataProvider('nameRejectionStatuses')]
    public function renamed_gym_templates_are_rejected_by_form_validation(WhatsAppTemplateStatusEnum $status): void
    {
        $template = $this->createTemplate($status);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm(['name' => 'renamed_template'])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame('payment_reminder', $template->fresh()->name);
    }

    #[Test]
    public function locked_content_is_not_saved_even_when_the_form_state_is_tampered_with(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, [
            'variable_placeholder' => [
                '1' => [
                    'variable' => '{{1}}',
                    'source' => 'member.name',
                    'placeholder' => 'Member Name',
                    'example' => 'John Doe',
                    'type' => 'text',
                    'name' => 'member_name',
                ],
            ],
            'variables' => [
                ['name' => 'member_name', 'format' => 'text', 'example' => 'John Doe'],
            ],
            'variable_count' => 1,
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'body' => 'Hi {{1}} {{2}}, tampered body.',
                'display_name' => 'Tampered Display Name',
                'category' => 'marketing',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame('Hi {{1}}, original body.', $template->body);
        $this->assertSame('Payment Reminder', $template->display_name);
        $this->assertSame('utility', $template->category->value);
        $this->assertEquals(
            [
                'header' => [],
                'body' => [
                    '1' => [
                        'variable' => '{{1}}',
                        'source' => 'member.name',
                        'placeholder' => 'Member Name',
                        'example' => 'John Doe',
                        'type' => 'text',
                        'name' => 'member_name',
                    ],
                ],
            ],
            $template->variable_placeholder
        );
        $this->assertEquals(
            [['name' => 'member_name', 'format' => 'text', 'example' => 'John Doe']],
            $template->variables
        );
        $this->assertSame(1, $template->variable_count);
        $this->assertSame(WhatsAppTemplateStatusEnum::PENDING, $template->status);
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
            'body' => 'Hi {{1}}, original body.',
            'category' => 'utility',
            'is_default' => false,
            'status' => $status,
        ], $attributes));
    }
}

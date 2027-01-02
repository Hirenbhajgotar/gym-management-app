<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use App\Services\WhatsApp\TemplateContentValidator;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateFooterAuthoringTest extends TestCase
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
    public function create_form_shows_the_footer_field_with_authoring_guidance(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('footer')
            ->assertSee('Up to 60 characters')
            ->assertSee('variables are not allowed');
    }

    #[Test]
    public function admin_can_create_a_template_with_a_static_footer(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'footer_reminder',
                'display_name' => 'Footer Reminder',
                'body' => 'Hi {{1}}, your payment is due.',
                'category' => 'utility',
                'footer' => 'Reply STOP to opt out',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'footer_reminder')
            ->firstOrFail();

        $this->assertSame('Reply STOP to opt out', $template->footer);
    }

    #[Test]
    public function admin_can_create_a_template_without_a_footer(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'no_footer_reminder',
                'display_name' => 'No Footer Reminder',
                'body' => 'Plain body text.',
                'category' => 'utility',
                'footer' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'no_footer_reminder')
            ->firstOrFail();

        $this->assertNull($template->footer);
    }

    #[Test]
    public function admin_can_create_from_a_default_template_and_copy_its_footer(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_with_footer',
            'display_name' => 'Blueprint With Footer',
            'body' => 'Hi {{1}}, welcome.',
            'category' => 'utility',
            'footer' => 'Managed by FitZone • Reply STOP',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);
        $blueprint->is_default = true;
        $blueprint->save();

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm(['_default_template' => $blueprint->name])
            ->assertFormSet(['footer' => 'Managed by FitZone • Reply STOP'])
            ->call('create')
            ->assertHasNoFormErrors();

        $gymTemplate = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', $blueprint->name)
            ->firstOrFail();

        $this->assertSame('Managed by FitZone • Reply STOP', $gymTemplate->footer);
    }

    /**
     * @param  array<int, WhatsAppTemplateStatusEnum>  $statuses
     */
    #[Test]
    #[DataProvider('editableStatuses')]
    public function draft_and_rejected_templates_can_save_and_edit_the_footer(array $statuses): void
    {
        $template = $this->createTemplate($statuses[0]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsEnabled('footer')
            ->fillForm(['footer' => 'Questions? Contact support'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Questions? Contact support', $template->fresh()?->footer);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm(['footer' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($template->fresh()?->footer);
    }

    /**
     * @return array<string, array{statuses: array<int, WhatsAppTemplateStatusEnum>}>
     */
    public static function editableStatuses(): array
    {
        return [
            'draft' => ['statuses' => [WhatsAppTemplateStatusEnum::DRAFT]],
            'rejected' => ['statuses' => [WhatsAppTemplateStatusEnum::REJECTED]],
        ];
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
    public function locked_statuses_show_the_footer_read_only_and_ignore_tampered_values(WhatsAppTemplateStatusEnum $status): void
    {
        $template = $this->createTemplate($status, ['footer' => 'Locked footer']);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsReadOnly('footer')
            ->fillForm(['footer' => 'Tampered footer'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Locked footer', $template->fresh()?->footer);
    }

    /**
     * @return array<string, array{footer: string, message: string}>
     */
    public static function invalidMetaFooters(): array
    {
        return [
            'over 60 characters' => [
                'footer' => str_repeat('a', 61),
                'message' => TemplateContentValidator::FOOTER_TOO_LONG_MESSAGE,
            ],
            'positional variable' => [
                'footer' => 'Reply to {{1}}',
                'message' => TemplateContentValidator::FOOTER_VARIABLES_MESSAGE,
            ],
            'named variable' => [
                'footer' => 'Hi {{member_name}}',
                'message' => TemplateContentValidator::FOOTER_VARIABLES_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidMetaFooters')]
    public function admin_footer_validation_rejects_invalid_input(string $footer, string $message): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'invalid_footer',
                'display_name' => 'Invalid Footer',
                'body' => 'Body text',
                'category' => 'utility',
                'footer' => $footer,
            ])
            ->call('create')
            ->assertHasFormErrors(['footer' => $message]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'invalid_footer',
        ]);
    }

    #[Test]
    public function edit_form_rejects_an_invalid_footer_and_keeps_the_previous_value(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['footer' => 'Keep this footer']);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm(['footer' => 'Reply to {{1}}'])
            ->call('save')
            ->assertHasFormErrors(['footer' => TemplateContentValidator::FOOTER_VARIABLES_MESSAGE]);

        $this->assertSame('Keep this footer', $template->fresh()?->footer);
    }

    #[Test]
    public function twilio_gyms_explain_footer_restrictions_and_reject_newlines_and_emojis(): void
    {
        $this->configureTwilioProvider();

        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertSee(TemplateContentValidator::FOOTER_TWILIO_NEWLINES_MESSAGE);

        foreach ([
            "Reply STOP\nto opt out" => TemplateContentValidator::FOOTER_TWILIO_NEWLINES_MESSAGE,
            'Thanks 😊' => TemplateContentValidator::FOOTER_TWILIO_EMOJI_MESSAGE,
        ] as $footer => $message) {
            Livewire::test(CreateWhatsAppTemplate::class)
                ->fillForm([
                    'name' => 'twilio_footer',
                    'display_name' => 'Twilio Footer',
                    'body' => 'Body text',
                    'category' => 'utility',
                    'footer' => $footer,
                ])
                ->call('create')
                ->assertHasFormErrors(['footer' => $message]);
        }

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'twilio_footer',
        ]);
    }

    #[Test]
    public function twilio_gyms_accept_a_single_line_plain_text_footer(): void
    {
        $this->configureTwilioProvider();

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'twilio_plain_footer',
                'display_name' => 'Twilio Plain Footer',
                'body' => 'Body text',
                'category' => 'utility',
                'footer' => '© 2027 FitZone • Reply STOP to opt out',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'twilio_plain_footer')
            ->firstOrFail();

        $this->assertSame('© 2027 FitZone • Reply STOP to opt out', $template->footer);
    }

    #[Test]
    public function manager_can_view_templates_but_cannot_create_or_edit_footer_content(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT);

        $manager = User::factory()->create();
        $this->gym->users()->attach($manager->id, ['role' => DefaultRole::MANAGER->value]);
        setPermissionsTeamId($this->gym->id);
        $role = Role::findOrCreate(DefaultRole::MANAGER->value, 'web');
        $manager->assignRole($role);
        $this->syncPermissions($role, [
            'view_any_whatsapp_template',
            'view_whatsapp_template',
            'reorder_whatsapp_template',
        ]);

        $this->actingAs($manager);

        $this->assertTrue(WhatsAppTemplateResource::canView($template));
        $this->assertFalse(WhatsAppTemplateResource::canCreate());
        $this->assertFalse(WhatsAppTemplateResource::canEdit($template));

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$template])
            ->assertTableActionHidden('edit', $template);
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
            'is_default' => false,
            'status' => $status,
            'footer' => null,
        ], $attributes));
    }

    private function configureTwilioProvider(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function syncPermissions(Role $role, array $permissions): void
    {
        $ids = [];

        foreach ($permissions as $name) {
            $ids[] = SpatiePermission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }

        $role->permissions()->syncWithoutDetaching($ids);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

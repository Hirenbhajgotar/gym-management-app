<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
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
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateHeaderAuthoringTest extends TestCase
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
    public function create_form_shows_header_modality_and_reveals_header_text_for_text_modality(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('header_type')
            ->assertFormFieldExists('header_text')
            ->assertFormFieldIsHidden('header_text')
            ->fillForm(['header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value])
            ->assertFormFieldIsVisible('header_text');
    }

    #[Test]
    public function admin_can_create_a_template_with_a_text_header_and_variable(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'header_reminder',
                'display_name' => 'Header Reminder',
                'body' => 'Hi {{1}}, your payment is due.',
                'category' => 'utility',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Reminder for {{1}}',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'header_reminder')
            ->firstOrFail();

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->header_type);
        $this->assertSame('Reminder for {{1}}', $template->header_text);
        $this->assertArrayHasKey(1, $template->getHeaderPlaceholders());
        $this->assertSame('{{1}}', $template->getHeaderPlaceholders()[1]['variable']);

        $raw = DB::table('whatsapp_templates')->where('id', $template->id)->value('header_type');
        $this->assertSame('text', $raw);
    }

    #[Test]
    public function admin_can_create_a_template_with_no_header_and_header_text_is_null(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'plain_template',
                'display_name' => 'Plain Template',
                'body' => 'Plain body text.',
                'category' => 'utility',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE->value,
                'header_text' => 'Stale hidden value',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'plain_template')
            ->firstOrFail();

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::NONE, $template->header_type);
        $this->assertNull($template->header_text);
        $this->assertSame([], $template->getHeaderPlaceholders());
    }

    #[Test]
    public function admin_can_edit_a_header_and_changing_modality_clears_stale_header_text(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsEnabled('header_type')
            ->assertFormFieldIsEnabled('header_text')
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Updated header {{1}}',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->header_type);
        $this->assertSame('Updated header {{1}}', $template->header_text);
        $this->assertArrayHasKey(1, $template->getHeaderPlaceholders());

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $template->header_type);
        $this->assertNull($template->header_text);
        $this->assertSame([], $template->getHeaderPlaceholders());
    }

    /**
     * @return array<string, array{headerType: string, headerText: ?string, errorField: string}>
     */
    public static function invalidHeaderInputs(): array
    {
        return [
            'over 60 characters' => [
                'headerType' => 'text',
                'headerText' => str_repeat('a', 61),
                'errorField' => 'header_text',
            ],
            'more than one variable' => [
                'headerType' => 'text',
                'headerText' => 'Hello {{1}} {{2}}',
                'errorField' => 'header_text',
            ],
            'wrong variable number' => [
                'headerType' => 'text',
                'headerText' => 'Hello {{2}}',
                'errorField' => 'header_text',
            ],
            'markdown special characters on Meta' => [
                'headerType' => 'text',
                'headerText' => '*Bold* header',
                'errorField' => 'header_text',
            ],
            'missing header text for text modality' => [
                'headerType' => 'text',
                'headerText' => '',
                'errorField' => 'header_text',
            ],
            'invalid header modality' => [
                'headerType' => 'video',
                'headerText' => null,
                'errorField' => 'header_type',
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidHeaderInputs')]
    public function admin_header_validation_rejects_invalid_input(string $headerType, ?string $headerText, string $errorField): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'invalid_header',
                'display_name' => 'Invalid Header',
                'body' => 'Body text',
                'category' => 'utility',
                'header_type' => $headerType,
                'header_text' => $headerText,
            ])
            ->call('create')
            ->assertHasFormErrors([$errorField]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'invalid_header',
        ]);
    }

    #[Test]
    public function twilio_provisioned_gyms_disable_the_text_header_option_with_an_explanation(): void
    {
        $this->configureTwilioProvider();

        $component = Livewire::test(CreateWhatsAppTemplate::class)
            ->assertSee(TemplateContentValidator::TWILIO_TEXT_HEADER_MESSAGE);

        /** @var Select $field */
        $field = $component->instance()->form->getFlatFields(withHidden: true)['header_type'];

        $this->assertTrue($field->isOptionDisabled(WhatsAppTemplateHeaderTypeEnum::TEXT->value, 'Text'));
        $this->assertFalse($field->isOptionDisabled(WhatsAppTemplateHeaderTypeEnum::NONE->value, 'None'));
        $this->assertFalse($field->isOptionDisabled(WhatsAppTemplateHeaderTypeEnum::IMAGE->value, 'Image'));
        $this->assertFalse($field->isOptionDisabled(WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value, 'Document'));
    }

    #[Test]
    public function twilio_provisioned_gyms_reject_a_tampered_text_header_submission(): void
    {
        $this->configureTwilioProvider();

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'twilio_text_header',
                'display_name' => 'Twilio Text Header',
                'body' => 'Body text',
                'category' => 'utility',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Hello',
            ])
            ->call('create')
            ->assertHasFormErrors(['header_type']);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'twilio_text_header',
        ]);
    }

    #[Test]
    public function locked_templates_show_header_fields_read_only_and_ignore_tampered_values(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Locked header {{1}}',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('header_type')
            ->assertFormFieldIsReadOnly('header_text')
            ->fillForm([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'header_text' => 'Tampered header',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->header_type);
        $this->assertSame('Locked header {{1}}', $template->header_text);
    }

    #[Test]
    public function manager_can_view_templates_but_cannot_create_or_edit_header_content(): void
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

        $this->assertTrue(WhatsAppTemplateResource::canAccess());
        $this->assertTrue(WhatsAppTemplateResource::canViewAny());
        $this->assertTrue(WhatsAppTemplateResource::canView($template));
        $this->assertFalse(WhatsAppTemplateResource::canCreate());
        $this->assertFalse(WhatsAppTemplateResource::canEdit($template));

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$template])
            ->assertTableActionHidden('edit', $template);
    }

    #[Test]
    public function user_without_update_permission_cannot_edit_a_template_header(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT);

        $role = Role::findByName(DefaultRole::GYM_OWNER->value, 'web');
        $permission = SpatiePermission::query()->where('name', 'update_whatsapp_template')->firstOrFail();
        $role->permissions()->detach($permission->id);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->owner->refresh());

        $this->assertFalse(WhatsAppTemplateResource::canEdit($template));
        $this->assertTrue(WhatsAppTemplateResource::canView($template));
    }

    #[Test]
    public function user_without_create_permission_cannot_create_a_template_with_a_header(): void
    {
        $role = Role::findByName(DefaultRole::GYM_OWNER->value, 'web');
        $permission = SpatiePermission::query()->where('name', 'create_whatsapp_template')->firstOrFail();
        $role->permissions()->detach($permission->id);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($this->owner->refresh());

        $this->assertFalse(WhatsAppTemplateResource::canCreate());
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

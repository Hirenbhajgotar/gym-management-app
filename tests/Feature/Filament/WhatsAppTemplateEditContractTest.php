<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\DTOs\WhatsAppTemplates\UpdateTemplateData;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateEditContract;
use App\Services\WhatsAppTemplateService;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateEditContractTest extends TestCase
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
    public function meta_approved_templates_unlock_content_groups_while_the_category_stays_locked(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Original header {{1}}',
            'footer' => 'Original footer',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsEnabled('body')
            ->assertFormFieldIsEnabled('display_name')
            ->assertFormFieldIsEnabled('header_type')
            ->assertFormFieldIsEnabled('header_text')
            ->assertFormFieldIsEnabled('footer')
            ->assertFormFieldIsDisabled('category')
            ->assertDontSeeHtml('template-content-read-only-hint')
            ->assertSeeHtml('template-meta-reapproval-hint')
            ->assertSeeHtml('wa-template-reapproval-hint')
            ->assertSee('ADR-0025 DEC-002 amendment')
            ->assertSee(TemplateEditContract::META_CATEGORY_LOCKED_MESSAGE)
            ->fillForm([
                'body' => '<p>Updated <strong>body</strong> for {{1}} today</p>',
                'display_name' => 'Updated Display Name',
                'category' => 'marketing',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
                'header_text' => 'Updated header',
                'footer' => 'Updated footer',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Updated *body* for {{1}} today', $template->body);
        $this->assertSame('Updated Display Name', $template->display_name);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->header_type);
        $this->assertSame('Updated header', $template->header_text);
        $this->assertSame('Updated footer', $template->footer);
        $this->assertSame('utility', $template->category->value);
        $this->assertSame('payment_reminder', $template->name);
        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $template->status);
    }

    #[Test]
    public function meta_approved_templates_still_reject_a_renamed_template(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'name' => 'renamed_template',
                'body' => 'Updated body',
            ])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $template->refresh();
        $this->assertSame('payment_reminder', $template->name);
        $this->assertSame('Hi {{1}}, original body.', $template->body);
    }

    #[Test]
    public function service_update_allows_meta_approved_content_but_preserves_the_locked_category(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED);

        $updated = resolve(WhatsAppTemplateService::class)->updateTemplate($template, UpdateTemplateData::fromArray([
            'body' => 'Updated body',
            'display_name' => 'Updated Display Name',
            'category' => 'marketing',
            'header_type' => 'text',
            'header_text' => 'Updated header',
            'footer' => 'Updated footer',
        ]));

        $this->assertSame('Updated body', $updated?->body);
        $this->assertSame('Updated Display Name', $updated?->display_name);
        $this->assertSame('Updated header', $updated?->header_text);
        $this->assertSame('Updated footer', $updated?->footer);
        $this->assertSame('utility', $updated?->category?->value);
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
    public function locked_statuses_present_all_content_fields_read_only_and_preserve_tampered_payloads(
        WhatsAppTemplateStatusEnum $status
    ): void {
        $template = $this->createTemplate($status, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Locked header {{1}}',
            'footer' => 'Locked footer',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsDisabled('body')
            ->assertFormFieldIsReadOnly('display_name')
            ->assertFormFieldIsDisabled('category')
            ->assertFormFieldIsDisabled('header_type')
            ->assertFormFieldIsReadOnly('header_text')
            ->assertFormFieldIsReadOnly('footer')
            ->assertSeeHtml('template-content-read-only-hint')
            ->assertDontSeeHtml('template-meta-reapproval-hint')
            ->assertSeeHtml('ADR-0025 DEC-002 amendment')
            ->fillForm([
                'body' => '<p>Tampered body</p>',
                'display_name' => 'Tampered Display Name',
                'category' => 'marketing',
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'header_text' => 'Tampered header',
                'footer' => 'Tampered footer',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Hi {{1}}, original body.', $template->body);
        $this->assertSame('Payment Reminder', $template->display_name);
        $this->assertSame('utility', $template->category->value);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->header_type);
        $this->assertSame('Locked header {{1}}', $template->header_text);
        $this->assertSame('Locked footer', $template->footer);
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
            $template->variable_placeholder,
        );
        $this->assertEquals(
            [['name' => 'member_name', 'format' => 'text', 'example' => 'John Doe']],
            $template->variables,
        );
        $this->assertSame(1, $template->variable_count);
        $this->assertSame($status, $template->status);
    }

    #[Test]
    public function service_update_preserves_header_and_footer_for_locked_statuses(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Locked header {{1}}',
            'footer' => 'Locked footer',
        ]);

        $updated = resolve(WhatsAppTemplateService::class)->updateTemplate($template, UpdateTemplateData::fromArray([
            'body' => 'Tampered body',
            'display_name' => 'Tampered Display Name',
            'category' => 'marketing',
            'header_type' => 'image',
            'header_text' => 'Tampered header',
            'footer' => 'Tampered footer',
        ]));

        $this->assertSame('Hi {{1}}, original body.', $updated?->body);
        $this->assertSame('Payment Reminder', $updated?->display_name);
        $this->assertSame('utility', $updated?->category?->value);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $updated?->header_type);
        $this->assertSame('Locked header {{1}}', $updated?->header_text);
        $this->assertSame('Locked footer', $updated?->footer);
    }

    #[Test]
    public function service_update_rejects_renaming_a_meta_approved_template(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED);

        try {
            resolve(WhatsAppTemplateService::class)->updateTemplate($template, UpdateTemplateData::fromArray([
                'name' => 'renamed_template',
                'body' => 'Updated body',
            ]));
            $this->fail('Renaming an approved template must stay rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateEditContract::IMMUTABLE_NAME_MESSAGE],
                $exception->errors()['name'] ?? [],
            );
        }

        $this->assertSame('payment_reminder', $template->fresh()?->name);
    }

    #[Test]
    public function twilio_approved_templates_remain_read_only_in_the_admin_form(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, [
            'meta_template_id' => null,
            'twilio_template_sid' => 'HX123456',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Locked Twilio header {{1}}',
            'footer' => 'Locked Twilio footer',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('body')
            ->assertFormFieldIsReadOnly('display_name')
            ->assertFormFieldIsDisabled('category')
            ->assertFormFieldIsDisabled('header_type')
            ->assertFormFieldIsReadOnly('header_text')
            ->assertFormFieldIsReadOnly('footer')
            ->assertSeeHtml('template-content-read-only-hint')
            ->assertDontSeeHtml('template-meta-reapproval-hint')
            ->fillForm([
                'body' => '<p>Tampered Twilio body</p>',
                'display_name' => 'Tampered Twilio Name',
                'category' => 'marketing',
                'header_text' => 'Tampered Twilio header',
                'footer' => 'Tampered Twilio footer',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();

        $this->assertSame('Hi {{1}}, original body.', $template->body);
        $this->assertSame('Payment Reminder', $template->display_name);
        $this->assertSame('utility', $template->category->value);
        $this->assertSame('Locked Twilio header {{1}}', $template->header_text);
        $this->assertSame('Locked Twilio footer', $template->footer);
    }

    #[Test]
    public function manager_keeps_view_only_access_to_template_content_and_actions(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED);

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
            'meta_template_id' => 'meta-template-123',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
            'header_text' => null,
            'footer' => null,
            'variable_placeholder' => [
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
            'variables' => [
                ['name' => 'member_name', 'format' => 'text', 'example' => 'John Doe'],
            ],
            'variable_count' => 1,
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

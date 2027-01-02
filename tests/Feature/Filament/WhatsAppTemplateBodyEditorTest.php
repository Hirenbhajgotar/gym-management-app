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
use App\Services\WhatsApp\TemplateContentValidator;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateBodyEditorTest extends TestCase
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
    public function admin_body_editor_exposes_only_bold_italic_and_strikethrough_toolbar_buttons(): void
    {
        $component = Livewire::test(CreateWhatsAppTemplate::class)
            ->assertFormFieldExists('body');

        /** @var RichEditor $field */
        $field = $component->instance()->form->getFlatFields(withHidden: true)['body'];

        $this->assertInstanceOf(RichEditor::class, $field);
        $this->assertSame(['bold', 'italic', 'strike'], $field->getToolbarButtons());
    }

    #[Test]
    public function admin_can_save_formatted_body_as_canonical_markers_without_html(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'rich_body',
                'display_name' => 'Rich Body',
                'body' => '<p>Hi <strong>John</strong>,</p><p><em>Remember</em> your <del>payment</del> today!</p>',
                'category' => 'utility',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'rich_body')
            ->firstOrFail();

        $this->assertSame(
            "Hi *John*,\n_Remember_ your ~payment~ today!",
            $template->body,
        );
        $this->assertStringNotContainsString('<', (string) $template->body);
    }

    #[Test]
    public function admin_body_serialization_preserves_emoji_and_literal_newlines(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'emoji_body',
                'display_name' => 'Emoji Body',
                'body' => '<p>Ready 💪 &amp; excited!</p><p>Line two 🎉</p>',
                'category' => 'utility',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'emoji_body')
            ->firstOrFail();

        $this->assertSame("Ready 💪 & excited!\nLine two 🎉", $template->body);
    }

    #[Test]
    public function reopening_a_template_parses_stored_markers_back_into_editor_html(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'body' => "Hi *John*,\n_Remember_ your ~payment~ today! 😊",
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormSet([
                'body' => '<p>Hi <strong>John</strong>,</p><p><em>Remember</em> your <del>payment</del> today! 😊</p>',
            ]);
    }

    #[Test]
    public function legacy_plain_bodies_reopen_as_rich_editor_html_and_save_back_as_markers(): void
    {
        $legacyBody = "Hi {{1}}, your payment is due.\nRenew today! 💪";
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'body' => $legacyBody,
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormSet([
                'body' => '<p>Hi {{1}}, your payment is due.</p><p>Renew today! 💪</p>',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($legacyBody, $template->fresh()?->body);
    }

    #[Test]
    public function character_counter_measures_the_stored_marker_string_not_editor_html(): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'counter_body',
                'display_name' => 'Counter Body',
                'body' => '<p>Hi <strong>John</strong>, pay {{1}}</p>',
                'category' => 'utility',
            ])
            ->assertSeeHtml('Characters <strong>20</strong> / 1,024')
            ->assertSeeHtml('Variables detected <strong>1</strong>');
    }

    #[Test]
    public function body_max_length_is_counted_against_stored_markers_not_html_tags(): void
    {
        $markersAtLimit = 'Hi *' . str_repeat('a', 1019) . '*';
        $this->assertSame(1024, mb_strlen($markersAtLimit, 'UTF-8'));

        $htmlAtLimit = '<p>Hi <strong>' . str_repeat('a', 1019) . '</strong></p>';
        $this->assertGreaterThan(1024, strlen($htmlAtLimit));

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'limit_body',
                'display_name' => 'Limit Body',
                'body' => $htmlAtLimit,
                'category' => 'utility',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'limit_body')
            ->firstOrFail();

        $this->assertSame($markersAtLimit, $template->body);
    }

    #[Test]
    public function body_longer_than_1024_markers_is_rejected(): void
    {
        $markersOverLimit = 'Hi *' . str_repeat('a', 1020) . '*';
        $this->assertSame(1025, mb_strlen($markersOverLimit, 'UTF-8'));

        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'over_limit_body',
                'display_name' => 'Over Limit Body',
                'body' => '<p>Hi <strong>' . str_repeat('a', 1020) . '</strong></p>',
                'category' => 'utility',
            ])
            ->call('create')
            ->assertHasFormErrors(['body' => TemplateContentValidator::BODY_TOO_LONG_MESSAGE]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'over_limit_body',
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
    public function body_cannot_start_or_end_with_a_variable(string $html, string $message): void
    {
        Livewire::test(CreateWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'edge_variable_body',
                'display_name' => 'Edge Variable Body',
                'body' => $html,
                'category' => 'utility',
            ])
            ->call('create')
            ->assertHasFormErrors(['body' => $message]);

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'edge_variable_body',
        ]);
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
    public function locked_templates_present_the_body_editor_read_only_and_ignore_tampered_html(WhatsAppTemplateStatusEnum $status): void
    {
        $template = $this->createTemplate($status, [
            'body' => 'Hi *John*, your payment is due.',
        ]);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormFieldIsDisabled('body')
            ->assertFormSet([
                'body' => '<p>Hi <strong>John</strong>, your payment is due.</p>',
            ])
            ->fillForm(['body' => '<p>Tampered body</p>'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Hi *John*, your payment is due.', $template->fresh()?->body);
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

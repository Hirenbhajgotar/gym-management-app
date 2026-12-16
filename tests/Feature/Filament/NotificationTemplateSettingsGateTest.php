<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\NotificationType;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Pages\GymSettings;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class NotificationTemplateSettingsGateTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        resolve(PermissionRegistrar::class)->setPermissionsTeamId($this->gym->id);

        Role::query()->firstOrCreate([
            'name' => DefaultRole::GYM_OWNER->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);

        $user = User::factory()->create()->assignRole(DefaultRole::GYM_OWNER->value);
        $user->gyms()->attach($this->gym);

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);
    }

    #[Test]
    public function missing_template_disables_the_toggle_with_reason_and_templates_link(): void
    {
        $templatesUrl = WhatsAppTemplateResource::getUrl('index', [], false, 'admin', $this->gym);

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsDisabled(NotificationType::BIRTHDAY->value)
            ->assertSeeText('No Gym template named')
            ->assertSeeText(NotificationType::BIRTHDAY->value)
            ->assertSeeText('Open Templates')
            ->assertSeeHtml('href="' . e($templatesUrl) . '"');
    }

    #[Test]
    public function soft_deleted_template_disables_the_toggle(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['meta_template_id' => '123456']);
        $template->delete();

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsDisabled(NotificationType::BIRTHDAY->value)
            ->assertSeeText('No Gym template named');
    }

    #[Test]
    public function another_gyms_template_does_not_enable_the_toggle(): void
    {
        $otherGym = Gym::factory()->create();

        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['meta_template_id' => '123456'], $otherGym->id);

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsDisabled(NotificationType::BIRTHDAY->value);
    }

    /**
     * @return array<string, array{0: WhatsAppTemplateStatusEnum}>
     */
    public static function inProgressStatuses(): array
    {
        return [
            'draft' => [WhatsAppTemplateStatusEnum::DRAFT],
            'pending' => [WhatsAppTemplateStatusEnum::PENDING],
        ];
    }

    #[DataProvider('inProgressStatuses')]
    #[Test]
    public function draft_or_pending_template_allows_toggle_on_with_approval_wait_hint(
        WhatsAppTemplateStatusEnum $status
    ): void {
        $this->createTemplate($status);

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsEnabled(NotificationType::BIRTHDAY->value)
            ->assertSeeText('WhatsApp delivery waits for Meta approval');
    }

    /**
     * @return array<string, array{0: WhatsAppTemplateStatusEnum}>
     */
    public static function nonApprovedStatuses(): array
    {
        return [
            'draft' => [WhatsAppTemplateStatusEnum::DRAFT],
            'pending' => [WhatsAppTemplateStatusEnum::PENDING],
            'rejected' => [WhatsAppTemplateStatusEnum::REJECTED],
            'disabled' => [WhatsAppTemplateStatusEnum::DISABLED],
        ];
    }

    #[DataProvider('nonApprovedStatuses')]
    #[Test]
    public function non_approved_status_alone_does_not_switch_the_toggle_off(
        WhatsAppTemplateStatusEnum $status
    ): void {
        $this->createTemplate($status);

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsEnabled(NotificationType::BIRTHDAY->value)
            ->assertFormSet([NotificationType::BIRTHDAY->value => false]);
    }

    /**
     * @return array<string, array{0: WhatsAppTemplateStatusEnum}>
     */
    public static function rejectedOrDisabledStatuses(): array
    {
        return [
            'rejected' => [WhatsAppTemplateStatusEnum::REJECTED],
            'disabled' => [WhatsAppTemplateStatusEnum::DISABLED],
        ];
    }

    #[DataProvider('rejectedOrDisabledStatuses')]
    #[Test]
    public function rejected_or_disabled_status_keeps_a_stored_toggle_on(
        WhatsAppTemplateStatusEnum $status
    ): void {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $this->gym->id, 'key' => NotificationType::BIRTHDAY->value],
            ['value' => true, 'type' => 'boolean'],
        );
        $this->createTemplate($status);

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsEnabled(NotificationType::BIRTHDAY->value)
            ->assertFormSet([NotificationType::BIRTHDAY->value => true])
            ->assertSeeText('WhatsApp delivery waits for Meta approval');
    }

    #[Test]
    public function approved_active_template_with_identifier_enables_toggle_without_wait_hint(): void
    {
        $this->configureTwilioProvider();
        $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            ['twilio_template_sid' => 'HXapproved123'],
            isActive: true,
        );

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsEnabled(NotificationType::BIRTHDAY->value)
            ->assertDontSeeText('WhatsApp delivery is blocked')
            ->assertDontSeeText('WhatsApp delivery waits');
    }

    #[Test]
    public function approved_but_inactive_template_keeps_toggle_enabled_with_inactive_hint(): void
    {
        $this->configureTwilioProvider();
        $this->createTemplate(
            WhatsAppTemplateStatusEnum::APPROVED,
            ['twilio_template_sid' => 'HXinactive123'],
            isActive: false,
        );

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsEnabled(NotificationType::BIRTHDAY->value)
            ->assertSeeText('WhatsApp delivery is blocked')
            ->assertSeeText('inactive');
    }

    #[Test]
    public function approved_template_without_identifier_keeps_toggle_enabled_with_identifier_hint(): void
    {
        $this->configureTwilioProvider();
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, [], isActive: true);

        Livewire::test(GymSettings::class)
            ->assertFormFieldIsEnabled(NotificationType::BIRTHDAY->value)
            ->assertSeeText('WhatsApp delivery is blocked')
            ->assertSeeText('Twilio content SID');
    }

    #[Test]
    public function template_status_notification_toggle_is_not_gated_on_a_template(): void
    {
        Livewire::test(GymSettings::class)
            ->assertFormFieldIsEnabled('template_status_notifications');
    }

    private function configureTwilioProvider(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'twilio_account_sid' => 'AC' . fake()->unique()->numerify('######################'),
            'twilio_auth_token' => 'token',
        ]);

        WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);
    }

    /**
     * @param  array<string, mixed>  $identifiers
     */
    private function createTemplate(
        WhatsAppTemplateStatusEnum $status,
        array $identifiers = [],
        ?int $gymId = null,
        bool $isActive = true,
    ): WhatsAppTemplate {
        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId ?? $this->gym->id,
            'name' => NotificationType::BIRTHDAY->value,
            'display_name' => 'Birthday Notification',
            'body' => 'Happy birthday {{1}}',
            'status' => $status,
            'is_active' => $isActive,
        ]);

        foreach ($identifiers as $column => $value) {
            $template->{$column} = $value;
        }

        $template->save();

        return $template->refresh();
    }
}

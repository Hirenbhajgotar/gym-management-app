<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Enums\NotificationType;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use App\Services\NotificationTemplateAvailability;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class NotificationTemplateAvailabilityTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
    }

    /**
     * @return array<string, array{0: WhatsAppTemplateStatusEnum}>
     */
    public static function qualifyingStatuses(): array
    {
        $cases = [];

        foreach (WhatsAppTemplateStatusEnum::cases() as $status) {
            $cases[$status->value] = [$status];
        }

        return $cases;
    }

    #[DataProvider('qualifyingStatuses')]
    public function test_any_template_status_satisfies_setting_availability(WhatsAppTemplateStatusEnum $status): void
    {
        $this->createTemplate($status);

        $this->assertTrue(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
        $this->assertNull(
            NotificationTemplateAvailability::unavailableReason($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_missing_template_reports_reason_naming_the_expected_template(): void
    {
        $this->assertFalse(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );

        $reason = NotificationTemplateAvailability::unavailableReason($this->gym->id, NotificationType::BIRTHDAY);

        $this->assertIsString($reason);
        $this->assertStringContainsString(NotificationType::BIRTHDAY->value, $reason);
        $this->assertStringContainsString('Templates page', $reason);
    }

    public function test_soft_deleted_gym_template_does_not_satisfy_availability(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED);
        $template->delete();

        $this->assertFalse(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
        $this->assertNotNull(
            NotificationTemplateAvailability::unavailableReason($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_another_gyms_template_does_not_satisfy_availability(): void
    {
        $otherGym = Gym::factory()->create();

        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, gymId: $otherGym->id);

        $this->assertFalse(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_default_blueprint_does_not_satisfy_gym_availability(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, gymId: null, isDefault: true);

        $this->assertFalse(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
        $this->assertNotNull(
            NotificationTemplateAvailability::unavailableReason($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_gym_scoped_row_marked_default_does_not_satisfy_availability(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, isDefault: true);

        $this->assertFalse(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_differently_named_template_does_not_satisfy_availability(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, name: 'some_other_template');

        $this->assertFalse(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_availability_ignores_active_flag_and_provider_identifier(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, isActive: false);

        $this->assertTrue(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
        $this->assertNull(
            NotificationTemplateAvailability::unavailableReason($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    public function test_null_active_flag_counts_as_active_for_availability(): void
    {
        $template = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, isActive: null);

        $this->assertNull($template->is_active);
        $this->assertTrue(
            NotificationTemplateAvailability::exists($this->gym->id, NotificationType::BIRTHDAY)
        );
        $this->assertNull(
            NotificationTemplateAvailability::unavailableReason($this->gym->id, NotificationType::BIRTHDAY)
        );
    }

    private function createTemplate(
        WhatsAppTemplateStatusEnum $status,
        ?int $gymId = null,
        string $name = 'birthday_notifications',
        ?bool $isActive = true,
        ?bool $isDefault = null,
    ): WhatsAppTemplate {
        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $gymId ?? $this->gym->id,
            'name' => $name,
            'display_name' => 'Birthday Notification',
            'body' => 'Happy birthday {{1}}',
            'status' => $status,
            'is_active' => $isActive,
        ]);

        if ($isDefault !== null) {
            $template->is_default = $isDefault;
        }

        $template->save();

        return $template->refresh();
    }
}

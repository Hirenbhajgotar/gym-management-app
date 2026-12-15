<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\WhatsAppTemplate;

use App\Actions\WhatsAppTemplate\DeleteTemplateAction;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\DeleteProviderTemplateJob;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class DeleteTemplateActionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
    }

    #[Test]
    public function it_switches_off_the_matching_setting_soft_deletes_and_queues_provider_deletion(): void
    {
        Queue::fake();

        $template = $this->createTemplate('payment_reminders');
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        $result = resolve(DeleteTemplateAction::class)($template);

        $this->assertTrue($result);
        $this->assertDatabaseHas('gym_settings', [
            'gym_id' => $this->gym->id,
            'key' => 'payment_reminders',
        ]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        $this->assertTrue($this->settingValue('birthday_notifications'));
        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertNotNull(WhatsAppTemplate::withTrashed()->find($template->id));
        Queue::assertPushed(DeleteProviderTemplateJob::class, fn (DeleteProviderTemplateJob $job): bool => $job->templateId === $template->id);
    }

    #[Test]
    public function it_can_soft_delete_and_switch_off_the_setting_without_queueing_provider_deletion(): void
    {
        Queue::fake();

        $template = $this->createTemplate('payment_reminders');
        $this->setSetting('payment_reminders', true);

        $result = resolve(DeleteTemplateAction::class)($template, queueProviderDeletion: false);

        $this->assertTrue($result);
        $this->assertFalse($this->settingValue('payment_reminders'));
        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function default_blueprints_are_soft_deleted_locally_without_provider_deletion_or_setting_changes(): void
    {
        Queue::fake();

        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'payment_reminders',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
            'is_active' => true,
        ]);
        $this->setSetting('payment_reminders', true);

        $result = resolve(DeleteTemplateAction::class)($blueprint);

        $this->assertTrue($result);
        $this->assertSoftDeleted('whatsapp_templates', ['id' => $blueprint->id]);
        $this->assertTrue($this->settingValue('payment_reminders'));
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function templates_without_a_notification_setting_key_do_not_create_arbitrary_settings(): void
    {
        Queue::fake();

        $template = $this->createTemplate('custom_gym_template');

        resolve(DeleteTemplateAction::class)($template);

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertDatabaseMissing('gym_settings', [
            'gym_id' => $this->gym->id,
            'key' => 'custom_gym_template',
        ]);
    }

    private function createTemplate(string $name): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => $name,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->meta_template_id = 'meta_' . $template->id;
        $template->save();

        return $template;
    }

    private function setSetting(string $key, bool $value): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $this->gym->id, 'key' => $key],
            ['value' => $value, 'type' => 'boolean'],
        );
    }

    private function settingValue(string $key): bool
    {
        return (bool) GymSetting::query()
            ->where('gym_id', $this->gym->id)
            ->where('key', $key)
            ->firstOrFail()
            ->value;
    }
}

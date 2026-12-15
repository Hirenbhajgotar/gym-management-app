<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\DeleteProviderTemplateJob;
use App\Jobs\ProcessTwilioTemplateWebhook;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class ProcessTwilioTemplateWebhookTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
    }

    #[Test]
    public function test_job_updates_template_to_approved(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_approved_sid',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
            'rejection_reason' => null,
        ]);

        $job = new ProcessTwilioTemplateWebhook('HXtest_approved_sid', 'approved');
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::APPROVED, $template->status);
        $this->assertNull($template->rejection_reason);
    }

    #[Test]
    public function test_job_updates_template_to_rejected_with_error_details(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_rejected_sid',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        $job = new ProcessTwilioTemplateWebhook(
            'HXtest_rejected_sid',
            'rejected',
            '1234',
            'Template contains prohibited content'
        );
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::REJECTED, $template->status);
        $this->assertEquals('[Error 1234] Template contains prohibited content', $template->rejection_reason);
    }

    #[Test]
    public function test_job_updates_template_to_rejected_without_error_details(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_rejected_no_error',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        $job = new ProcessTwilioTemplateWebhook('HXtest_rejected_no_error', 'rejected');
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::REJECTED, $template->status);
        $this->assertEquals('Template rejected by Twilio', $template->rejection_reason);
    }

    #[Test]
    public function test_job_clears_rejection_reason_on_approval(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_resubmit_sid',
            'status' => WhatsAppTemplateStatusEnum::REJECTED,
            'rejection_reason' => 'Previous rejection',
        ]);

        $job = new ProcessTwilioTemplateWebhook('HXtest_resubmit_sid', 'approved');
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::APPROVED, $template->status);
        $this->assertNull($template->rejection_reason);
    }

    #[Test]
    public function test_job_handles_unknown_template_gracefully(): void
    {
        $job = new ProcessTwilioTemplateWebhook('HXnonexistent_sid', 'approved');

        // Should not throw an exception
        $job->handle();

        $this->assertTrue(true);
    }

    #[Test]
    public function test_job_maps_all_status_types(): void
    {
        // Test approved
        $template1 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_approved',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);
        (new ProcessTwilioTemplateWebhook('HXtest_approved', 'approved'))->handle();
        $template1->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::APPROVED, $template1->status);

        // Test rejected
        $template2 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_rejected',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);
        (new ProcessTwilioTemplateWebhook('HXtest_rejected', 'rejected'))->handle();
        $template2->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::REJECTED, $template2->status);

        // Test pending
        $template3 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_pending',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);
        (new ProcessTwilioTemplateWebhook('HXtest_pending', 'pending'))->handle();
        $template3->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::PENDING, $template3->status);

        // Test disabled
        $template4 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_disabled',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);
        (new ProcessTwilioTemplateWebhook('HXtest_disabled', 'disabled'))->handle();
        $template4->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::DISABLED, $template4->status);

        // Test paused -> disabled
        $template5 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_paused',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);
        (new ProcessTwilioTemplateWebhook('HXtest_paused', 'paused'))->handle();
        $template5->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::DISABLED, $template5->status);
    }

    #[Test]
    public function test_job_skips_unchanged_status(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_same_status',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $updatedAtBefore = $template->updated_at;

        Sleep::usleep(1000);

        $job = new ProcessTwilioTemplateWebhook('HXtest_same_status', 'approved');
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::APPROVED, $template->status);
        $this->assertEquals($updatedAtBefore, $template->updated_at);
    }

    #[Test]
    public function test_job_skips_unknown_status(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'twilio_template_sid' => 'HXtest_unknown',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        $job = new ProcessTwilioTemplateWebhook('HXtest_unknown', 'UNKNOWN_STATUS');
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::PENDING, $template->status);
    }

    #[Test]
    public function test_job_is_unique_by_content_sid(): void
    {
        $job = new ProcessTwilioTemplateWebhook('HXtest_unique_sid', 'approved');

        $this->assertEquals('HXtest_unique_sid', $job->uniqueId());
    }

    #[Test]
    public function test_job_has_correct_queue_configuration(): void
    {
        $job = new ProcessTwilioTemplateWebhook('HXtest_config_sid', 'approved');

        $this->assertEquals(3, $job->tries);
        $this->assertEquals(30, $job->backoff);
        $this->assertEquals(120, $job->timeout);
    }

    #[Test]
    public function test_provider_deleted_status_reconciles_soft_delete_and_switches_off_the_matching_setting(): void
    {
        Queue::fake();

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'twilio_template_sid' => 'HXdeleted_444',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        (new ProcessTwilioTemplateWebhook('HXdeleted_444', 'deleted'))->handle();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        $this->assertTrue($this->settingValue('birthday_notifications'));
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function test_non_deletion_status_events_keep_their_mapping_and_do_not_switch_off_settings(): void
    {
        $approved = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'twilio_template_sid' => 'HXstatus_only_approved',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
            'is_default' => false,
        ]);
        $disabled = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'birthday_notifications',
            'twilio_template_sid' => 'HXstatus_only_disabled',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        (new ProcessTwilioTemplateWebhook('HXstatus_only_approved', 'approved'))->handle();
        (new ProcessTwilioTemplateWebhook('HXstatus_only_disabled', 'disabled'))->handle();

        $approved->refresh();
        $disabled->refresh();
        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $approved->status);
        $this->assertSame(WhatsAppTemplateStatusEnum::DISABLED, $disabled->status);
        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $approved->id]);
        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $disabled->id]);
        $this->assertTrue($this->settingValue('payment_reminders'));
        $this->assertTrue($this->settingValue('birthday_notifications'));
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

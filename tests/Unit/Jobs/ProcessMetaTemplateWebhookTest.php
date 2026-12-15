<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\DeleteProviderTemplateJob;
use App\Jobs\ProcessMetaTemplateWebhook;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class ProcessMetaTemplateWebhookTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected WhatsAppAccount $whatsappAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        $this->whatsappAccount = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACtest_unit_sid',
            'twilio_auth_token' => 'test_unit_auth_token',
            'messaging_service_sid' => 'MGtest_unit_service',
            'waba_id' => 'test_waba_123',
            'status' => 'active',
            'verification_status' => 'verified',
            'business_name' => 'Test Unit Gym',
            'business_email' => 'testunit@gym.com',
        ]);
    }

    #[Test]
    public function test_job_updates_template_to_approved(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_mti_1',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
            'rejection_reason' => null,
        ]);

        $job = new ProcessMetaTemplateWebhook('test_waba_123', 'test_mti_1', 'APPROVED', null, 'PENDING');
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::APPROVED, $template->status);
        $this->assertNull($template->rejection_reason);
    }

    #[Test]
    public function test_job_updates_template_to_rejected_with_reason(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_mti_2',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        $job = new ProcessMetaTemplateWebhook('test_waba_123', 'test_mti_2', 'REJECTED', 'Contains spam content', 'PENDING');
        $job->handle();

        $template->refresh();

        $this->assertEquals(WhatsAppTemplateStatusEnum::REJECTED, $template->status);
        $this->assertEquals('Contains spam content', $template->rejection_reason);
    }

    #[Test]
    public function test_job_handles_unknown_template_gracefully(): void
    {
        $job = new ProcessMetaTemplateWebhook('test_waba_123', 'nonexistent_id', 'APPROVED', null, 'PENDING');

        // Should not throw an exception
        $job->handle();

        $this->assertTrue(true);
    }

    #[Test]
    public function test_job_maps_all_event_types(): void
    {
        // Test APPROVED
        $template1 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_approved',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);
        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_approved', 'APPROVED', null, 'PENDING'))->handle();
        $template1->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::APPROVED, $template1->status);

        // Test REJECTED
        $template2 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_rejected',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);
        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_rejected', 'REJECTED', 'Test reason', 'PENDING'))->handle();
        $template2->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::REJECTED, $template2->status);

        // Test FLAGGED -> REJECTED
        $template4 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_flagged',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);
        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_flagged', 'FLAGGED', 'Policy violation', 'PENDING'))->handle();
        $template4->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::REJECTED, $template4->status);

        // Test PAUSED -> DISABLED
        $template5 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_paused',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);
        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_paused', 'PAUSED', null, 'APPROVED'))->handle();
        $template5->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::DISABLED, $template5->status);

        // Test DISABLED -> DISABLED
        $template6 = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_disabled',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);
        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_disabled', 'DISABLED', null, 'APPROVED'))->handle();
        $template6->refresh();
        $this->assertEquals(WhatsAppTemplateStatusEnum::DISABLED, $template6->status);
    }

    #[Test]
    public function test_job_skips_unchanged_status(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_same_status',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $updatedAtBefore = $template->updated_at;

        // Sleep briefly to ensure timestamp difference would be detectable
        Sleep::usleep(1000);

        $job = new ProcessMetaTemplateWebhook('test_waba_123', 'test_same_status', 'APPROVED', null, 'APPROVED');
        $job->handle();

        $template->refresh();

        // Status should still be APPROVED
        $this->assertEquals(WhatsAppTemplateStatusEnum::APPROVED, $template->status);

        // updated_at should not change since we skipped the update
        $this->assertEquals($updatedAtBefore, $template->updated_at);
    }

    #[Test]
    public function test_job_skips_unknown_event(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'meta_template_id' => 'test_unknown',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        $job = new ProcessMetaTemplateWebhook('test_waba_123', 'test_unknown', 'UNKNOWN_EVENT', null, 'PENDING');
        $job->handle();

        $template->refresh();

        // Status should remain PENDING
        $this->assertEquals(WhatsAppTemplateStatusEnum::PENDING, $template->status);
    }

    #[Test]
    public function test_provider_deletion_event_reconciles_soft_delete_and_switches_off_the_matching_setting(): void
    {
        Queue::fake();

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'meta_template_id' => 'test_deleted_event',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_deleted_event', 'DELETED', null, 'APPROVED'))->handle();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        $this->assertTrue($this->settingValue('birthday_notifications'));
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function test_pending_deletion_event_also_reconciles_local_deletion(): void
    {
        Queue::fake();

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'meta_template_id' => 'test_pending_deletion_event',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $this->setSetting('payment_reminders', true);

        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_pending_deletion_event', 'PENDING_DELETION', null, 'APPROVED'))->handle();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function test_non_deletion_status_events_keep_their_mapping_and_do_not_switch_off_settings(): void
    {
        $approved = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'meta_template_id' => 'test_status_only_approved',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
            'is_default' => false,
        ]);
        $rejected = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'birthday_notifications',
            'meta_template_id' => 'test_status_only_rejected',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
            'is_default' => false,
        ]);
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_status_only_approved', 'APPROVED', null, 'PENDING'))->handle();
        (new ProcessMetaTemplateWebhook('test_waba_123', 'test_status_only_rejected', 'REJECTED', 'Policy violation', 'PENDING'))->handle();

        $approved->refresh();
        $rejected->refresh();
        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $approved->status);
        $this->assertSame(WhatsAppTemplateStatusEnum::REJECTED, $rejected->status);
        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $approved->id]);
        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $rejected->id]);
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

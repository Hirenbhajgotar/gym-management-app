<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Twilio;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\DeleteProviderTemplateJob;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Twilio\TwilioContext;
use App\Services\Twilio\TwilioTemplateService;
use App\Services\WhatsAppTemplateService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class TwilioTemplateServiceStatusSyncTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private TwilioTemplateService $service;

    private WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.twilio.use_sandbox', false);
        Config::set('services.twilio.master_sid', 'ACmaster_444');
        Config::set('services.twilio.master_token', 'master_token_444');

        $this->gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACsub_444',
            'twilio_auth_token' => 'sub_token_444',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
        ]);

        $this->service = new TwilioTemplateService(
            new TwilioContext($this->gym->id),
            resolve(WhatsAppTemplateService::class),
        );

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $this->template->twilio_template_sid = 'HX_sync_444';
        $this->template->save();
    }

    #[Test]
    public function deleted_status_from_sync_reconciles_soft_delete_and_switches_off_the_setting(): void
    {
        Queue::fake();
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        Http::fake([
            'https://content.twilio.com/v1/Content/HX_sync_444/ApprovalRequests' => Http::response([
                'whatsapp' => ['status' => 'deleted'],
            ], 200),
        ]);

        $this->service->syncTemplateStatus($this->template);

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $this->template->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        $this->assertTrue($this->settingValue('birthday_notifications'));
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function missing_template_from_sync_reconciles_soft_delete_and_switches_off_the_setting(): void
    {
        Queue::fake();
        $this->setSetting('payment_reminders', true);

        Http::fake([
            'https://content.twilio.com/v1/Content/HX_sync_444/ApprovalRequests' => Http::response([
                'message' => 'Not found',
            ], 404),
        ]);

        $this->service->syncTemplateStatus($this->template);

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $this->template->id]);
        $this->assertFalse($this->settingValue('payment_reminders'));
        Queue::assertNotPushed(DeleteProviderTemplateJob::class);
    }

    #[Test]
    public function non_deletion_status_from_sync_is_applied_without_switching_off_settings(): void
    {
        $this->template->status = WhatsAppTemplateStatusEnum::PENDING;
        $this->template->save();
        $this->setSetting('payment_reminders', true);

        Http::fake([
            'https://content.twilio.com/v1/Content/HX_sync_444/ApprovalRequests' => Http::response([
                'whatsapp' => ['status' => 'approved'],
            ], 200),
        ]);

        $this->service->syncTemplateStatus($this->template);

        $this->template->refresh();
        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $this->template->status);
        $this->assertNotSoftDeleted('whatsapp_templates', ['id' => $this->template->id]);
        $this->assertTrue($this->settingValue('payment_reminders'));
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

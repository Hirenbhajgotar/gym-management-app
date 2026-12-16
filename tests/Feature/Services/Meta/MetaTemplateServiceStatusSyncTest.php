<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Meta;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\DeleteProviderTemplateJob;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaTemplateService;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class MetaTemplateServiceStatusSyncTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private MetaContext $context;

    private MetaApiClient&MockInterface $apiMock;

    private MetaTemplateService $service;

    private WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'waba_id' => 'waba_sync_444',
            'meta_access_token' => 'meta_token_444',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
        ]);

        $this->context = new MetaContext($this->gym->id);
        /** @var MetaApiClient&MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $this->apiMock = $apiMock;
        $this->service = new MetaTemplateService($this->context, $this->apiMock);

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $this->template->meta_template_id = 'meta_sync_444';
        $this->template->save();
    }

    #[Test]
    public function deleted_status_from_sync_reconciles_soft_delete_and_switches_off_the_setting(): void
    {
        Queue::fake();
        $this->setSetting('payment_reminders', true);
        $this->setSetting('birthday_notifications', true);

        $this->apiMock->shouldReceive('get')
            ->once()
            ->with('/meta_sync_444')
            ->andReturn(['success' => true, 'data' => ['status' => 'DELETED']]);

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

        $this->apiMock->shouldReceive('get')
            ->once()
            ->with('/meta_sync_444')
            ->andReturn(['success' => false, 'error' => 'Template not found', 'status' => 404]);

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

        $this->apiMock->shouldReceive('get')
            ->once()
            ->with('/meta_sync_444')
            ->andReturn(['success' => true, 'data' => ['status' => 'APPROVED']]);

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

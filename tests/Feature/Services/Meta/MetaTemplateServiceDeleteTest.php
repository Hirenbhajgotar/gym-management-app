<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Meta;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Exceptions\BroadcastConnectionException;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaTemplateService;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class MetaTemplateServiceDeleteTest extends TestCase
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
            'waba_id' => 'waba_443',
            'meta_access_token' => 'meta_token_443',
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
        $this->template->meta_template_id = 'meta_template_443';
        $this->template->save();
    }

    #[Test]
    public function it_deletes_the_template_through_the_account_message_templates_endpoint(): void
    {
        $cacheKey = MetaTemplateService::cacheKey($this->gym->id, 'waba_443');
        Cache::put($cacheKey, ['stale' => true], 300);

        $this->apiMock->shouldReceive('makeRequest')
            ->once()
            ->with('delete', '/waba_443/message_templates', ['hsm_id' => 'meta_template_443'])
            ->andReturn(['success' => true, 'data' => []]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertTrue($result->success);
        $this->assertFalse($result->permanentFailure);
        $this->assertFalse(Cache::has($cacheKey));
    }

    #[Test]
    public function disabled_meta_templates_are_a_permanent_failure_without_an_api_call(): void
    {
        $this->template->status = WhatsAppTemplateStatusEnum::DISABLED;
        $this->template->save();

        $this->apiMock->shouldNotReceive('makeRequest');

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertTrue($result->permanentFailure);
        $this->assertStringContainsString('disabled', strtolower((string) $result->error));
    }

    #[Test]
    public function provider_disabled_failure_message_is_classified_as_permanent(): void
    {
        $this->apiMock->shouldReceive('makeRequest')
            ->once()
            ->andReturn([
                'success' => false,
                'error' => 'Template is disabled and cannot be deleted.',
            ]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertTrue($result->permanentFailure);
    }

    #[Test]
    public function transient_server_errors_are_classified_as_retryable(): void
    {
        $this->apiMock->shouldReceive('makeRequest')
            ->once()
            ->andReturn([
                'success' => false,
                'error' => 'Service unavailable',
                'status' => 503,
            ]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertFalse($result->permanentFailure);
    }

    #[Test]
    public function connection_exceptions_are_classified_as_retryable(): void
    {
        $this->apiMock->shouldReceive('makeRequest')
            ->once()
            ->andThrow(new BroadcastConnectionException('Connection timed out'));

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertFalse($result->permanentFailure);
    }

    #[Test]
    public function permanent_client_errors_are_not_retried(): void
    {
        $this->apiMock->shouldReceive('makeRequest')
            ->once()
            ->andReturn([
                'success' => false,
                'error' => 'Invalid parameter',
                'status' => 400,
            ]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertTrue($result->permanentFailure);
    }

    #[Test]
    public function templates_without_a_meta_identifier_succeed_without_a_provider_call(): void
    {
        $this->template->meta_template_id = null;
        $this->template->save();

        $this->apiMock->shouldNotReceive('makeRequest');

        $result = $this->service->deleteTemplate($this->template);

        $this->assertTrue($result->success);
    }

    #[Test]
    public function default_blueprints_make_no_provider_call(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->apiMock->shouldNotReceive('makeRequest');

        $result = $this->service->deleteTemplate($blueprint);

        $this->assertTrue($result->success);
    }
}

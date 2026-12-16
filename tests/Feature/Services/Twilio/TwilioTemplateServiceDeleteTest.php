<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Twilio;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Twilio\TwilioContext;
use App\Services\Twilio\TwilioTemplateService;
use App\Services\WhatsAppTemplateService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class TwilioTemplateServiceDeleteTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private TwilioTemplateService $service;

    private WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.twilio.use_sandbox', false);
        Config::set('services.twilio.master_sid', 'ACmaster_443');
        Config::set('services.twilio.master_token', 'master_token_443');

        $this->gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACsub_443',
            'twilio_auth_token' => 'sub_token_443',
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
        $this->template->twilio_template_sid = 'HX_template_443';
        $this->template->save();
    }

    #[Test]
    public function it_deletes_the_twilio_content_template(): void
    {
        Http::fake([
            'https://content.twilio.com/v1/Content/HX_template_443' => Http::response('', 204),
        ]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertTrue($result->success);
        $this->assertFalse($result->permanentFailure);

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'DELETE'
            && $request->url() === 'https://content.twilio.com/v1/Content/HX_template_443');
    }

    #[Test]
    public function missing_twilio_content_is_treated_as_already_deleted(): void
    {
        Http::fake([
            'https://content.twilio.com/v1/Content/HX_template_443' => Http::response(['message' => 'Not found'], 404),
        ]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertTrue($result->success);
    }

    #[Test]
    public function transient_twilio_errors_are_retryable(): void
    {
        Http::fake([
            'https://content.twilio.com/v1/Content/HX_template_443' => Http::response(['message' => 'Unavailable'], 503),
        ]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertFalse($result->permanentFailure);
    }

    #[Test]
    public function permanent_twilio_client_errors_are_not_retryable(): void
    {
        Http::fake([
            'https://content.twilio.com/v1/Content/HX_template_443' => Http::response(['message' => 'Invalid Content SID'], 400),
        ]);

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertTrue($result->permanentFailure);
    }

    #[Test]
    public function connection_exceptions_are_retryable(): void
    {
        Http::fake(static function (): never {
            throw new ConnectionException('Connection timed out');
        });

        $result = $this->service->deleteTemplate($this->template);

        $this->assertFalse($result->success);
        $this->assertFalse($result->permanentFailure);
    }

    #[Test]
    public function templates_without_a_twilio_sid_succeed_without_a_request(): void
    {
        $this->template->twilio_template_sid = null;
        $this->template->save();

        Http::fake();

        $result = $this->service->deleteTemplate($this->template);

        $this->assertTrue($result->success);
        Http::assertNothingSent();
    }

    #[Test]
    public function default_blueprints_make_no_provider_request(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
            'is_active' => true,
        ]);
        $blueprint->twilio_template_sid = 'HX_blueprint_443';
        $blueprint->save();

        Http::fake();

        $result = $this->service->deleteTemplate($blueprint);

        $this->assertTrue($result->success);
        Http::assertNothingSent();
    }
}

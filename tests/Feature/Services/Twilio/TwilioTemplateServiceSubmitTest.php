<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Twilio;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Twilio\TwilioContext;
use App\Services\Twilio\TwilioTemplateService;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsAppTemplateService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class TwilioTemplateServiceSubmitTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private TwilioTemplateService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.twilio.use_sandbox', false);
        Config::set('services.twilio.master_sid', 'ACmaster_485');
        Config::set('services.twilio.master_token', 'master_token_485');

        $this->gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACsub_485',
            'twilio_auth_token' => 'sub_token_485',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
        ]);

        $this->service = new TwilioTemplateService(
            new TwilioContext($this->gym->id),
            resolve(WhatsAppTemplateService::class),
        );
    }

    #[Test]
    public function it_rejects_a_tampered_text_header_before_contacting_twilio(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'twilio_tampered_header',
            'display_name' => 'Twilio Tampered Header',
            'body' => 'Body text',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Tampered header',
        ]);

        Http::fake();

        $result = $this->service->submitTemplate($template);

        $this->assertFalse($result->success);
        $this->assertSame(TemplateContentValidator::TWILIO_TEXT_HEADER_MESSAGE, $result->error);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_still_submits_a_body_only_template_with_a_none_header(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'twilio_plain_header',
            'display_name' => 'Twilio Plain Header',
            'body' => 'Body text',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
            'header_text' => null,
        ]);

        Http::fake([
            'https://content.twilio.com/v1/Content' => Http::response(['sid' => 'HX_new_485'], 201),
            'https://content.twilio.com/v1/Content/HX_new_485/ApprovalRequests/whatsapp' => Http::response([
                'status' => 'received',
                'category' => 'UTILITY',
            ], 201),
        ]);

        $result = $this->service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertSame('HX_new_485', $result->sid);
    }

    #[Test]
    public function it_rejects_a_tampered_stored_footer_before_contacting_twilio(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => 'twilio_tampered_footer',
            'display_name' => 'Twilio Tampered Footer',
            'body' => 'Body text',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
            'footer' => "Reply STOP\nto opt out",
        ]);

        Http::fake();

        $result = $this->service->submitTemplate($template);

        $this->assertFalse($result->success);
        $this->assertSame(TemplateContentValidator::FOOTER_TWILIO_NEWLINES_MESSAGE, $result->error);
        Http::assertNothingSent();
    }
}

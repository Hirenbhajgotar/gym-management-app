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
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class TwilioTemplateServiceCardSubmissionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private TwilioTemplateService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.twilio.use_sandbox', false);
        Config::set('services.twilio.master_sid', 'ACmaster_493');
        Config::set('services.twilio.master_token', 'master_token_493');

        $this->gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACsub_493',
            'twilio_auth_token' => 'sub_token_493',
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
    public function body_only_templates_keep_using_twilio_text(): void
    {
        $template = $this->draftTemplate([
            'name' => 'twilio_text_only',
            'body' => 'Body text',
            'footer' => null,
        ]);

        $this->fakeTwilioSuccess('HX_text_493');

        $result = $this->service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertSame('HX_text_493', $result->sid);
        $this->assertCreatePayloadTypes(
            ['twilio/text' => ['body' => 'Body text']],
        );
    }

    #[Test]
    public function body_only_templates_convert_formatting_and_normalize_newlines_in_twilio_text(): void
    {
        $template = $this->draftTemplate([
            'name' => 'twilio_text_formatting',
            'body' => "Hi *John*,\n_Remember_ your ~payment~ today!",
            'footer' => null,
        ]);

        $this->fakeTwilioSuccess('HX_text_formatting_493');

        $result = $this->service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertCreatePayloadTypes(
            ['twilio/text' => ['body' => 'Hi **John**, *Remember* your ~payment~ today!']],
        );
    }

    #[Test]
    public function footer_templates_submit_as_twilio_card_with_body_title_and_footer_subtitle(): void
    {
        $template = $this->draftTemplate([
            'name' => 'twilio_card_footer',
            'body' => 'Body text',
            'footer' => 'Reply STOP to opt out',
        ]);

        $this->fakeTwilioSuccess('HX_card_footer_493');

        $result = $this->service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertSame('HX_card_footer_493', $result->sid);
        $this->assertCreatePayloadTypes(
            [
                'twilio/card' => [
                    'title' => 'Body text',
                    'subtitle' => 'Reply STOP to opt out',
                ],
            ],
        );
    }

    #[Test]
    public function card_titles_convert_meta_formatting_markers_to_twilio_syntax(): void
    {
        $template = $this->draftTemplate([
            'name' => 'twilio_card_formatting',
            'body' => 'Hi *John*, _remember_ your ~payment~ today!',
            'footer' => 'Reply STOP to opt out',
        ]);

        $this->fakeTwilioSuccess('HX_card_formatting_493');

        $result = $this->service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertCreatePayloadTypes(
            [
                'twilio/card' => [
                    'title' => 'Hi **John**, *remember* your ~payment~ today!',
                    'subtitle' => 'Reply STOP to opt out',
                ],
            ],
        );
    }

    #[Test]
    public function card_titles_replace_newlines_and_collapse_whitespace_for_twilio(): void
    {
        $template = $this->draftTemplate([
            'name' => 'twilio_card_newlines',
            'body' => "Line one\nLine two\r\n\r\nLine\tthree",
            'footer' => 'Reply STOP to opt out',
        ]);

        $this->fakeTwilioSuccess('HX_card_newlines_493');

        $result = $this->service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertCreatePayloadTypes(
            [
                'twilio/card' => [
                    'title' => 'Line one Line two Line three',
                    'subtitle' => 'Reply STOP to opt out',
                ],
            ],
        );
    }

    #[Test]
    public function it_rejects_a_footer_variable_before_contacting_twilio(): void
    {
        $template = $this->draftTemplate([
            'name' => 'twilio_footer_variable',
            'body' => 'Body text',
            'footer' => 'Reply to {{1}}',
        ]);

        Http::fake();

        $result = $this->service->submitTemplate($template);

        $this->assertFalse($result->success);
        $this->assertSame(TemplateContentValidator::FOOTER_VARIABLES_MESSAGE, $result->error);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_rejects_a_footer_emoji_before_contacting_twilio(): void
    {
        $template = $this->draftTemplate([
            'name' => 'twilio_footer_emoji',
            'body' => 'Body text',
            'footer' => 'Thanks 😊',
        ]);

        Http::fake();

        $result = $this->service->submitTemplate($template);

        $this->assertFalse($result->success);
        $this->assertSame(TemplateContentValidator::FOOTER_TWILIO_EMOJI_MESSAGE, $result->error);
        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function draftTemplate(array $attributes): WhatsAppTemplate
    {
        return WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'display_name' => ucwords(str_replace('_', ' ', (string) $attributes['name'])),
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
            'header_text' => null,
            ...$attributes,
        ]);
    }

    private function fakeTwilioSuccess(string $sid): void
    {
        Http::fake([
            'https://content.twilio.com/v1/Content' => Http::response(['sid' => $sid], 201),
            "https://content.twilio.com/v1/Content/{$sid}/ApprovalRequests/whatsapp" => Http::response([
                'status' => 'received',
                'category' => 'UTILITY',
            ], 201),
        ]);
    }

    /**
     * @param  array<string, mixed>  $expectedTypes
     */
    private function assertCreatePayloadTypes(array $expectedTypes): void
    {
        Http::assertSent(function (Request $request) use ($expectedTypes): bool {
            if ($request->method() !== 'POST' || $request->url() !== 'https://content.twilio.com/v1/Content') {
                return false;
            }

            $this->assertSame($expectedTypes, $request->data()['types'] ?? null);

            return true;
        });
    }
}

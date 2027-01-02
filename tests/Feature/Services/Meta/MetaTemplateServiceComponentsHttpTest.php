<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Meta;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaTemplateService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class MetaTemplateServiceComponentsHttpTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const WABA_ID = 'waba_components_contract';

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $postedPayloads = [];

    /**
     * @param  array<string, mixed>  $templateAttributes
     * @return array{0: WhatsAppTemplate, 1: MetaTemplateService}
     */
    private function makeTemplateAndService(array $templateAttributes): array
    {
        $gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => self::WABA_ID,
            'meta_access_token' => 'meta_token_components_contract',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
        ]);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
            ...$templateAttributes,
        ]);

        $template->meta_template_id = null;
        $template->save();

        $context = new MetaContext($gym->id);

        return [$template, new MetaTemplateService($context, new MetaApiClient($context))];
    }

    private function fakeMetaTemplateCreation(): void
    {
        $this->postedPayloads = [];

        Http::fake(function (Request $request) {
            if ($request->method() === 'GET' && str_contains($request->url(), '/' . self::WABA_ID . '/message_templates')) {
                return Http::response(['data' => []], 200);
            }

            if ($request->method() === 'POST' && str_contains($request->url(), '/' . self::WABA_ID . '/message_templates')) {
                /** @var array<string, mixed> $payload */
                $payload = json_decode($request->body(), true, 512, JSON_THROW_ON_ERROR);
                $this->postedPayloads[] = $payload;

                return Http::response(['id' => 'meta_component_template_1', 'status' => 'PENDING'], 200);
            }

            return Http::response([], 404);
        });
    }

    #[Test]
    public function it_submits_a_text_header_footer_and_body_with_separate_header_and_body_examples(): void
    {
        [$template, $service] = $this->makeTemplateAndService([
            'name' => 'component_template',
            'body' => 'Hi {{1}}, your {{2}} plan renews.',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Reminder for {{1}}',
            'footer' => 'Reply STOP to opt out',
            'variable_placeholder' => [
                'header' => [
                    '1' => ['placeholder' => 'Header Name', 'example' => 'Header Example'],
                ],
                'body' => [
                    '1' => ['placeholder' => 'Member Name', 'example' => 'Body Example'],
                    '2' => ['placeholder' => 'Plan Name', 'example' => 'Gold Plan'],
                ],
            ],
        ]);

        $this->fakeMetaTemplateCreation();

        $result = $service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertCount(1, $this->postedPayloads);

        $payload = $this->postedPayloads[0];
        $this->assertSame('component_template', $payload['name']);
        $this->assertSame('en_US', $payload['language']);
        $this->assertSame('UTILITY', $payload['category']);
        $this->assertSame([
            [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => 'Reminder for {{1}}',
                'example' => ['header_text' => ['Header Example']],
            ],
            [
                'type' => 'BODY',
                'text' => 'Hi {{1}}, your {{2}} plan renews.',
                'example' => ['body_text' => [['Body Example', 'Gold Plan']]],
            ],
            [
                'type' => 'FOOTER',
                'text' => 'Reply STOP to opt out',
            ],
        ], $payload['components']);

        $bodyExamples = $payload['components'][1]['example']['body_text'][0];
        $this->assertNotContains('Header Example', $bodyExamples);
    }

    #[Test]
    public function it_omits_examples_for_static_text_header_and_body_without_variables(): void
    {
        [$template, $service] = $this->makeTemplateAndService([
            'name' => 'static_components_template',
            'body' => 'Your membership is active.',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Welcome',
            'footer' => 'Thanks for being a member',
        ]);

        $this->fakeMetaTemplateCreation();

        $result = $service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertCount(1, $this->postedPayloads);

        $this->assertSame([
            [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => 'Welcome',
            ],
            [
                'type' => 'BODY',
                'text' => 'Your membership is active.',
            ],
            [
                'type' => 'FOOTER',
                'text' => 'Thanks for being a member',
            ],
        ], $this->postedPayloads[0]['components']);
    }

    #[Test]
    public function it_keeps_body_only_meta_payload_byte_identical_without_header_or_footer_components(): void
    {
        [$template, $service] = $this->makeTemplateAndService([
            'name' => 'body_only_template',
            'body' => 'Hi {{1}}, your {{2}} plan renews soon.',
            'variable_placeholder' => [
                '1' => 'Jane',
                '2' => ['example' => 'Gold Plan', 'placeholder' => '{{2}}'],
            ],
        ]);

        $this->fakeMetaTemplateCreation();

        $result = $service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertCount(1, $this->postedPayloads);

        $this->assertSame([
            [
                'type' => 'BODY',
                'text' => 'Hi {{1}}, your {{2}} plan renews soon.',
                'example' => ['body_text' => [['Jane', 'Gold Plan']]],
            ],
        ], $this->postedPayloads[0]['components']);
    }

    #[Test]
    public function it_uses_a_safe_header_example_fallback_when_the_header_variable_map_is_missing(): void
    {
        [$template, $service] = $this->makeTemplateAndService([
            'name' => 'header_fallback_template',
            'body' => 'Body with no variables.',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Hello {{1}}',
            'variable_placeholder' => [
                'header' => [],
                'body' => [],
            ],
        ]);

        $this->fakeMetaTemplateCreation();

        $result = $service->submitTemplate($template);

        $this->assertTrue($result->success);
        $this->assertCount(1, $this->postedPayloads);

        $this->assertSame([
            'type' => 'HEADER',
            'format' => 'TEXT',
            'text' => 'Hello {{1}}',
            'example' => ['header_text' => ['Sample 1']],
        ], $this->postedPayloads[0]['components'][0]);
    }
}

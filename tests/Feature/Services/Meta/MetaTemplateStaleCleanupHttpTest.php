<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Meta;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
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

final class MetaTemplateStaleCleanupHttpTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function stale_template_cleanup_deletes_by_name_and_hsm_id_query_parameters_without_a_json_body(): void
    {
        $gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => 'waba_stale_contract',
            'meta_access_token' => 'meta_token_stale_contract',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
        ]);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'stale_template_name',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->meta_template_id = null;
        $template->save();

        Http::fake(static function (Request $request) {
            if ($request->method() === 'GET' && str_contains($request->url(), '/waba_stale_contract/message_templates')) {
                return Http::response([
                    'data' => [
                        ['id' => 'stale_meta_123', 'status' => 'REJECTED'],
                    ],
                ], 200);
            }

            if ($request->method() === 'GET' && str_contains($request->url(), '/stale_meta_123')) {
                return Http::response(['status' => 'REJECTED'], 200);
            }

            if ($request->method() === 'DELETE') {
                return Http::response([], 200);
            }

            if ($request->method() === 'POST') {
                return Http::response(['id' => 'new_meta_456', 'status' => 'PENDING'], 200);
            }

            return Http::response([], 404);
        });

        $context = new MetaContext($gym->id);
        $service = new MetaTemplateService($context, new MetaApiClient($context));

        $result = $service->submitTemplate($template);

        $this->assertTrue($result->success);

        Http::assertSent(static function (Request $request): bool {
            if ($request->method() !== 'DELETE' || ! str_contains($request->url(), '/waba_stale_contract/message_templates')) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['name'] ?? null) === 'stale_template_name'
                && ($query['hsm_id'] ?? null) === 'stale_meta_123'
                && ! str_contains($request->body(), 'stale_meta_123');
        });
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\TwilioWhatsAppProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class TemplateDeletionProviderContractTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.twilio.use_sandbox', false);
        Config::set('services.twilio.master_sid', 'ACmaster_contract');
        Config::set('services.twilio.master_token', 'master_token_contract');
    }

    #[Test]
    public function meta_provider_deletes_by_template_identifier_through_the_interface(): void
    {
        $gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => 'waba_contract_443',
            'meta_access_token' => 'meta_token_contract_443',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
        ]);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'payment_reminders',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->meta_template_id = 'meta_contract_443';
        $template->save();

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([], 200),
        ]);

        $provider = new MetaWhatsAppProvider($gym->id);
        $result = $provider->deleteTemplate($template);

        $this->assertTrue($result->success);

        Http::assertSent(static function (Request $request): bool {
            if ($request->method() !== 'DELETE' || ! str_contains($request->url(), '/waba_contract_443/message_templates')) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['name'] ?? null) === 'payment_reminders'
                && ($query['hsm_id'] ?? null) === 'meta_contract_443'
                && ! str_contains($request->body(), 'meta_contract_443');
        });
    }

    #[Test]
    public function twilio_provider_deletes_by_content_sid_through_the_interface(): void
    {
        $gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'twilio_account_sid' => 'ACsub_contract_443',
            'twilio_auth_token' => 'sub_token_contract_443',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
        ]);

        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'payment_reminders',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->twilio_template_sid = 'HX_contract_443';
        $template->save();

        Http::fake([
            'https://content.twilio.com/*' => Http::response('', 204),
        ]);

        $provider = new TwilioWhatsAppProvider($gym->id);
        $result = $provider->deleteTemplate($template);

        $this->assertTrue($result->success);

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'DELETE'
            && $request->url() === 'https://content.twilio.com/v1/Content/HX_contract_443');
    }
}

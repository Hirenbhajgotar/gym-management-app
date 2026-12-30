<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Meta;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Meta\MetaWebhookDiagnostics;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class MetaWebhookDiagnosticsSubscriptionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private function createWabaGym(?string $wabaId = '1090170190377580'): Gym
    {
        $gym = Gym::factory()->create();
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => $wabaId,
            'meta_access_token' => 'fake-token',
            'webhook_subscribed_at' => null,
        ]);

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => '1370412599482188',
            'phone_number' => '+918469290865',
            'country_code' => 'IN',
        ]);

        return $gym;
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $rows
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function findRow(array $rows, string $label): ?array
    {
        foreach ($rows as $row) {
            if ($row[0] === $label) {
                return $row;
            }
        }

        return null;
    }

    public function test_reports_subscribed_without_mutating_database(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = $this->createWabaGym();

        Http::fake([
            '*/1370412599482188/message_history*' => Http::response(['data' => []], 200),
            '*/1370412599482188*' => Http::response([
                'id' => '1370412599482188',
                'display_phone_number' => '+918469290865',
                'code_verification_status' => 'VERIFIED',
                'name_status' => 'APPROVED',
                'status' => 'CONNECTED',
            ], 200),
            '*/1090170190377580/subscribed_apps*' => Http::response([
                'data' => [
                    ['whatsapp_business_api_data' => ['id' => '847710218291131']],
                ],
            ], 200),
            '*/debug_token*' => Http::response(['data' => ['is_valid' => true, 'scopes' => ['whatsapp_business_management']]], 200),
        ]);

        $rows = resolve(MetaWebhookDiagnostics::class)->describe($gym->id);
        $row = $this->findRow($rows, 'META WABA SUBSCRIPTION');

        $this->assertNotNull($row);
        $this->assertSame('SUBSCRIBED', $row[1]);
        $this->assertNull(WhatsAppAccount::query()->where('gym_id', $gym->id)->value('webhook_subscribed_at'));
    }

    public function test_reports_not_subscribed_for_empty_or_other_app(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = $this->createWabaGym();

        Http::fake([
            '*/1370412599482188/message_history*' => Http::response(['data' => []], 200),
            '*/1370412599482188*' => Http::response([
                'id' => '1370412599482188',
                'display_phone_number' => '+918469290865',
                'code_verification_status' => 'VERIFIED',
                'name_status' => 'APPROVED',
                'status' => 'CONNECTED',
            ], 200),
            '*/1090170190377580/subscribed_apps*' => Http::response([
                'data' => [
                    ['whatsapp_business_api_data' => ['id' => '999999999999999']],
                ],
            ], 200),
            '*/debug_token*' => Http::response(['data' => ['is_valid' => true, 'scopes' => []]], 200),
        ]);

        $rows = resolve(MetaWebhookDiagnostics::class)->describe($gym->id);
        $row = $this->findRow($rows, 'META WABA SUBSCRIPTION');

        $this->assertNotNull($row);
        $this->assertSame('NOT SUBSCRIBED', $row[1]);
        $this->assertStringContainsString("whatsapp:subscribe-wabas --execute --gym={$gym->id}", $row[2]);
    }

    public function test_reports_error_on_api_failure(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = $this->createWabaGym();

        Http::fake([
            '*/1370412599482188/message_history*' => Http::response(['data' => []], 200),
            '*/1370412599482188*' => Http::response([
                'id' => '1370412599482188',
                'display_phone_number' => '+918469290865',
                'code_verification_status' => 'VERIFIED',
                'name_status' => 'APPROVED',
                'status' => 'CONNECTED',
            ], 200),
            '*/1090170190377580/subscribed_apps*' => Http::response([
                'error' => ['message' => 'Meta down'],
            ], 500),
            '*/debug_token*' => Http::response(['data' => ['is_valid' => true, 'scopes' => []]], 200),
        ]);

        $rows = resolve(MetaWebhookDiagnostics::class)->describe($gym->id);
        $row = $this->findRow($rows, 'META WABA SUBSCRIPTION');

        $this->assertNotNull($row);
        $this->assertSame('ERROR (HTTP 500)', $row[1]);
        $this->assertStringContainsString('Meta down', $row[2]);
    }

    public function test_reports_not_configured_when_waba_id_missing(): void
    {
        $gym = $this->createWabaGym(null);

        Http::fake([
            '*/1370412599482188/message_history*' => Http::response(['data' => []], 200),
            '*/1370412599482188*' => Http::response([
                'id' => '1370412599482188',
                'display_phone_number' => '+918469290865',
                'code_verification_status' => 'VERIFIED',
                'name_status' => 'APPROVED',
                'status' => 'CONNECTED',
            ], 200),
            '*/debug_token*' => Http::response(['data' => ['is_valid' => true, 'scopes' => []]], 200),
        ]);

        $rows = resolve(MetaWebhookDiagnostics::class)->describe($gym->id);
        $row = $this->findRow($rows, 'META WABA SUBSCRIPTION');

        $this->assertNotNull($row);
        $this->assertSame('NOT CONFIGURED', $row[1]);
    }
}

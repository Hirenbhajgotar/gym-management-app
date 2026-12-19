<?php

declare(strict_types=1);

namespace Tests\Feature\Services\WhatsApp;

use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppPhoneNumberTypesEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\BroadcastLimitResolver;
use App\Services\WhatsApp\BroadcastLimitSyncService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class BroadcastLimitSyncServiceTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function it_maps_finite_meta_tiers_to_recipient_budgets_and_records_the_meta_source(): void
    {
        $tiers = [
            'phone-50' => 'TIER_50',
            'phone-250' => 'TIER_250',
            'phone-1k' => 'TIER_1K',
            'phone-2k' => 'TIER_2K',
            'phone-10k' => 'TIER_10K',
            'phone-100k' => 'TIER_100K',
        ];

        Http::fake(function (Request $request) use ($tiers) {
            $phoneNumberId = basename((string) parse_url($request->url(), PHP_URL_PATH));

            return Http::response([
                'id' => $phoneNumberId,
                'whatsapp_business_manager_messaging_limit' => $tiers[$phoneNumberId],
            ]);
        });

        $service = new BroadcastLimitSyncService();

        $expectedAllowances = [
            'phone-50' => 50,
            'phone-250' => 250,
            'phone-1k' => 1000,
            'phone-2k' => 2000,
            'phone-10k' => 10000,
            'phone-100k' => 100000,
        ];

        foreach ($expectedAllowances as $phoneNumberId => $expectedAllowance) {
            $account = $this->wabaAccount($phoneNumberId, 'token-' . $phoneNumberId, [
                'broadcast_cooldown_minutes' => 25,
            ]);

            $result = $service->syncAccount($account);

            $this->assertTrue($result['success'], "Tier {$tiers[$phoneNumberId]} should sync.");
            $this->assertSame($expectedAllowance, $result['allowance']);

            $account->refresh();

            $this->assertSame($expectedAllowance, $account->broadcast_daily_limit);
            $this->assertSame(BroadcastLimitResolver::SOURCE_META, $account->broadcast_limit_source);
            $this->assertSame(25, $account->broadcast_cooldown_minutes, 'The sync must never write the cooldown.');
            $this->assertSame(
                WhatsAppMessagingLimitTierEnum::from($tiers[$phoneNumberId]),
                $account->provider_messaging_limit_tier,
            );
            $this->assertNotNull($account->provider_messaging_limit_tier_synced_at);
        }

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'phone-250')
            && str_contains($request->url(), 'fields=whatsapp_business_manager_messaging_limit')
            && in_array('Bearer token-phone-250', $request->header('Authorization'), true));
    }

    #[Test]
    public function it_maps_unlimited_to_the_no_cap_sentinel_and_untiered_to_provider_defaults(): void
    {
        config(['services.whatsapp.messaging_limit.unlimited_allowance' => 500000]);

        Http::fake(function (Request $request) {
            $phoneNumberId = basename((string) parse_url($request->url(), PHP_URL_PATH));

            return Http::response([
                'id' => $phoneNumberId,
                'whatsapp_business_manager_messaging_limit' => $phoneNumberId === 'phone-unlimited'
                    ? 'TIER_UNLIMITED'
                    : 'UNTIERED',
            ]);
        });

        $service = new BroadcastLimitSyncService();

        $unlimited = $this->wabaAccount('phone-unlimited', 'token-unlimited', [
            'broadcast_cooldown_minutes' => 15,
        ]);

        $unlimitedResult = $service->syncAccount($unlimited);

        $this->assertTrue($unlimitedResult['success']);
        $this->assertTrue($unlimitedResult['unlimited']);
        $this->assertSame(500000, $unlimitedResult['allowance']);

        $unlimited->refresh();
        $this->assertSame(500000, $unlimited->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $unlimited->broadcast_limit_source);
        $this->assertSame(15, $unlimited->broadcast_cooldown_minutes);
        $this->assertSame(WhatsAppMessagingLimitTierEnum::TIER_UNLIMITED, $unlimited->provider_messaging_limit_tier);
        $this->assertNotNull($unlimited->provider_messaging_limit_tier_synced_at);

        $untiered = $this->wabaAccount('phone-untiered', 'token-untiered', [
            'broadcast_daily_limit' => 250,
            'broadcast_cooldown_minutes' => 45,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $untieredResult = $service->syncAccount($untiered);

        $this->assertTrue($untieredResult['success']);
        $this->assertTrue($untieredResult['untiered']);

        $untiered->refresh();
        $this->assertNull($untiered->broadcast_daily_limit, 'An untiered response must fall back to provider defaults.');
        $this->assertSame(BroadcastLimitResolver::SOURCE_MANUAL, $untiered->broadcast_limit_source);
        $this->assertSame(45, $untiered->broadcast_cooldown_minutes);
        $this->assertSame(WhatsAppMessagingLimitTierEnum::UNTIERED, $untiered->provider_messaging_limit_tier);
        $this->assertNotNull($untiered->provider_messaging_limit_tier_synced_at);
    }

    #[Test]
    public function it_keeps_the_last_good_values_when_the_meta_api_fails_or_the_field_is_missing(): void
    {
        Http::fake(function (Request $request) {
            $phoneNumberId = basename((string) parse_url($request->url(), PHP_URL_PATH));

            if ($phoneNumberId === 'phone-failed') {
                return Http::response(['error' => ['message' => 'Error validating access token: Session has expired']], 401);
            }

            return Http::response(['id' => $phoneNumberId]);
        });

        $service = new BroadcastLimitSyncService();

        $failed = $this->wabaAccount('phone-failed', 'expired-token', [
            'broadcast_daily_limit' => 250,
            'broadcast_cooldown_minutes' => 30,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $failedResult = $service->syncAccount($failed);

        $this->assertFalse($failedResult['success']);
        $this->assertStringContainsString('expired', strtolower((string) $failedResult['error']));

        $failed->refresh();
        $this->assertSame(250, $failed->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $failed->broadcast_limit_source);
        $this->assertSame(30, $failed->broadcast_cooldown_minutes);

        $missingField = $this->wabaAccount('phone-missing-field', 'valid-token', [
            'broadcast_daily_limit' => 10000,
            'broadcast_cooldown_minutes' => 20,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $missingResult = $service->syncAccount($missingField);

        $this->assertFalse($missingResult['success']);
        $this->assertStringContainsString('whatsapp_business_manager_messaging_limit', (string) $missingResult['error']);

        $missingField->refresh();
        $this->assertSame(10000, $missingField->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $missingField->broadcast_limit_source);
        $this->assertSame(20, $missingField->broadcast_cooldown_minutes);
    }

    #[Test]
    public function it_reports_missing_waba_credentials_without_zeroing_the_allowance(): void
    {
        Http::fake();

        $gym = Gym::factory()->create();
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'waba_id' => null,
            'meta_access_token' => 'tenant-token',
            'broadcast_daily_limit' => 250,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $result = (new BroadcastLimitSyncService())->syncAccount($account);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('WABA', (string) $result['error']);

        $account->refresh();
        $this->assertSame(250, $account->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $account->broadcast_limit_source);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_never_writes_a_twilio_account(): void
    {
        Http::fake();

        $gym = Gym::factory()->create();
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 5,
            'broadcast_cooldown_minutes' => 20,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_MANUAL,
        ]);

        $result = (new BroadcastLimitSyncService())->syncAccount($account);

        $this->assertFalse($result['success']);
        $this->assertTrue($result['skipped']);

        $account->refresh();
        $this->assertSame(5, $account->broadcast_daily_limit);
        $this->assertSame(20, $account->broadcast_cooldown_minutes);
        $this->assertSame(BroadcastLimitResolver::SOURCE_MANUAL, $account->broadcast_limit_source);
        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function wabaAccount(string $phoneNumberId, string $token, array $attributes = []): WhatsAppAccount
    {
        $gym = Gym::factory()->create();

        $account = WhatsAppAccount::query()->create(array_merge([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'waba_id' => 'waba-' . $gym->id,
            'meta_access_token' => $token,
        ], $attributes));

        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+9198' . str_pad((string) $account->id, 8, '0', STR_PAD_LEFT),
            'waba_phone_number_id' => $phoneNumberId,
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        return $account->refresh();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppPhoneNumberTypesEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\BroadcastLimitResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class SyncBroadcastLimitsCommandTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function it_syncs_finite_unlimited_and_untiered_meta_tiers(): void
    {
        Http::fake(function (Request $request) {
            $phoneNumberId = basename((string) parse_url($request->url(), PHP_URL_PATH));

            $tiers = [
                'phone-250' => 'TIER_250',
                'phone-unlimited' => 'TIER_UNLIMITED',
                'phone-untiered' => 'UNTIERED',
            ];

            return Http::response([
                'id' => $phoneNumberId,
                'whatsapp_business_manager_messaging_limit' => $tiers[$phoneNumberId],
            ]);
        });

        $finite = $this->wabaAccount('phone-250', [
            'broadcast_cooldown_minutes' => 30,
        ]);

        $unlimited = $this->wabaAccount('phone-unlimited');

        $untiered = $this->wabaAccount('phone-untiered', [
            'broadcast_daily_limit' => 250,
            'broadcast_cooldown_minutes' => 45,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $this->artisan('whatsapp:sync-broadcast-limits')
            ->expectsOutputToContain('3 synced')
            ->assertExitCode(0);

        $finite->refresh();
        $this->assertSame(250, $finite->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $finite->broadcast_limit_source);
        $this->assertSame(30, $finite->broadcast_cooldown_minutes);

        $unlimited->refresh();
        $this->assertSame(
            (int) config('services.whatsapp.messaging_limit.unlimited_allowance'),
            $unlimited->broadcast_daily_limit
        );
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $unlimited->broadcast_limit_source);

        $untiered->refresh();
        $this->assertNull($untiered->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_MANUAL, $untiered->broadcast_limit_source);
        $this->assertSame(45, $untiered->broadcast_cooldown_minutes);

        Http::assertSentCount(3);
    }

    #[Test]
    public function it_keeps_last_good_values_and_reports_failure_when_the_provider_fails(): void
    {
        Http::fake(function (Request $request) {
            $phoneNumberId = basename((string) parse_url($request->url(), PHP_URL_PATH));

            if ($phoneNumberId === 'phone-expired') {
                return Http::response(['error' => ['message' => 'Error validating access token: Session has expired']], 401);
            }

            return Http::response(['error' => ['message' => 'Meta is unavailable']], 500);
        });

        $expired = $this->wabaAccount('phone-expired', [
            'broadcast_daily_limit' => 250,
            'broadcast_cooldown_minutes' => 30,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $apiFailure = $this->wabaAccount('phone-api-failure', [
            'broadcast_daily_limit' => 10000,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $missingCredentials = WhatsAppAccount::query()->create([
            'gym_id' => Gym::factory()->create()->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'waba_id' => null,
            'meta_access_token' => null,
            'broadcast_daily_limit' => 50,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ]);

        $this->artisan('whatsapp:sync-broadcast-limits')
            ->expectsOutputToContain('Broadcast limit sync complete: 0 synced, 3 failed')
            ->assertExitCode(1);

        $expired->refresh();
        $this->assertSame(250, $expired->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $expired->broadcast_limit_source);
        $this->assertSame(30, $expired->broadcast_cooldown_minutes);

        $apiFailure->refresh();
        $this->assertSame(10000, $apiFailure->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $apiFailure->broadcast_limit_source);

        $missingCredentials->refresh();
        $this->assertSame(50, $missingCredentials->broadcast_daily_limit);
        $this->assertSame(BroadcastLimitResolver::SOURCE_META, $missingCredentials->broadcast_limit_source);
    }

    #[Test]
    public function it_never_writes_twilio_accounts_or_calls_meta_for_them(): void
    {
        Http::fake();

        $gym = Gym::factory()->create();

        $twilio = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 5,
            'broadcast_cooldown_minutes' => 20,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_MANUAL,
        ]);

        $this->artisan('whatsapp:sync-broadcast-limits')
            ->assertExitCode(0);

        $twilio->refresh();
        $this->assertSame(5, $twilio->broadcast_daily_limit);
        $this->assertSame(20, $twilio->broadcast_cooldown_minutes);
        $this->assertSame(BroadcastLimitResolver::SOURCE_MANUAL, $twilio->broadcast_limit_source);
        $this->assertSame(
            5,
            resolve(BroadcastLimitResolver::class)->dailyAllowance($gym->id),
            'Twilio keeps its per-tenant override as the fallback allowance.'
        );
        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function wabaAccount(string $phoneNumberId, array $attributes = []): WhatsAppAccount
    {
        $gym = Gym::factory()->create();

        $account = WhatsAppAccount::query()->create(array_merge([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'waba_id' => 'waba-' . $gym->id,
            'meta_access_token' => 'token-' . $gym->id,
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

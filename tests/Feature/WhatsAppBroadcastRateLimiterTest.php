<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\BroadcastRateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppBroadcastRateLimiterTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected User $user;

    protected Gym $gym;

    protected BroadcastRateLimiter $rateLimiter;

    protected WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->firstOrCreate([
            'name' => DefaultRole::GYM_OWNER->value,
            'guard_name' => 'web',
        ]);

        $this->user = User::factory()->create()->assignRole(DefaultRole::GYM_OWNER->value);

        $this->gym = Gym::factory()->create();
        $this->user->gyms()->attach($this->gym);

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'is_active' => true,
        ]);

        $this->rateLimiter = resolve(BroadcastRateLimiter::class);
    }

    private function createBroadcast(): WhatsAppBroadcast
    {
        return WhatsAppBroadcast::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'title' => 'Test broadcast',
            'target_count' => 1,
            'status' => WhatsAppBroadcastStatusEnum::SENDING,
        ]);
    }

    public function test_allows_send_when_within_daily_limit(): void
    {
        $this->assertTrue($this->rateLimiter->canSend($this->gym->id));
    }

    public function test_blocks_send_when_daily_limit_exceeded(): void
    {
        $this->createBroadcast();
        $this->createBroadcast();

        $this->assertFalse($this->rateLimiter->canSend($this->gym->id));
    }

    public function test_returns_quota_usage(): void
    {
        $this->createBroadcast();

        $quota = $this->rateLimiter->getQuota($this->gym->id);

        $this->assertEquals(1, $quota['used']);
        $this->assertEquals(1, $quota['remaining']);
        $this->assertEquals(2, $quota['limit']);
    }

    public function test_quota_resets_daily(): void
    {
        $this->createBroadcast();

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subDay(),
        ]);

        $quota = $this->rateLimiter->getQuota($this->gym->id);

        $this->assertEquals(0, $quota['used']);
        $this->assertEquals(2, $quota['remaining']);
    }

    public function test_cooldown_active_after_recent_broadcast(): void
    {
        $this->createBroadcast();

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinutes(10),
        ]);

        $cooldown = $this->rateLimiter->getCooldown($this->gym->id);

        $this->assertNotNull($cooldown);
        $this->assertLessThanOrEqual(50, $cooldown);
    }

    public function test_no_cooldown_when_no_previous_broadcast(): void
    {
        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));
    }

    public function test_no_cooldown_after_one_hour(): void
    {
        $this->createBroadcast();

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinutes(70),
        ]);

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));
    }

    private function createAccount(
        ?string $provider,
        ?int $dailyLimit,
        ?int $cooldownMinutes,
        ?string $source = null,
    ): WhatsAppAccount {
        return WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => $provider,
            'broadcast_daily_limit' => $dailyLimit,
            'broadcast_cooldown_minutes' => $cooldownMinutes,
            'broadcast_limit_source' => $source,
        ]);
    }

    public function test_tenant_allowance_overrides_provider_default(): void
    {
        config([
            'app.whatsapp_broadcast_limits.providers.waba.daily_allowance' => 3,
            'app.whatsapp_broadcast_limits.providers.twilio.daily_allowance' => 7,
        ]);
        $this->createAccount(WhatsAppProviderTypeEnum::TWILIO->value, 5, null);

        $this->assertSame(5, $this->rateLimiter->getQuota($this->gym->id)['limit']);
    }

    public function test_provider_default_used_when_tenant_allowance_unset(): void
    {
        config(['app.whatsapp_broadcast_limits.providers.twilio.daily_allowance' => 7]);
        $this->createAccount(WhatsAppProviderTypeEnum::TWILIO->value, null, null);

        $this->assertSame(7, $this->rateLimiter->getQuota($this->gym->id)['limit']);
    }

    public function test_legacy_global_limit_is_final_fallback(): void
    {
        config([
            'app.whatsapp_broadcast_limits.providers.waba.daily_allowance' => null,
            'app.whatsapp_broadcast_limit_per_day' => 4,
        ]);

        $this->assertSame(4, $this->rateLimiter->getQuota($this->gym->id)['limit']);
    }

    public function test_tenant_cooldown_override_controls_the_window(): void
    {
        $this->createAccount(WhatsAppProviderTypeEnum::WABA->value, null, 30);
        $this->createBroadcast();

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinutes(10),
        ]);

        $cooldown = $this->rateLimiter->getCooldown($this->gym->id);
        $this->assertNotNull($cooldown);
        $this->assertEqualsWithDelta(20, $cooldown, 1);

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinutes(40),
        ]);

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));
    }

    public function test_provider_cooldown_default_when_tenant_unset(): void
    {
        config(['app.whatsapp_broadcast_limits.providers.twilio.cooldown_minutes' => 15]);
        $this->createAccount(WhatsAppProviderTypeEnum::TWILIO->value, null, null);
        $this->createBroadcast();

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinutes(10),
        ]);

        $cooldown = $this->rateLimiter->getCooldown($this->gym->id);
        $this->assertNotNull($cooldown);
        $this->assertEqualsWithDelta(5, $cooldown, 1);

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinutes(20),
        ]);

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));
    }

    public function test_zero_cooldown_allows_an_immediate_resend(): void
    {
        $this->createAccount(WhatsAppProviderTypeEnum::WABA->value, null, 0);
        $this->createBroadcast();

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));
        $this->assertTrue($this->rateLimiter->canSend($this->gym->id));
    }

    public function test_acquires_lock(): void
    {
        $this->assertTrue($this->rateLimiter->acquireLock($this->gym->id));
    }

    public function test_acquire_lock_blocks_concurrent(): void
    {
        $this->assertTrue($this->rateLimiter->acquireLock($this->gym->id));

        $this->assertFalse($this->rateLimiter->acquireLock($this->gym->id));
    }

    public function test_failed_or_cancelled_broadcast_does_not_trigger_cooldown_or_quota(): void
    {
        WhatsAppBroadcast::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'title' => 'Failed broadcast',
            'target_count' => 1,
            'status' => WhatsAppBroadcastStatusEnum::FAILED,
            'created_at' => now()->subMinutes(10),
        ]);

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));

        $quota = $this->rateLimiter->getQuota($this->gym->id);
        $this->assertEquals(0, $quota['used']);
        $this->assertTrue($this->rateLimiter->canSend($this->gym->id));
    }

    /**
     * @return array<string, array{0: WhatsAppBroadcastStatusEnum}>
     */
    public static function nonCountingStatuses(): array
    {
        return [
            'draft' => [WhatsAppBroadcastStatusEnum::DRAFT],
            'cancelled' => [WhatsAppBroadcastStatusEnum::CANCELLED],
            'failed' => [WhatsAppBroadcastStatusEnum::FAILED],
            'skipped' => [WhatsAppBroadcastStatusEnum::SKIPPED],
        ];
    }

    #[DataProvider('nonCountingStatuses')]
    public function test_non_counting_status_is_excluded_from_quota_and_cooldown(WhatsAppBroadcastStatusEnum $status): void
    {
        WhatsAppBroadcast::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'title' => 'Non-counting broadcast',
            'target_count' => 1,
            'status' => $status,
            'created_at' => now()->subMinutes(10),
        ]);

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));

        $quota = $this->rateLimiter->getQuota($this->gym->id);
        $this->assertEquals(0, $quota['used']);
        $this->assertTrue($this->rateLimiter->canSend($this->gym->id));
    }

    /**
     * @return array<string, array{0: WhatsAppBroadcastStatusEnum}>
     */
    public static function countingStatuses(): array
    {
        return [
            'sending' => [WhatsAppBroadcastStatusEnum::SENDING],
            'scheduled' => [WhatsAppBroadcastStatusEnum::SCHEDULED],
            'completed' => [WhatsAppBroadcastStatusEnum::COMPLETED],
        ];
    }

    #[DataProvider('countingStatuses')]
    public function test_counting_status_counts_toward_quota(WhatsAppBroadcastStatusEnum $status): void
    {
        WhatsAppBroadcast::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'title' => 'Counting broadcast',
            'target_count' => 1,
            'status' => $status,
        ]);

        $quota = $this->rateLimiter->getQuota($this->gym->id);
        $this->assertEquals(1, $quota['used']);
        $this->assertFalse($this->rateLimiter->canSend($this->gym->id));
    }
}

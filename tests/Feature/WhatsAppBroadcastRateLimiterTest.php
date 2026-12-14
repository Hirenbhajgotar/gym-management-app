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

    /**
     * @return array<string, array{0: WhatsAppBroadcastStatusEnum}>
     */
    public static function nonAttemptStatuses(): array
    {
        return [
            'scheduled' => [WhatsAppBroadcastStatusEnum::SCHEDULED],
            'skipped' => [WhatsAppBroadcastStatusEnum::SKIPPED],
            'cancelled' => [WhatsAppBroadcastStatusEnum::CANCELLED],
        ];
    }

    #[DataProvider('nonAttemptStatuses')]
    public function test_a_row_that_has_not_sent_does_not_start_the_cooldown(WhatsAppBroadcastStatusEnum $status): void
    {
        $broadcast = $this->createBroadcast();
        $broadcast->update(['status' => $status]);

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinute(),
        ]);

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));
    }

    public function test_a_future_scheduled_run_does_not_start_the_cooldown(): void
    {
        $broadcast = $this->createBroadcast();
        $broadcast->update(['status' => WhatsAppBroadcastStatusEnum::SCHEDULED]);

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'scheduled_at' => now()->addHours(2),
            'created_at' => now()->addHours(2),
        ]);

        $this->assertNull($this->rateLimiter->getCooldown($this->gym->id));
    }

    public function test_a_failed_attempt_starts_the_cooldown_but_not_the_daily_quota(): void
    {
        $broadcast = $this->createBroadcast();
        $broadcast->update(['status' => WhatsAppBroadcastStatusEnum::FAILED]);

        WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->update([
            'created_at' => now()->subMinutes(10),
        ]);

        $this->assertNotNull($this->rateLimiter->getCooldown($this->gym->id));
        $this->assertSame(0, $this->rateLimiter->getQuota($this->gym->id)['used']);
        $this->assertFalse($this->rateLimiter->canSend($this->gym->id));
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

    public function test_meta_recipient_budget_requires_enough_remaining_for_the_whole_target(): void
    {
        $this->createAccount(WhatsAppProviderTypeEnum::WABA->value, 49, 0, 'meta');

        $quota = $this->rateLimiter->getQuota($this->gym->id);
        $this->assertSame('recipients', $quota['basis']);
        $this->assertSame(49, $quota['remaining']);

        $this->assertFalse($this->rateLimiter->canSend($this->gym->id, 50));
        $this->assertTrue($this->rateLimiter->canSend($this->gym->id, 49));
        $this->assertTrue($this->rateLimiter->canSend($this->gym->id));
    }

    public function test_a_broadcast_count_tenant_keeps_the_any_remaining_slot_rule(): void
    {
        $this->createAccount(WhatsAppProviderTypeEnum::TWILIO->value, 2, 0);
        $this->createBroadcast();

        $this->assertTrue($this->rateLimiter->canSend($this->gym->id, 200));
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

    public function test_a_cancelled_broadcast_does_not_trigger_cooldown_or_quota(): void
    {
        WhatsAppBroadcast::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'title' => 'Cancelled broadcast',
            'target_count' => 1,
            'status' => WhatsAppBroadcastStatusEnum::CANCELLED,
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
     * @return array<string, array{0: WhatsAppBroadcastStatusEnum, 1: bool}>
     */
    public static function countingStatuses(): array
    {
        return [
            'sending' => [WhatsAppBroadcastStatusEnum::SENDING, false],
            'scheduled' => [WhatsAppBroadcastStatusEnum::SCHEDULED, true],
            'completed' => [WhatsAppBroadcastStatusEnum::COMPLETED, false],
        ];
    }

    #[DataProvider('countingStatuses')]
    public function test_counting_status_counts_toward_quota(WhatsAppBroadcastStatusEnum $status, bool $sendAllowed): void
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
        $this->assertSame($sendAllowed, $this->rateLimiter->canSend($this->gym->id));
    }
}

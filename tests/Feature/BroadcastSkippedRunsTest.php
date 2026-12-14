<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BroadcastRunSkipReasonEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppBillingModeEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use App\Services\WhatsApp\BroadcastOrchestrator;
use App\Services\WhatsApp\BroadcastRateLimiter;
use App\Services\WhatsApp\BroadcastSeriesService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

#[CoversClass(BroadcastOrchestrator::class)]
#[CoversClass(BroadcastSeriesService::class)]
final class BroadcastSkippedRunsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplate $template;

    private BroadcastSeries $series;

    private User $administrator;

    private User $creator;

    private User $unrelatedStaff;

    private BroadcastOrchestrator $orchestrator;

    private BroadcastRateLimiter $rateLimiter;

    protected function setUp(): void
    {
        parent::setUp();

        // No Queue::fake(): Filament's database notifications are queued, and
        // these tests assert the persisted notification rows.
        $this->travelTo(Carbon::parse('2026-12-11 09:00:00'));

        foreach (DefaultRole::elevatedRoleValues() as $roleName) {
            Role::query()->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }
        Role::query()->firstOrCreate(['name' => DefaultRole::MANAGER->value, 'guard_name' => 'web']);
        Role::query()->firstOrCreate(['name' => DefaultRole::RECEPTIONIST->value, 'guard_name' => 'web']);

        $this->gym = Gym::factory()->create();

        /** @var Role $adminRole */
        $adminRole = Role::query()->firstOrCreate(['name' => DefaultRole::ADMIN->value, 'guard_name' => 'web']);
        $adminRole->syncPermissions(Permission::query()
            ->where('name', 'view_any_broadcast_series')
            ->get());

        $this->administrator = User::factory()->create()->assignRole(DefaultRole::ADMIN->value);
        $this->administrator->gyms()->attach($this->gym);

        $this->creator = User::factory()->create()->assignRole(DefaultRole::MANAGER->value);
        $this->creator->gyms()->attach($this->gym);

        $this->unrelatedStaff = User::factory()->create()->assignRole(DefaultRole::RECEPTIONIST->value);
        $this->unrelatedStaff->gyms()->attach($this->gym);

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'display_name' => 'Daily Reminder',
            'is_active' => true,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        GymMember::factory()->count(3)->create(['gym_id' => $this->gym->id]);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $this->gym->id,
            'total_credits' => 100,
            'used_credits' => 0,
            'remaining_credits' => 100,
        ]);

        $this->series = BroadcastSeries::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'clock_times' => ['09:00'],
            'next_run_at' => now(),
            'created_by_user_id' => $this->creator->id,
        ]);

        $this->orchestrator = resolve(BroadcastOrchestrator::class);
        $this->rateLimiter = resolve(BroadcastRateLimiter::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function runData(): array
    {
        return [
            'template_id' => $this->template->id,
            'variables' => [],
            'schedule_type' => 'later',
            'scheduled_at' => now()->toDateTimeString(),
            'filters' => [],
        ];
    }

    /**
     * @return array{broadcast_series_id: int}
     */
    private function seriesContext(): array
    {
        return ['broadcast_series_id' => $this->series->id];
    }

    private function skippedRun(): WhatsAppBroadcast
    {
        /** @var WhatsAppBroadcast|null $run */
        $run = WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $this->series->id)
            ->where('scheduled_at', now()->toDateTimeString())
            ->first();

        $this->assertNotNull($run);

        return $run;
    }

    private function assertOutcomeNotification(User $user): void
    {
        $notification = $user->notifications()->first();

        $this->assertNotNull($notification, 'Expected an in-app notification for user ' . $user->id);
        $this->assertStringContainsString('skipped', (string) data_get($notification->data, 'body'));
    }

    public function test_a_series_run_is_skipped_while_a_previous_run_is_still_sending(): void
    {
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::SENDING,
            'created_at' => now()->subMinutes(2),
        ]);

        $before = $this->rateLimiter->getQuota($this->gym->id);

        $run = $this->orchestrator->createAndDispatch($this->runData(), $this->gym->id, [], $this->seriesContext());

        $this->assertSame(WhatsAppBroadcastStatusEnum::SKIPPED, $run->status);
        $this->assertSame(BroadcastRunSkipReasonEnum::PREVIOUS_RUN_SENDING->value, $run->skip_reason);
        $this->assertCount(0, $run->recipients);
        $this->assertSame(0, $run->credits_used);
        $this->assertSame($before['used'], $this->rateLimiter->getQuota($this->gym->id)['used']);
        $this->assertSame(100, WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->value('remaining_credits'));
        $this->assertOutcomeNotification($this->administrator);
        $this->assertOutcomeNotification($this->creator);
        $this->assertSame(1, $this->creator->notifications()->count());
        $this->assertSame(0, $this->unrelatedStaff->notifications()->count());
    }

    public function test_a_series_run_is_skipped_when_the_daily_broadcast_allowance_is_exhausted(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP->value,
            'broadcast_daily_limit' => 1,
            'broadcast_cooldown_minutes' => 0,
            'broadcast_limit_source' => 'manual',
        ]);
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
        ]);

        $before = $this->rateLimiter->getQuota($this->gym->id);
        $this->assertSame(0, $before['remaining']);

        $run = $this->orchestrator->createAndDispatch($this->runData(), $this->gym->id, [], $this->seriesContext());

        $this->assertSame(BroadcastRunSkipReasonEnum::DAILY_LIMIT_REACHED->value, $run->skip_reason);
        $this->assertSame($before['used'], $this->rateLimiter->getQuota($this->gym->id)['used']);
        $this->assertOutcomeNotification($this->administrator);
        $this->assertOutcomeNotification($this->creator);
    }

    public function test_a_series_run_is_skipped_when_the_meta_recipient_budget_is_exhausted(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP->value,
            'broadcast_daily_limit' => 2,
            'broadcast_cooldown_minutes' => 0,
            'broadcast_limit_source' => 'meta',
        ]);

        foreach (['+11110000001', '+11110000001', '+11110000002'] as $recipient) {
            WhatsAppUsageLog::query()->create([
                'gym_id' => $this->gym->id,
                'recipient' => $recipient,
                'status' => WhatsAppUsageLogStatusEnum::SENT,
                'sent_at' => now()->subHours(2),
            ]);
        }
        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'recipient' => '+11110000003',
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subHours(25),
        ]);

        $quota = $this->rateLimiter->getQuota($this->gym->id);
        $this->assertSame(2, $quota['used'], 'The rolling budget counts distinct recipients, not messages or broadcasts.');
        $this->assertSame(0, $quota['remaining']);

        $run = $this->orchestrator->createAndDispatch($this->runData(), $this->gym->id, [], $this->seriesContext());

        $this->assertSame(BroadcastRunSkipReasonEnum::RECIPIENT_BUDGET_EXHAUSTED->value, $run->skip_reason);
        $this->assertSame(2, $this->rateLimiter->getQuota($this->gym->id)['used']);
        $this->assertOutcomeNotification($this->administrator);
    }

    public function test_a_series_run_is_skipped_when_the_meta_budget_cannot_cover_the_audience(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP->value,
            'broadcast_daily_limit' => 2,
            'broadcast_cooldown_minutes' => 0,
            'broadcast_limit_source' => 'meta',
        ]);

        $quota = $this->rateLimiter->getQuota($this->gym->id);
        $this->assertSame(2, $quota['remaining']);

        $run = $this->orchestrator->createAndDispatch($this->runData(), $this->gym->id, [], $this->seriesContext());

        $this->assertSame(WhatsAppBroadcastStatusEnum::SKIPPED, $run->status);
        $this->assertSame(BroadcastRunSkipReasonEnum::RECIPIENT_BUDGET_EXHAUSTED->value, $run->skip_reason);
        $this->assertSame(3, $run->target_count, 'A partially funded audience is still an exhausted budget.');
        $this->assertCount(0, $run->recipients);
        $this->assertSame(0, $run->credits_used);
        $this->assertSame(0, $this->rateLimiter->getQuota($this->gym->id)['used']);
        $this->assertOutcomeNotification($this->administrator);
    }

    public function test_a_series_run_with_an_empty_audience_records_a_skip_instead_of_throwing(): void
    {
        GymMember::query()->where('gym_id', $this->gym->id)->delete();

        $run = $this->orchestrator->createAndDispatch($this->runData(), $this->gym->id, [], $this->seriesContext());

        $this->assertSame(WhatsAppBroadcastStatusEnum::SKIPPED, $run->status);
        $this->assertSame(BroadcastRunSkipReasonEnum::NO_RECIPIENTS->value, $run->skip_reason);
        $this->assertSame(0, $run->target_count);
        $this->assertCount(0, $run->recipients);
        $this->assertSame(0, $run->credits_used);
        $this->assertSame(0, $this->rateLimiter->getQuota($this->gym->id)['used']);
        $this->assertOutcomeNotification($this->administrator);
    }

    public function test_a_series_run_is_skipped_during_the_cooldown_window(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP->value,
            'broadcast_daily_limit' => 5,
            'broadcast_cooldown_minutes' => 60,
            'broadcast_limit_source' => 'manual',
        ]);
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'created_at' => now()->subMinutes(10),
        ]);

        $run = $this->orchestrator->createAndDispatch($this->runData(), $this->gym->id, [], $this->seriesContext());

        $this->assertSame(BroadcastRunSkipReasonEnum::COOLDOWN_ACTIVE->value, $run->skip_reason);
        $this->assertOutcomeNotification($this->administrator);
        $this->assertOutcomeNotification($this->creator);
    }

    public function test_a_series_run_is_skipped_when_the_credit_balance_cannot_cover_it(): void
    {
        $credit = WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->firstOrFail();
        assert($credit instanceof WhatsAppMessageCredit);
        $credit->update(['remaining_credits' => 0, 'used_credits' => 100]);

        $run = $this->orchestrator->createAndDispatch($this->runData(), $this->gym->id, [], $this->seriesContext());

        $this->assertSame(WhatsAppBroadcastStatusEnum::SKIPPED, $run->status);
        $this->assertSame(BroadcastRunSkipReasonEnum::INSUFFICIENT_CREDITS->value, $run->skip_reason);
        $this->assertCount(0, $run->recipients);
        $this->assertSame(100, (int) WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->value('used_credits'));
        $this->assertOutcomeNotification($this->administrator);
        $this->assertOutcomeNotification($this->creator);
    }

    public function test_generation_records_a_skipped_run_advances_the_series_and_does_not_repeat_the_slot(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP->value,
            'broadcast_daily_limit' => 1,
            'broadcast_cooldown_minutes' => 0,
            'broadcast_limit_source' => 'manual',
        ]);
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
        ]);

        $service = resolve(BroadcastSeriesService::class);

        $this->assertSame(1, $service->generateDueRuns());

        $run = $this->skippedRun();
        $this->assertSame(WhatsAppBroadcastStatusEnum::SKIPPED, $run->status);
        $this->assertSame(BroadcastRunSkipReasonEnum::DAILY_LIMIT_REACHED->value, $run->skip_reason);
        $this->assertSame('2026-12-12 09:00:00', $this->series->refresh()->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $this->series->status);
        $this->assertSame(1, $this->series->generated_runs);
        $this->assertSame(1, $this->rateLimiter->getQuota($this->gym->id)['used']);

        $this->assertSame(0, $service->generateDueRuns());
        $this->assertSame(1, WhatsAppBroadcast::query()->where('broadcast_series_id', $this->series->id)->count());
    }

    public function test_generation_does_not_create_a_second_skipped_run_for_a_slot_that_already_has_one(): void
    {
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'broadcast_series_id' => $this->series->id,
            'status' => WhatsAppBroadcastStatusEnum::SKIPPED,
            'skip_reason' => BroadcastRunSkipReasonEnum::COOLDOWN_ACTIVE->value,
            'scheduled_at' => now(),
        ]);

        $service = resolve(BroadcastSeriesService::class);

        $this->assertSame(1, $service->generateDueRuns());
        $this->assertSame(1, WhatsAppBroadcast::query()->where('broadcast_series_id', $this->series->id)->count());
        $this->assertSame('2026-12-12 09:00:00', $this->series->refresh()->next_run_at?->format('Y-m-d H:i:s'));
    }

    public function test_generation_advances_a_series_with_no_recipients_without_repeating_the_slot(): void
    {
        GymMember::query()->where('gym_id', $this->gym->id)->delete();

        $service = resolve(BroadcastSeriesService::class);

        $this->assertSame(1, $service->generateDueRuns());

        $run = $this->skippedRun();
        $this->assertSame(WhatsAppBroadcastStatusEnum::SKIPPED, $run->status);
        $this->assertSame(BroadcastRunSkipReasonEnum::NO_RECIPIENTS->value, $run->skip_reason);
        $this->assertSame(0, $run->target_count);
        $this->assertSame('2026-12-12 09:00:00', $this->series->refresh()->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $this->series->status);
        $this->assertSame(1, $this->series->generated_runs);

        $this->assertSame(0, $service->generateDueRuns(), 'The empty slot must not be retried.');
        $this->assertSame(1, WhatsAppBroadcast::query()->where('broadcast_series_id', $this->series->id)->count());
    }

    public function test_an_inactive_template_pauses_the_series_without_creating_a_run(): void
    {
        $this->template->update(['is_active' => false]);

        $service = resolve(BroadcastSeriesService::class);

        $this->assertSame(0, $service->generateDueRuns());

        $paused = $this->series->refresh();
        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $paused->status);
        $this->assertNull($paused->next_run_at);
        $this->assertIsString($paused->pause_reason);
        $this->assertStringContainsString('Daily Reminder', (string) $paused->pause_reason);
        $this->assertStringContainsString('deactivated', (string) $paused->pause_reason);
        $this->assertSame(0, WhatsAppBroadcast::query()->where('broadcast_series_id', $this->series->id)->count());
    }
}

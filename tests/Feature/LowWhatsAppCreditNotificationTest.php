<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Jobs\SendLowWhatsAppCreditNotificationJob;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppMessageCredit;
use App\Notifications\LowWhatsAppCreditNotification;
use App\Services\WhatsAppBillingService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class LowWhatsAppCreditNotificationTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_check_low_credits_queues_job_when_balance_is_low()
    {
        Queue::fake();

        [$gym] = $this->createGymWithOwner();

        $credit = WhatsAppMessageCredit::query()->create([
            'gym_id' => $gym->id,
            'total_credits' => 100,
            'used_credits' => 80,
            'remaining_credits' => 20, // 20 * 0.25 = $5.00
            'cost_per_message' => 0.15,
            'selling_price_per_msg' => 0.25,
            'is_low_credit_notified' => false,
        ]);

        Artisan::call('whatsapp:check-low-credits');

        Queue::assertPushed(SendLowWhatsAppCreditNotificationJob::class, function ($job) use ($credit) {
            return $job->credit->id === $credit->id;
        });
    }

    public function test_check_low_credits_does_not_queue_job_when_balance_is_over_5()
    {
        Queue::fake();

        [$gym] = $this->createGymWithOwner();

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gym->id,
            'total_credits' => 100,
            'used_credits' => 70,
            'remaining_credits' => 30, // 30 * 0.20 = $6.00
            'cost_per_message' => 0.15,
            'selling_price_per_msg' => 0.20,
            'is_low_credit_notified' => false,
        ]);

        Artisan::call('whatsapp:check-low-credits');

        Queue::assertNotPushed(SendLowWhatsAppCreditNotificationJob::class);
    }

    public function test_check_low_credits_skips_gyms_already_notified()
    {
        Queue::fake();

        [$gym] = $this->createGymWithOwner();

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $gym->id,
            'total_credits' => 100,
            'used_credits' => 90,
            'remaining_credits' => 10, // 10 * 0.25 = $2.50
            'cost_per_message' => 0.15,
            'selling_price_per_msg' => 0.25,
            'is_low_credit_notified' => true,
        ]);

        Artisan::call('whatsapp:check-low-credits');

        Queue::assertNotPushed(SendLowWhatsAppCreditNotificationJob::class);
    }

    public function test_check_low_credits_does_not_queue_job_when_low_balance_alerts_are_disabled()
    {
        Queue::fake();

        [$gym] = $this->createGymWithOwner();

        $this->setLowBalanceAlertsEnabled($gym, false);

        $credit = $this->createLowCredit($gym);

        Artisan::call('whatsapp:check-low-credits');

        Queue::assertNotPushed(SendLowWhatsAppCreditNotificationJob::class);
        $this->assertFalse($credit->fresh()->is_low_credit_notified);
    }

    public function test_check_low_credits_queues_job_when_low_balance_alerts_are_enabled()
    {
        Queue::fake();

        [$gym] = $this->createGymWithOwner();

        $this->setLowBalanceAlertsEnabled($gym, true);

        $credit = $this->createLowCredit($gym);

        Artisan::call('whatsapp:check-low-credits');

        Queue::assertPushed(SendLowWhatsAppCreditNotificationJob::class, function ($job) use ($credit) {
            return $job->credit->id === $credit->id;
        });
    }

    public function test_low_credit_job_suppresses_notification_when_low_balance_alerts_are_disabled()
    {
        Notification::fake();

        [$gym, $owner] = $this->createGymWithOwner();

        $this->setLowBalanceAlertsEnabled($gym, false);

        $credit = $this->createLowCredit($gym);

        (new SendLowWhatsAppCreditNotificationJob($credit))->handle();

        Notification::assertNotSentTo($owner, LowWhatsAppCreditNotification::class);
        $this->assertFalse($credit->fresh()->is_low_credit_notified);
    }

    public function test_low_credit_job_delivers_notification_when_low_balance_alerts_are_enabled()
    {
        Notification::fake();

        [$gym, $owner] = $this->createGymWithOwner();

        $this->setLowBalanceAlertsEnabled($gym, true);

        $credit = $this->createLowCredit($gym);

        (new SendLowWhatsAppCreditNotificationJob($credit))->handle();

        Notification::assertSentTo($owner, LowWhatsAppCreditNotification::class);
        $this->assertTrue($credit->fresh()->is_low_credit_notified);
    }

    public function test_low_credit_job_delivers_notification_when_low_balance_alert_setting_is_missing()
    {
        Notification::fake();

        [$gym, $owner] = $this->createGymWithOwner();

        GymSetting::query()->where('gym_id', $gym->id)->where('key', 'enable_low_balance_alerts')->delete();

        $credit = $this->createLowCredit($gym);

        (new SendLowWhatsAppCreditNotificationJob($credit))->handle();

        Notification::assertSentTo($owner, LowWhatsAppCreditNotification::class);
        $this->assertTrue($credit->fresh()->is_low_credit_notified);
    }

    /**
     * @return array{0: Gym, 1: User}
     */
    private function createGymWithOwner(): array
    {
        $gym = Gym::factory()->create();

        resolve(PermissionRegistrar::class)->setPermissionsTeamId($gym->id);

        Role::query()->firstOrCreate([
            'name' => DefaultRole::GYM_OWNER->value,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);

        $owner = User::factory()->create()->assignRole(DefaultRole::GYM_OWNER->value);
        $gym->users()->attach($owner->id, ['role' => DefaultRole::GYM_OWNER->value, 'active' => true]);

        return [$gym, $owner];
    }

    private function setLowBalanceAlertsEnabled(Gym $gym, bool $enabled): void
    {
        GymSetting::query()->updateOrCreate(
            ['gym_id' => $gym->id, 'key' => 'enable_low_balance_alerts'],
            ['value' => $enabled, 'type' => 'boolean'],
        );
    }

    private function createLowCredit(Gym $gym): WhatsAppMessageCredit
    {
        return WhatsAppMessageCredit::query()->create([
            'gym_id' => $gym->id,
            'total_credits' => 100,
            'used_credits' => 80,
            'remaining_credits' => 20,
            'cost_per_message' => 0.15,
            'selling_price_per_msg' => 0.25,
            'is_low_credit_notified' => false,
        ]);
    }

    public function test_is_low_credit_notified_flag_is_correctly_reset_upon_manual_adjustment()
    {
        $gym = Gym::factory()->create();

        $credit = WhatsAppMessageCredit::query()->create([
            'gym_id' => $gym->id,
            'total_credits' => 10,
            'used_credits' => 0,
            'remaining_credits' => 10,
            'cost_per_message' => 0.15,
            'selling_price_per_msg' => 0.25,
            'is_low_credit_notified' => true,
        ]);

        // Add credits via service
        $service = resolve(WhatsAppBillingService::class);
        $service->adjustCredits($gym->id, 100, 'Manual Adjustment');

        $credit->refresh();

        // 110 credits * 0.25 = $27.50 (> $5.00) so it should reset
        $this->assertFalse($credit->is_low_credit_notified);
    }
}

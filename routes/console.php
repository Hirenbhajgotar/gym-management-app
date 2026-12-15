<?php

declare(strict_types=1);

use App\Jobs\ScheduledReportJob;
use App\Jobs\SubscriptionRenewalJob;
use App\Models\ScheduledReport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup Schedule using spatie/laravel-backup
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:run')->dailyAt('01:00');

// Error Schedule
Schedule::command('errors:clean-resolved')->dailyAt('01:00');

// Notification Schedule
Schedule::command('notification:send-subscription-expiry-alerts')->dailyAt('09:00');

// Run subscription renewal job daily at 2 AM
Schedule::job(SubscriptionRenewalJob::class)->dailyAt('02:00');

// Clean invalid exports weekly
Schedule::command('exports:clean-invalid')->weekly();

// Send followup reminders daily
Schedule::command('followups:send-reminders')->daily();

// Send pending lead reminders daily
Schedule::command('leads:send-pending-reminders')
    ->daily()
    ->withoutOverlapping(1440)
    ->onOneServer();

// Cleanup soft-deleted templates older than 30 days
Schedule::command('app:cleanup-whatsapp-templates')->dailyAt('04:00');

// Process scheduled WhatsApp broadcasts every minute
Schedule::command('whatsapp:process-scheduled')
    ->everyTwoMinutes()
    ->withoutOverlapping();

// Generate scheduled runs for due broadcast series every five minutes. The
// durable next-run timestamp is the only recurrence state; no delayed jobs.
Schedule::command('whatsapp:generate-series-runs')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Check for gyms with low WhatsApp credits daily at 8 AM
Schedule::command('whatsapp:check-low-credits')->dailyAt('08:00');

// Auto checkout gym members and trainers attendance daily at 11 PM and 1 AM
Schedule::command('attendance:auto-checkout')->twiceDailyAt(23, 1);

// Check for expired memberships daily
Schedule::command('gym:check-membership-expiry')
    ->daily()
    ->withoutOverlapping(60)
    ->onOneServer();

// Reconcile completed subscription payments that were never provisioned
// (e.g. webhook listener failed, queue down). Catches orphans quickly.
Schedule::command('app:reconcile-subscriptions')
    ->everyTenMinutes()
    ->withoutOverlapping(10)  // 10 min lock
    ->onOneServer();

// Clean deleted gym owners daily
Schedule::command('owners:clean-deleted')->dailyAt('02:00');

// Re-dispatch Twilio releases left pending or failed after a tenant deletion
Schedule::command('whatsapp:release-pending-accounts')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Clean old converted and lost leads older than 2 months
Schedule::command('leads:cleanup-old')->dailyAt('02:00');

// Prune stale models daily (e.g. RequestContact submissions older than 180 days)
Schedule::command('model:prune')->daily();

// Send birthday notifications daily at 7 AM
Schedule::command('notification:send-birthday-notifications')->dailyAt('07:00');

// Process Scheduled Reports
Schedule::call(function () {
    $currentHeight = now()->format('H:i:00');

    // Find active reports scheduled for now
    $reports = ScheduledReport::query()->where('is_active', true)
        ->where('scheduled_time', $currentHeight)
        ->get();

    foreach ($reports as $report) {
        $shouldRun = match ($report->frequency) {
            'daily' => true,
            'weekly' => now()->isMonday(),
            'monthly' => now()->day === 1,
            default => false,
        };

        if ($shouldRun) {
            dispatch(new ScheduledReportJob($report));
        }
    }
})->everyTenMinutes();

// Temporary comment to fix the sitemap issue
// Generate sitemap daily at midnight
// Schedule::command('sitemap:generate')->dailyAt('00:00');

// Sync WABA status twice daily at 3am and 3pm
Schedule::command('whatsapp:sync-waba-status')->twiceDailyAt(3, 15);

// Sync each Meta WABA tenant's messaging-limit tier into its broadcast
// allowance. Twilio tenants are never written, and a provider failure keeps
// the last good allowance.
Schedule::command('whatsapp:sync-broadcast-limits')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();

// Import templates for gyms daily at 11:22pm
Schedule::command('whatsapp:import-templates')
    ->dailyAt('23:22')
    ->withoutOverlapping(10)  // 10 min lock
    ->onOneServer();

Schedule::command('notification:send-membership-expiry-alerts')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onOneServer();

// 30 min lock comfortably exceeds a worst-case run: the batch archives in
// chunks of 100 with a row lock per member, so a very large gym roster can
// outlive the default expiry and must not be overlapped by a second start.
Schedule::command('app:archive-inactive-gym-members')
    ->dailyAt('23:00')
    ->withoutOverlapping(30)
    ->onOneServer();

// Monitor biometric device heartbeats and detect offline deadman switches
Schedule::command('biometrics:check-health')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

// Erase terminal credentials as soon as membership_end passes. The terminal's
// "Verified" verdict is local to the device, so the server-side denial alone
// cannot stop it — only a delivered user_delete can. This frequent, grace-free
// sweep complements the daily retry net above.
Schedule::command('app:cleanup-expired-device-members')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// Reclaim stale ADMS device commands whose lease expired without acknowledgement
Schedule::command('app:reclaim-stale-device-commands')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

// Reconcile and retry pending biometric deletions for active devices and cloud providers
Schedule::command('biometrics:reconcile-pending-deletions')
    ->hourly()
    ->withoutOverlapping(15)
    ->onOneServer();

// Purge superseded biometric templates older than 30 days daily at 4 AM
Schedule::command('biometrics:cleanup-superseded-templates')
    ->dailyAt('04:00')
    ->withoutOverlapping()
    ->onOneServer();

// Reconcile Synced and active biometric templates lacking terminal user_add commands daily at 5 AM
Schedule::command('biometrics:reconcile-enrollments')
    ->dailyAt('05:00')
    ->withoutOverlapping()
    ->onOneServer();

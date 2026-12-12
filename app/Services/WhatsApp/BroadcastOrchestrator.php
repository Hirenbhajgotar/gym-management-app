<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\BroadcastRunSkipReasonEnum;
use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Jobs\SendBroadcastJob;
use App\Models\GymMember;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BroadcastOrchestrator
{
    public function __construct(
        private BroadcastRateLimiter $rateLimiter
    ) {}

    /**
     * Create a broadcast and dispatch it (or schedule it).
     *
     * @param  array<string, mixed>  $data  Template, variables, recipient/schedule config
     * @param  int[]  $selectedMemberIds  Pre-filtered member IDs (for 'filtered' recipient type)
     * @param  array{broadcast_series_id?: int}|null  $seriesContext  Series context for a generated run
     *
     * @throws Exception On any validation failure
     */
    public function createAndDispatch(
        array $data,
        int $gymId,
        array $selectedMemberIds = [],
        ?array $seriesContext = null,
    ): WhatsAppBroadcast {
        $lock = Cache::lock("broadcast-rate-{$gymId}", 10);

        throw_unless($lock->get(), Exception::class, 'Unable to send broadcast at this time. Please try again.');

        try {
            throw_if(config('services.twilio.use_sandbox', false), Exception::class, 'Broadcasts are disabled in sandbox mode. Please disable sandbox mode to send broadcasts.');

            $templateId = $data['template_id'] ?? null;
            $variables = $data['variables'] ?? [];
            $scheduleType = $data['schedule_type'] ?? 'now';
            $scheduledAt = $data['scheduled_at'] ?? null;
            $filters = $data['filters'] ?? [];
            $creditsDeducted = false;
            $seriesId = $this->seriesIdFromContext($seriesContext);

            /** @var WhatsAppTemplate|null $template */
            $template = WhatsAppTemplate::query()->where('gym_id', $gymId)->isActive()->approved()->find($templateId);

            throw_unless($template, Exception::class, 'Please select a template');

            assert($template instanceof WhatsAppTemplate);

            // Re-derive the eligible audience from the filter criteria on the
            // server side, then constrain the client-supplied selection to that
            // set. This prevents a crafted request from targeting members that
            // fall outside the applied audience filters.
            /** @var array<string, mixed> $filtersArray */
            $filtersArray = is_array($filters) ? $filters : [];
            $allowedMemberIds = BroadcastMemberQuery::build($gymId, $filtersArray)->pluck('id')->toArray();

            if (filled($selectedMemberIds)) {
                $selectedMemberIds = array_values(array_intersect($selectedMemberIds, $allowedMemberIds));
            } else {
                $selectedMemberIds = $allowedMemberIds;
            }

            $targetCount = count($selectedMemberIds);

            if ($targetCount === 0) {
                if ($seriesId !== null) {
                    return $this->createSkippedRun(
                        $gymId,
                        $template,
                        $seriesId,
                        (string) ($scheduledAt ?? now()->toDateTimeString()),
                        0,
                        BroadcastRunSkipReasonEnum::NO_RECIPIENTS,
                        $variables,
                        $filters,
                    );
                }

                throw new Exception('Please select at least one member from the filtered results.');
            }

            if ($seriesId !== null && WhatsAppBroadcast::query()
                ->where('gym_id', $gymId)
                ->where('status', WhatsAppBroadcastStatusEnum::SENDING->value)
                ->exists()) {
                return $this->createSkippedRun(
                    $gymId,
                    $template,
                    $seriesId,
                    (string) ($scheduledAt ?? now()->toDateTimeString()),
                    $targetCount,
                    BroadcastRunSkipReasonEnum::PREVIOUS_RUN_SENDING,
                    $variables,
                    $filters,
                );
            }

            if (! $this->rateLimiter->canSend($gymId, $targetCount)) {
                $quota = $this->rateLimiter->getQuota($gymId);
                $cooldown = $this->rateLimiter->getCooldown($gymId);

                $quotaLimit = isset($quota['limit']) && is_scalar($quota['limit']) ? (string) $quota['limit'] : '0';
                $remaining = is_numeric($quota['remaining'] ?? null) ? (int) $quota['remaining'] : 0;
                $basis = is_string($quota['basis'] ?? null) ? $quota['basis'] : 'broadcasts';
                $recipientBudgetShortfall = $basis === 'recipients' && $remaining < $targetCount;

                if ($seriesId !== null) {
                    $reason = $recipientBudgetShortfall
                        ? BroadcastRunSkipReasonEnum::RECIPIENT_BUDGET_EXHAUSTED
                        : ($remaining <= 0
                            ? BroadcastRunSkipReasonEnum::DAILY_LIMIT_REACHED
                            : BroadcastRunSkipReasonEnum::COOLDOWN_ACTIVE);

                    return $this->createSkippedRun(
                        $gymId,
                        $template,
                        $seriesId,
                        (string) ($scheduledAt ?? now()->toDateTimeString()),
                        $targetCount,
                        $reason,
                        $variables,
                        $filters,
                    );
                }

                if ($recipientBudgetShortfall) {
                    throw new Exception('Meta\'s 24-hour recipient budget allows ' . number_format($remaining) . ' more recipient(s); this send needs ' . number_format($targetCount) . '. Adjust the audience or try again after the window resets.');
                }

                throw_if($remaining <= 0, Exception::class, 'Daily broadcast limit reached. You can send a maximum of ' . $quotaLimit . ' broadcasts per day. Try again tomorrow.');

                $gapMinutes = $this->rateLimiter->getCooldownMinutes($gymId);

                throw_if($cooldown !== null, Exception::class, "Please wait {$cooldown} more minute(s) before sending another broadcast. Minimum gap is {$gapMinutes} minutes between broadcasts.");

                throw new Exception('Unable to send broadcast at this time. Please try again.');
            }

            $isSelfManagedBillingMode = WhatsAppAccount::query()
                ->where('gym_id', $gymId)
                ->selfManageBillingMode()
                ->exists();

            return DB::transaction(function () use (
                $isSelfManagedBillingMode,
                $gymId,
                $targetCount,
                &$creditsDeducted,
                $templateId,
                $template,
                $variables,
                $filters,
                $scheduleType,
                $scheduledAt,
                $selectedMemberIds,
                $seriesContext,
                $seriesId
            ) {
                if (! $isSelfManagedBillingMode) {
                    // === Upfront credit deduction ===
                    // Deduct all required credits atomically within a lock-protected
                    // transaction to prevent race conditions across concurrent broadcasts.
                    /** @var WhatsAppMessageCredit|null $creditRecord */
                    $creditRecord = WhatsAppMessageCredit::query()->where('gym_id', $gymId)
                        ->lockForUpdate()
                        ->first();

                    if (! $creditRecord || ! $creditRecord->canSendMessage($targetCount)) {
                        if ($seriesId !== null) {
                            return $this->createSkippedRun(
                                $gymId,
                                $template,
                                $seriesId,
                                (string) ($scheduledAt ?? now()->toDateTimeString()),
                                $targetCount,
                                BroadcastRunSkipReasonEnum::INSUFFICIENT_CREDITS,
                                $variables,
                                $filters,
                            );
                        }

                        throw new Exception('Insufficient credits. You need ' . number_format($targetCount) . ' credits.');
                    }

                    // Handle welcome credits first, then bulk deduction
                    $welcomeAvailable = $creditRecord->getWelcomeCreditsRemaining();

                    $welcomeToUse = 0;
                    if ($welcomeAvailable > 0) {
                        $welcomeToUse = min($welcomeAvailable, $targetCount);
                        $creditRecord->increment('welcome_credits_used', $welcomeToUse);
                    }
                    $paidToDeduct = max(0, $targetCount - $welcomeToUse);
                    DB::table('whatsapp_message_credits')
                        ->where('gym_id', $gymId)
                        ->update([
                            'used_credits' => DB::raw('used_credits + ' . $paidToDeduct),
                            'remaining_credits' => DB::raw('remaining_credits - ' . $targetCount),
                            'last_used_at' => now(),
                        ]);

                    $creditsDeducted = true;
                }

                /** @var WhatsAppBroadcast $broadcast */
                $broadcast = WhatsAppBroadcast::query()->create([
                    'gym_id' => $gymId,
                    'whatsapp_template_id' => $templateId,
                    'broadcast_series_id' => $this->seriesIdFromContext($seriesContext),
                    'title' => 'Broadcast: ' . $template->display_name,
                    'target_filters' => $filters,
                    'target_count' => $targetCount,
                    'credits_used' => $targetCount,
                    'credits_deducted_upfront' => $creditsDeducted,
                    'status' => $scheduleType === 'now' ? 'sending' : 'scheduled',
                    'scheduled_at' => $scheduleType === 'later' ? $scheduledAt : null,
                    'message_variables' => $variables,
                ]);

                $memberQuery = GymMember::query()->where('gym_id', $gymId)->whatsappMarketingAllowed()->whereNotNull('phone')->where('phone', '!=', '')->whereIn('id', $selectedMemberIds);

                $now = now();

                $memberQuery->chunk(500, function (Collection $members) use ($broadcast, $now): void {
                    $recipients = [];

                    /** @var GymMember $member */
                    foreach ($members as $member) {
                        if (blank($member->phone)) {
                            continue;
                        }

                        $recipients[] = [
                            'whatsapp_broadcast_id' => $broadcast->id,
                            'member_id' => $member->id,
                            'phone_number' => $member->phone,
                            'member_name' => $member->name ?? 'Member',
                            'status' => WhatsAppBroadcastRecipientStatusEnum::PENDING->value,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if (filled($recipients)) {
                        WhatsAppBroadcastRecipient::query()->insert($recipients);
                    }
                });

                // Dispatch job for immediate broadcasts
                // after_commit is enabled in config/queue.php
                if ($scheduleType === 'now') {
                    dispatch(new SendBroadcastJob($broadcast->id, $gymId, skipCreditDeduction: $creditsDeducted));
                }

                return $broadcast;
            }, 5);
        } finally {
            $lock->release();
        }
    }

    /**
     * Record a gate rejection for a generated series run without reserving
     * credits, creating recipients or dispatching a job. The row keeps the
     * due slot so the series can advance without replaying it.
     *
     * A generated series run also uses this path when a previous run for the
     * same gym is still sending; direct sends keep their existing behaviour.
     */
    private function createSkippedRun(
        int $gymId,
        WhatsAppTemplate $template,
        int $seriesId,
        string $scheduledAt,
        int $targetCount,
        BroadcastRunSkipReasonEnum $reason,
        mixed $variables,
        mixed $filters,
    ): WhatsAppBroadcast {
        /** @var WhatsAppBroadcast $run */
        $run = WhatsAppBroadcast::query()->create([
            'gym_id' => $gymId,
            'whatsapp_template_id' => $template->id,
            'broadcast_series_id' => $seriesId,
            'title' => 'Broadcast: ' . $template->display_name,
            'target_filters' => is_array($filters) ? $filters : [],
            'target_count' => $targetCount,
            'scheduled_at' => $scheduledAt,
            'credits_used' => 0,
            'credits_deducted_upfront' => false,
            'message_variables' => is_array($variables) ? $variables : [],
        ]);

        $run->markAsSkipped($reason);

        resolve(BroadcastRunNotifier::class)->notifySkipped($run, $reason);

        return $run;
    }

    /**
     * @param  array{broadcast_series_id?: int}|null  $seriesContext
     */
    private function seriesIdFromContext(?array $seriesContext): ?int
    {
        $seriesId = $seriesContext['broadcast_series_id'] ?? null;

        return is_numeric($seriesId) ? (int) $seriesId : null;
    }
}

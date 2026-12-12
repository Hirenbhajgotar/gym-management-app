<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Models\BroadcastSeries;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppTemplate;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Owns the recurrence rules for broadcast series.
 *
 * A series is a standing instruction stored as durable state. The generator
 * command only selects series whose next-run timestamp is due; it never queues
 * a delayed job, so a queue purge or restart cannot silently stop a series.
 * Every generated run is created through {@see BroadcastOrchestrator}, which
 * keeps audience resolution, credit reservation and the send gate in one path.
 *
 * Cadence anchors are encoded in the series' anchor date: a weekly series uses
 * the anchor's ISO weekday, a monthly series its day of month, and a yearly
 * series its month and day. Short months and non-leap Februaries are clamped to
 * the last day of the month so a run is never silently dropped.
 */
class BroadcastSeriesService
{
    public function __construct(
        private BroadcastOrchestrator $orchestrator,
        private BroadcastRunNotifier $notifier
    ) {}

    /**
     * Create an active series for any supported cadence and resolve its first
     * matching clock slot.
     *
     * Creating a series never creates a broadcast, dispatches a job or touches
     * credits: the allowance is consumed only when a due slot generates a run.
     *
     * @param  array<string, mixed>  $data
     * @param  int[]  $selectedMemberIds
     *
     * @throws Exception On invalid template, cadence, anchor, clock time, bound or audience
     */
    public function createSeries(array $data, int $gymId, array $selectedMemberIds = []): BroadcastSeries
    {
        $templateId = $data['template_id'] ?? null;

        /** @var WhatsAppTemplate|null $template */
        $template = WhatsAppTemplate::query()
            ->where('gym_id', $gymId)
            ->isActive()
            ->approved()
            ->find($templateId);

        throw_unless($template, Exception::class, 'Please select an approved template');

        $cadence = $this->resolveCadence($data['cadence'] ?? null);

        $clockTimes = $this->normalizeClockTimes($data);

        $audienceMode = $this->resolveAudienceMode($data['audience_mode'] ?? null);

        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
        $memberIds = $this->normalizeMemberIds($selectedMemberIds);

        if ($audienceMode === BroadcastAudienceModeEnum::MEMBER) {
            $filters = ['member_ids' => $memberIds];

            throw_if($memberIds === [], Exception::class, 'Select at least one member for the series audience');
        }

        $maxRuns = $this->normalizeMaxRuns($data);
        $endDate = $this->normalizeEndDate($data);

        $creatorId = auth()->id();
        $now = now();
        $anchorDate = $this->resolveAnchorDate($cadence, $data, $now);
        $firstSlot = $this->nextSlotAfter($clockTimes, $now, $cadence, $anchorDate);
        $completed = $this->seriesHasReachedItsEnd(0, $firstSlot, $maxRuns, $endDate);

        /** @var BroadcastSeries $series */
        $series = BroadcastSeries::query()->create([
            'gym_id' => $gymId,
            'created_by_user_id' => is_numeric($creatorId) ? (int) $creatorId : null,
            'whatsapp_template_id' => $template->id,
            'template_display_name' => $template->display_name,
            'template_variables' => is_array($data['variables'] ?? null) ? $data['variables'] : [],
            'audience_mode' => $audienceMode,
            'target_filters' => $filters,
            'selected_member_ids' => $audienceMode === BroadcastAudienceModeEnum::MEMBER ? $memberIds : null,
            'cadence' => $cadence,
            'anchor_date' => $anchorDate?->toDateString(),
            'clock_times' => $clockTimes,
            'next_run_at' => $completed ? null : $firstSlot,
            'end_date' => $endDate?->toDateString(),
            'max_runs' => $maxRuns,
            'generated_runs' => 0,
            'status' => $completed ? BroadcastSeriesStatusEnum::COMPLETED : BroadcastSeriesStatusEnum::ACTIVE,
            'pause_reason' => null,
        ]);

        return $series;
    }

    /**
     * Create a daily series. Kept for callers that only need the original
     * daily path; it delegates to {@see createSeries()}.
     *
     * @param  array<string, mixed>  $data
     * @param  int[]  $selectedMemberIds
     *
     * @throws Exception
     */
    public function createDailySeries(array $data, int $gymId, array $selectedMemberIds = []): BroadcastSeries
    {
        $data['cadence'] = BroadcastSeriesCadenceEnum::DAILY;

        return $this->createSeries($data, $gymId, $selectedMemberIds);
    }

    /**
     * Pause a series and cancel the runs that were already created but have
     * not been dispatched. Cancelling uses the broadcast model's own helper so
     * upfront credits are refunded through the existing idempotent path.
     *
     * No audience, template or recurrence rule is rewritten here: pausing only
     * removes the queued sends and stops the generator from selecting the row.
     */
    public function pause(BroadcastSeries $series): BroadcastSeries
    {
        return DB::transaction(function () use ($series): BroadcastSeries {
            /** @var BroadcastSeries|null $locked */
            $locked = BroadcastSeries::query()->whereKey($series->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->isActive()) {
                return $locked ?? $series;
            }

            $this->cancelScheduledRuns($locked);
            $locked->update([
                'status' => BroadcastSeriesStatusEnum::PAUSED,
                'next_run_at' => null,
                'pause_reason' => null,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Resume a paused series from the current date. The stale next-run stamp
     * is deliberately discarded: the next slot is resolved again from now so
     * a long pause cannot replay slots that are already in the past.
     *
     * A template that is deleted, deactivated or no longer approved keeps the
     * series paused and stores the current problem, because resuming would
     * only generate a run that the orchestrator cannot send.
     */
    public function resume(BroadcastSeries $series): BroadcastSeries
    {
        return DB::transaction(function () use ($series): BroadcastSeries {
            /** @var BroadcastSeries|null $locked */
            $locked = BroadcastSeries::query()->whereKey($series->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->status !== BroadcastSeriesStatusEnum::PAUSED) {
                return $locked ?? $series;
            }

            [$template, $problem] = $this->templateProblem($locked);

            if ($problem !== null) {
                $this->pauseForTemplateProblem($locked, $template, $problem);

                return $locked->refresh();
            }

            $locked->update([
                'status' => BroadcastSeriesStatusEnum::ACTIVE,
                'pause_reason' => null,
            ]);

            return $this->regenerateFutureRuns($locked->refresh());
        });
    }

    /**
     * Cancel a series outright. Cancelled series are terminal: resume() will
     * not reactivate them, and the generator never selects them.
     */
    public function cancel(BroadcastSeries $series): BroadcastSeries
    {
        return DB::transaction(function () use ($series): BroadcastSeries {
            /** @var BroadcastSeries|null $locked */
            $locked = BroadcastSeries::query()->whereKey($series->getKey())->lockForUpdate()->first();

            if ($locked === null || in_array($locked->status, [
                BroadcastSeriesStatusEnum::CANCELLED,
                BroadcastSeriesStatusEnum::COMPLETED,
            ], true)) {
                return $locked ?? $series;
            }

            $this->cancelScheduledRuns($locked);
            $locked->update([
                'status' => BroadcastSeriesStatusEnum::CANCELLED,
                'next_run_at' => null,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Change only the timing knobs of a series: cadence, cadence anchor, clock
     * times and the end bounds. Audience and template are intentionally absent
     * from the accepted keys: an active series must keep the audience and
     * template it was created with. Stale scheduled runs are refunded and
     * removed, then the next slot is rebuilt from the next matching slot.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Exception On invalid cadence, anchor, clock time, bound or terminal series status
     */
    public function editTiming(BroadcastSeries $series, array $data): BroadcastSeries
    {
        $clockTimes = $this->normalizeClockTimes($data);
        $endDate = $this->normalizeEndDate($data);
        $maxRuns = $this->normalizeMaxRuns($data);

        return DB::transaction(function () use ($series, $data, $clockTimes, $endDate, $maxRuns): BroadcastSeries {
            /** @var BroadcastSeries|null $locked */
            $locked = BroadcastSeries::query()->whereKey($series->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return $series;
            }

            throw_unless(in_array($locked->status, [
                BroadcastSeriesStatusEnum::ACTIVE,
                BroadcastSeriesStatusEnum::PAUSED,
            ], true), Exception::class, 'Only active or paused series can be rescheduled');

            $cadence = $this->editedCadence($data, $locked);
            $anchorDate = $this->editedAnchorDate($cadence, $data, $locked);

            $this->deleteScheduledRuns($locked);

            $locked->update([
                'cadence' => $cadence,
                'anchor_date' => $anchorDate?->toDateString(),
                'clock_times' => $clockTimes,
                'end_date' => $endDate?->toDateString(),
                'max_runs' => $maxRuns,
                'next_run_at' => null,
            ]);

            $updated = $locked->refresh();

            if (! $updated->isActive()) {
                return $updated;
            }

            return $this->regenerateFutureRuns($updated);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function editedCadence(array $data, BroadcastSeries $series): BroadcastSeriesCadenceEnum
    {
        if (! array_key_exists('cadence', $data) || blank($data['cadence'])) {
            return $series->cadence;
        }

        return $this->resolveCadence($data['cadence']);
    }

    /**
     * Normalise a form string (or an already-resolved enum) into a cadence.
     */
    private function resolveCadence(mixed $cadence): BroadcastSeriesCadenceEnum
    {
        if ($cadence === null || $cadence === '') {
            return BroadcastSeriesCadenceEnum::DAILY;
        }

        if ($cadence instanceof BroadcastSeriesCadenceEnum) {
            return $cadence;
        }

        $resolved = is_string($cadence) ? BroadcastSeriesCadenceEnum::tryFrom($cadence) : null;

        throw_unless($resolved !== null, Exception::class, 'Please choose a valid repeat cadence');

        return $resolved;
    }

    /**
     * Normalise a form string (or an already-resolved enum) into an audience mode.
     */
    private function resolveAudienceMode(mixed $audienceMode): BroadcastAudienceModeEnum
    {
        if ($audienceMode === null || $audienceMode === '') {
            return BroadcastAudienceModeEnum::FILTER;
        }

        if ($audienceMode instanceof BroadcastAudienceModeEnum) {
            return $audienceMode;
        }

        $resolved = is_string($audienceMode) ? BroadcastAudienceModeEnum::tryFrom($audienceMode) : null;

        throw_unless($resolved !== null, Exception::class, 'Please choose a valid audience mode');

        return $resolved;
    }

    /**
     * Resolve the anchor for an edit, reusing the stored anchor when the cadence
     * is unchanged and the caller supplied no new anchor fields.
     *
     * @param  array<string, mixed>  $data
     */
    private function editedAnchorDate(BroadcastSeriesCadenceEnum $cadence, array $data, BroadcastSeries $series): ?Carbon
    {
        if ($cadence === BroadcastSeriesCadenceEnum::DAILY) {
            return null;
        }

        $anchorKeys = ['anchor_weekday', 'weekday', 'anchor_day', 'day_of_month', 'anchor_month', 'month'];

        $hasAnchorInput = false;

        foreach ($anchorKeys as $key) {
            if (array_key_exists($key, $data) && filled($data[$key])) {
                $hasAnchorInput = true;

                break;
            }
        }

        if ($cadence === $series->cadence && ! $hasAnchorInput && $series->anchor_date !== null) {
            return $series->anchor_date->copy();
        }

        return $this->resolveAnchorDate($cadence, $data, now());
    }

    /**
     * Generate one scheduled broadcast run for every due active series.
     *
     * @return int Number of runs generated
     */
    public function generateDueRuns(int $limit = 50): int
    {
        $generated = 0;

        $dueSeries = BroadcastSeries::query()
            ->due()
            ->orderBy('next_run_at')
            ->limit($limit)
            ->get();

        foreach ($dueSeries as $series) {
            if ($this->generateRunFor($series)) {
                $generated++;
            }
        }

        return $generated;
    }

    /**
     * The earliest matching clock slot strictly after the given instant.
     *
     * Clock times are interpreted in the application timezone. Daily cadence
     * checks today's remaining slots before moving to tomorrow. The other
     * cadences resolve their next matching date first, clamp invalid dates to
     * the last day of the month, then check that date's remaining slots.
     *
     * @param  array<int, string|array<string, mixed>>  $clockTimes
     */
    public function nextSlotAfter(
        array $clockTimes,
        Carbon $after,
        BroadcastSeriesCadenceEnum $cadence = BroadcastSeriesCadenceEnum::DAILY,
        ?Carbon $anchorDate = null,
    ): Carbon {
        $timezone = (string) config('app.timezone', 'UTC');
        $times = $this->sortClockTimes($clockTimes);

        throw_if($times === [], Exception::class, 'Please choose at least one send time');

        $reference = Carbon::parse($after->format('Y-m-d H:i:s'), $timezone);
        $referenceDate = $reference->copy()->startOfDay();

        if ($cadence === BroadcastSeriesCadenceEnum::DAILY) {
            foreach ($times as $time) {
                $candidate = $referenceDate->copy()->setTimeFromTimeString($time);

                if ($candidate->greaterThan($reference)) {
                    return $candidate;
                }
            }

            return $referenceDate->copy()->addDay()->setTimeFromTimeString($times[0]);
        }

        throw_unless($anchorDate instanceof Carbon, Exception::class, 'Please choose a repeat anchor');

        $candidateDate = match ($cadence) {
            BroadcastSeriesCadenceEnum::WEEKLY => $this->nextDateForWeekday($referenceDate, $anchorDate->dayOfWeekIso),
            BroadcastSeriesCadenceEnum::MONTHLY => $this->nextDateForDayOfMonth($referenceDate, $anchorDate->day),
            BroadcastSeriesCadenceEnum::YEARLY => $this->nextDateForMonthDay($referenceDate, $anchorDate->month, $anchorDate->day),
        };

        foreach ($times as $time) {
            $candidate = $candidateDate->copy()->setTimeFromTimeString($time);

            if ($candidate->greaterThan($reference)) {
                return $candidate;
            }
        }

        return $this->advanceOnePeriod($candidateDate, $cadence, $anchorDate)
            ->setTimeFromTimeString($times[0]);
    }

    /**
     * Whether the series should stop because a bound was reached. The 500-run
     * safety cap only applies when neither bound is configured.
     */
    private function seriesHasReachedItsEnd(
        int $generatedRuns,
        Carbon $nextSlot,
        ?int $maxRuns,
        ?Carbon $endDate,
    ): bool {
        return $this->completionReason($generatedRuns, $nextSlot, $maxRuns, $endDate) !== null;
    }

    /**
     * The human-readable reason a series completed, or null while it can still
     * produce runs. The reason is stored in the completion notification so the
     * operator knows which bound ended the campaign.
     */
    private function completionReason(
        int $generatedRuns,
        Carbon $nextSlot,
        ?int $maxRuns,
        ?Carbon $endDate,
    ): ?string {
        if ($maxRuns !== null && $generatedRuns >= $maxRuns) {
            return "The maximum run count ({$maxRuns}) was reached.";
        }

        if ($endDate !== null && $nextSlot->copy()->startOfDay()->greaterThan($endDate->copy()->startOfDay())) {
            return "The end date ({$endDate->toDateString()}) was reached.";
        }

        if ($maxRuns === null
            && $endDate === null
            && $generatedRuns >= BroadcastSeries::MAX_RUNS_SAFETY_CAP) {
            return 'The ' . BroadcastSeries::MAX_RUNS_SAFETY_CAP . '-run safety cap was reached.';
        }

        return null;
    }

    /**
     * Resolve the calendar anchor for a cadence.
     *
     * A weekly anchor stores the chosen ISO weekday. A monthly anchor stores
     * the day of month in January, which always has 31 days, so every valid
     * day can be represented. A yearly anchor stores the month and day in a
     * leap year so February 29 is representable; impossible dates such as
     * April 31 are still rejected.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveAnchorDate(BroadcastSeriesCadenceEnum $cadence, array $data, Carbon $now): ?Carbon
    {
        $timezone = (string) config('app.timezone', 'UTC');

        if ($cadence === BroadcastSeriesCadenceEnum::DAILY) {
            return null;
        }

        if ($cadence === BroadcastSeriesCadenceEnum::WEEKLY) {
            $weekday = filter_var(
                $data['anchor_weekday'] ?? $data['weekday'] ?? null,
                FILTER_VALIDATE_INT,
            );

            throw_unless(
                is_int($weekday) && $weekday >= 1 && $weekday <= 7,
                Exception::class,
                'Please choose a weekday between Monday and Sunday',
            );

            $referenceDate = $now->copy()->startOfDay();
            $offset = ($weekday - $referenceDate->dayOfWeekIso + 7) % 7;

            return $referenceDate->addDays($offset)->startOfDay();
        }

        $dayOfMonth = filter_var(
            $data['anchor_day'] ?? $data['day_of_month'] ?? null,
            FILTER_VALIDATE_INT,
        );

        throw_unless(
            is_int($dayOfMonth) && $dayOfMonth >= 1 && $dayOfMonth <= 31,
            Exception::class,
            'Please choose a day of month between 1 and 31',
        );

        if ($cadence === BroadcastSeriesCadenceEnum::MONTHLY) {
            return Carbon::create(2026, 1, $dayOfMonth, 0, 0, 0, $timezone);
        }

        $month = filter_var(
            $data['anchor_month'] ?? $data['month'] ?? null,
            FILTER_VALIDATE_INT,
        );

        throw_unless(
            is_int($month) && $month >= 1 && $month <= 12,
            Exception::class,
            'Please choose a month between January and December',
        );

        throw_unless(
            $dayOfMonth <= $this->daysInMonth(2024, $month),
            Exception::class,
            'Please choose a day that exists in the selected month',
        );

        return Carbon::create(2024, $month, $dayOfMonth, 0, 0, 0, $timezone);
    }

    private function nextDateForWeekday(Carbon $referenceDate, int $weekday): Carbon
    {
        $offset = ($weekday - $referenceDate->dayOfWeekIso + 7) % 7;

        return $referenceDate->copy()->addDays($offset)->startOfDay();
    }

    private function nextDateForDayOfMonth(Carbon $referenceDate, int $dayOfMonth): Carbon
    {
        $candidate = $this->dateOnDayOfMonth($referenceDate->copy()->startOfMonth(), $dayOfMonth);

        if ($candidate->lessThan($referenceDate)) {
            $candidate = $this->dateOnDayOfMonth(
                $referenceDate->copy()->startOfMonth()->addMonthNoOverflow(),
                $dayOfMonth,
            );
        }

        return $candidate;
    }

    private function nextDateForMonthDay(Carbon $referenceDate, int $month, int $dayOfMonth): Carbon
    {
        $candidate = $this->dateInMonth($referenceDate->year, $month, $dayOfMonth);

        if ($candidate->lessThan($referenceDate)) {
            $candidate = $this->dateInMonth($referenceDate->year + 1, $month, $dayOfMonth);
        }

        return $candidate;
    }

    private function advanceOnePeriod(Carbon $date, BroadcastSeriesCadenceEnum $cadence, Carbon $anchorDate): Carbon
    {
        return match ($cadence) {
            BroadcastSeriesCadenceEnum::WEEKLY => $date->copy()->addDays(7)->startOfDay(),
            BroadcastSeriesCadenceEnum::MONTHLY => $this->dateOnDayOfMonth(
                $date->copy()->startOfMonth()->addMonthNoOverflow(),
                $anchorDate->day,
            ),
            BroadcastSeriesCadenceEnum::YEARLY => $this->dateInMonth(
                $date->year + 1,
                $anchorDate->month,
                $anchorDate->day,
            ),
            BroadcastSeriesCadenceEnum::DAILY => $date->copy()->addDay()->startOfDay(),
        };
    }

    private function dateOnDayOfMonth(Carbon $monthStart, int $dayOfMonth): Carbon
    {
        $day = min($dayOfMonth, $monthStart->daysInMonth);

        return $monthStart->copy()->day($day)->startOfDay();
    }

    private function dateInMonth(int $year, int $month, int $dayOfMonth): Carbon
    {
        $day = min($dayOfMonth, $this->daysInMonth($year, $month));

        return Carbon::create($year, $month, $day, 0, 0, 0, (string) config('app.timezone', 'UTC'))
            ->startOfDay();
    }

    private function daysInMonth(int $year, int $month): int
    {
        return Carbon::create($year, $month, 1)->daysInMonth;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private function normalizeClockTimes(array $data): array
    {
        $raw = $data['clock_times'] ?? $data['clock_time'] ?? null;
        $values = is_array($raw) ? $raw : [$raw];

        /** @var array<int, mixed> $values */
        $values = Arr::flatten($values);

        $times = [];

        foreach ($values as $value) {
            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $normalized = $this->normalizeClockTime($value);

            if ($normalized !== null) {
                $times[] = $normalized;
            }
        }

        $times = $this->sortClockTimes(array_values(array_unique($times)));

        throw_if($times === [], Exception::class, 'Please choose at least one send time');

        return $times;
    }

    private function normalizeClockTime(string $value): ?string
    {
        $value = trim($value);

        foreach (['H:i:s', 'H:i', 'g:i A', 'g:iA'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $value);
            } catch (Throwable) {
                continue;
            }

            if ($parsed instanceof Carbon) {
                return $parsed->format('H:i');
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $clockTimes
     * @return array<int, string>
     */
    private function sortClockTimes(array $clockTimes): array
    {
        $times = [];

        foreach ($clockTimes as $time) {
            if (! is_string($time)) {
                continue;
            }

            $normalized = $this->normalizeClockTime($time);

            if ($normalized !== null) {
                $times[] = $normalized;
            }
        }

        $times = array_values(array_unique($times));

        sort($times);

        return $times;
    }

    /**
     * @param  array<int, mixed>  $memberIds
     * @return array<int, int>
     */
    private function normalizeMemberIds(array $memberIds): array
    {
        return array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0,
                $memberIds,
            ),
            static fn (int $id): bool => $id > 0,
        )));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function normalizeMaxRuns(array $data): ?int
    {
        $raw = $data['max_runs'] ?? null;

        if ($raw === null || $raw === '' || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        throw_unless(is_numeric($raw), Exception::class, 'Maximum runs must be a whole number');

        $maxRuns = (int) $raw;

        throw_if($maxRuns < 1, Exception::class, 'Maximum runs must be at least 1');

        return $maxRuns;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function normalizeEndDate(array $data): ?Carbon
    {
        $raw = $data['end_date'] ?? null;

        if ($raw instanceof Carbon) {
            return $raw->copy()->startOfDay();
        }

        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($raw), (string) config('app.timezone', 'UTC'))->startOfDay();
        } catch (Throwable) {
            throw new Exception('Please choose a valid end date');
        }
    }

    /**
     * Inspect the template stored on the series without hiding soft-deleted
     * rows: an operator needs to know whether the template was deleted,
     * deactivated or is waiting for approval, not a generic "missing".
     *
     * @return array{0: WhatsAppTemplate|null, 1: string|null} Template and problem text
     */
    private function templateProblem(BroadcastSeries $series): array
    {
        $storedName = $series->template_display_name;
        $fallbackName = filled($storedName) ? (string) $storedName : 'the selected template';

        if ($series->whatsapp_template_id === null) {
            return [
                null,
                "Template '{$fallbackName}' is missing. Restore or recreate it in WhatsApp Templates, then resume the series.",
            ];
        }

        /** @var WhatsAppTemplate|null $template */
        $template = WhatsAppTemplate::withTrashed()
            ->where('gym_id', $series->gym_id)
            ->find($series->whatsapp_template_id);

        if ($template === null) {
            return [
                null,
                "Template '{$fallbackName}' was deleted or is no longer available. Restore or recreate it in WhatsApp Templates, then resume the series.",
            ];
        }

        $name = filled($template->display_name) ? (string) $template->display_name : $fallbackName;

        if ($template->trashed()) {
            return [
                $template,
                "Template '{$name}' was deleted. Restore it in WhatsApp Templates, then resume the series.",
            ];
        }

        if (! $template->is_active) {
            return [
                $template,
                "Template '{$name}' is deactivated. Reactivate it in WhatsApp Templates and then resume the series.",
            ];
        }

        if (! $template->isApproved()) {
            $status = $template->status?->getLabel() ?? 'unknown';

            return [
                $template,
                "Template '{$name}' is not approved (status: {$status}). Wait for approval or use an approved template, then resume the series.",
            ];
        }

        return [$template, null];
    }

    /**
     * Pause a series because its template cannot generate a valid run, cancel
     * any run that was already scheduled, and keep the latest template name
     * and problem as the stored warning the resource displays.
     */
    private function pauseForTemplateProblem(
        BroadcastSeries $series,
        ?WhatsAppTemplate $template,
        string $reason,
    ): BroadcastSeries {
        $attributes = [
            'status' => BroadcastSeriesStatusEnum::PAUSED,
            'next_run_at' => null,
            'pause_reason' => $reason,
        ];

        if ($template !== null && filled($template->display_name)) {
            $attributes['template_display_name'] = (string) $template->display_name;
        }

        $this->cancelScheduledRuns($series);
        $series->update($attributes);

        return $series->refresh();
    }

    /**
     * Mark a series completed and tell the same recipients as a skipped run
     * that no further runs will be generated.
     */
    private function completeSeries(BroadcastSeries $series, int $generatedRuns, string $reason): void
    {
        $series->update([
            'generated_runs' => $generatedRuns,
            'status' => BroadcastSeriesStatusEnum::COMPLETED,
            'next_run_at' => null,
            'pause_reason' => null,
        ]);

        $this->notifier->notifySeriesCompleted($series->refresh(), $reason);
    }

    /**
     * Cancel runs that were created for this series but not yet dispatched.
     * Any SCHEDULED row still represents a future send, even when its slot has
     * just passed and the poller has not picked it up yet.
     */
    private function cancelScheduledRuns(BroadcastSeries $series): void
    {
        $series->broadcasts()
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED->value)
            ->get()
            ->each(function (WhatsAppBroadcast $run): void {
                $run->markAsCancelled();
            });
    }

    /**
     * Remove stale scheduled rows on a timing edit. Credits are refunded first
     * through the same cancellation path, so deleting a row never leaks a
     * reservation. Completed and cancelled runs are historical and untouched.
     */
    private function deleteScheduledRuns(BroadcastSeries $series): void
    {
        $series->broadcasts()
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED->value)
            ->get()
            ->each(function (WhatsAppBroadcast $run): void {
                $run->markAsCancelled();
                $run->delete();
            });
    }

    /**
     * Rebuild the next scheduled run after a pause or a timing change.
     *
     * The slot is resolved from the current date with the same nextSlotAfter()
     * helper the generator uses, the run is created through the orchestrator
     * (so audience, gate and upfront credit reservation stay in one path), and
     * the durable next-run stamp advances to the following slot. That keeps the
     * generator from creating a duplicate for the slot we just scheduled.
     */
    private function regenerateFutureRuns(BroadcastSeries $series): BroadcastSeries
    {
        $slot = $this->nextSlotAfter(
            $series->clock_times,
            now(),
            $series->cadence,
            $series->anchor_date,
        );

        if ($this->seriesHasReachedItsEnd($series->generated_runs, $slot, $series->max_runs, $series->end_date)) {
            $reason = (string) $this->completionReason($series->generated_runs, $slot, $series->max_runs, $series->end_date);
            $this->completeSeries($series, $series->generated_runs, $reason);

            return $series->refresh();
        }

        $this->orchestrator->createAndDispatch(
            [
                'template_id' => $series->whatsapp_template_id,
                'variables' => $series->template_variables ?? [],
                'schedule_type' => 'later',
                'scheduled_at' => $slot->toDateTimeString(),
                'filters' => $series->target_filters ?? [],
            ],
            $series->gym_id,
            [],
            ['broadcast_series_id' => $series->id],
        );

        $generatedRuns = $series->generated_runs + 1;
        $followingSlot = $this->nextSlotAfter(
            $series->clock_times,
            $slot,
            $series->cadence,
            $series->anchor_date,
        );

        if ($this->seriesHasReachedItsEnd($generatedRuns, $followingSlot, $series->max_runs, $series->end_date)) {
            $reason = (string) $this->completionReason($generatedRuns, $followingSlot, $series->max_runs, $series->end_date);
            $this->completeSeries($series, $generatedRuns, $reason);

            return $series->refresh();
        }

        $series->update([
            'generated_runs' => $generatedRuns,
            'next_run_at' => $followingSlot,
        ]);

        return $series->refresh();
    }

    /**
     * Generate and advance one series under a row lock so two workers cannot
     * create the same slot twice.
     *
     * A template that cannot be sent is a series-level fault, so the series is
     * paused and its queued runs cancelled instead of recording one skipped
     * run per slot. A retried pass never creates a second run for the same
     * slot, whether the first attempt produced a scheduled or a skipped run.
     * Gate rejections are returned as SKIPPED runs and advance the series like
     * a normal run; any other failure keeps the slot due so the next pass can
     * retry instead of silently dropping it.
     */
    private function generateRunFor(BroadcastSeries $series): bool
    {
        return DB::transaction(function () use ($series): bool {
            /** @var BroadcastSeries|null $locked */
            $locked = BroadcastSeries::query()
                ->whereKey($series->getKey())
                ->due()
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return false;
            }

            $dueAt = $locked->next_run_at;

            if ($dueAt === null) {
                return false;
            }

            [$template, $templateProblem] = $this->templateProblem($locked);

            if ($templateProblem !== null) {
                $this->pauseForTemplateProblem($locked, $template, $templateProblem);

                return false;
            }

            if ($locked->broadcasts()
                ->where('scheduled_at', $dueAt->toDateTimeString())
                ->exists()) {
                return $this->advanceAfterRun($locked, $locked->generated_runs, $dueAt);
            }

            try {
                $this->orchestrator->createAndDispatch(
                    [
                        'template_id' => $locked->whatsapp_template_id,
                        'variables' => $locked->template_variables ?? [],
                        'schedule_type' => 'later',
                        'scheduled_at' => $dueAt->toDateTimeString(),
                        'filters' => $locked->target_filters ?? [],
                    ],
                    $locked->gym_id,
                    [],
                    ['broadcast_series_id' => $locked->id],
                );
            } catch (Throwable $exception) {
                Log::warning('Broadcast series run was not generated', [
                    'broadcast_series_id' => $locked->id,
                    'gym_id' => $locked->gym_id,
                    'due_at' => $dueAt->toDateTimeString(),
                    'error' => $exception->getMessage(),
                ]);

                return false;
            }

            return $this->advanceAfterRun($locked, $locked->generated_runs + 1, $dueAt);
        });
    }

    /**
     * Move a series to the next slot after the one that was just generated.
     *
     * The next slot is resolved from the due slot rather than from the current
     * time, so a late pass still queues the intermediate clock times instead
     * of silently skipping them. A single failed or skipped run never pauses
     * the series.
     */
    private function advanceAfterRun(BroadcastSeries $series, int $generatedRuns, Carbon $dueAt): bool
    {
        $nextSlot = $this->nextSlotAfter(
            $series->clock_times,
            $dueAt,
            $series->cadence,
            $series->anchor_date,
        );

        if ($this->seriesHasReachedItsEnd($generatedRuns, $nextSlot, $series->max_runs, $series->end_date)) {
            $reason = (string) $this->completionReason($generatedRuns, $nextSlot, $series->max_runs, $series->end_date);
            $this->completeSeries($series, $generatedRuns, $reason);

            return true;
        }

        $series->update([
            'next_run_at' => $nextSlot,
            'generated_runs' => $generatedRuns,
        ]);

        return true;
    }
}

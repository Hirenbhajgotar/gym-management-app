<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\BroadcastSeries;
use App\Models\WhatsAppTemplate;
use Exception;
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
 */
class BroadcastSeriesService
{
    public function __construct(
        private BroadcastOrchestrator $orchestrator
    ) {}

    /**
     * Create a daily series and resolve its first matching clock slot.
     *
     * Creating a series never creates a broadcast, dispatches a job or touches
     * credits: the allowance is consumed only when a due slot generates a run.
     *
     * @param  array<string, mixed>  $data
     * @param  int[]  $selectedMemberIds
     *
     * @throws Exception On invalid template, cadence, clock time or audience
     */
    public function createDailySeries(array $data, int $gymId, array $selectedMemberIds = []): BroadcastSeries
    {
        $templateId = $data['template_id'] ?? null;

        /** @var WhatsAppTemplate|null $template */
        $template = WhatsAppTemplate::query()
            ->where('gym_id', $gymId)
            ->isActive()
            ->approved()
            ->find($templateId);

        throw_unless($template, Exception::class, 'Please select an approved template');

        $clockTimes = $this->normalizeClockTimes($data);

        $audienceMode = (string) ($data['audience_mode'] ?? BroadcastSeries::AUDIENCE_MODE_FILTER);

        throw_unless(
            in_array($audienceMode, [BroadcastSeries::AUDIENCE_MODE_FILTER, BroadcastSeries::AUDIENCE_MODE_MEMBER], true),
            Exception::class,
            'Please choose a valid audience mode',
        );

        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
        $memberIds = $this->normalizeMemberIds($selectedMemberIds);

        if ($audienceMode === BroadcastSeries::AUDIENCE_MODE_MEMBER) {
            $filters = ['member_ids' => $memberIds];

            throw_if($memberIds === [], Exception::class, 'Select at least one member for the series audience');
        }

        /** @var BroadcastSeries $series */
        $series = BroadcastSeries::query()->create([
            'gym_id' => $gymId,
            'whatsapp_template_id' => $template->id,
            'template_display_name' => $template->display_name,
            'template_variables' => is_array($data['variables'] ?? null) ? $data['variables'] : [],
            'audience_mode' => $audienceMode,
            'target_filters' => $filters,
            'selected_member_ids' => $audienceMode === BroadcastSeries::AUDIENCE_MODE_MEMBER ? $memberIds : null,
            'cadence' => BroadcastSeries::CADENCE_DAILY,
            'anchor_date' => null,
            'clock_times' => $clockTimes,
            'next_run_at' => $this->nextSlotAfter($clockTimes, now()),
            'end_date' => null,
            'max_runs' => isset($data['max_runs']) && is_numeric($data['max_runs']) ? (int) $data['max_runs'] : null,
            'generated_runs' => 0,
            'status' => BroadcastSeries::STATUS_ACTIVE,
            'pause_reason' => null,
        ]);

        return $series;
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
     * The earliest matching daily clock slot strictly after the given instant.
     *
     * Clock times are interpreted in the application timezone. When every
     * clock time has already passed today, the slot moves to tomorrow.
     *
     * @param  array<int, string>  $clockTimes
     */
    public function nextSlotAfter(array $clockTimes, Carbon $after): Carbon
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $times = $this->sortClockTimes($clockTimes);

        throw_if($times === [], Exception::class, 'Please choose at least one daily send time');

        $reference = Carbon::parse($after->format('Y-m-d H:i:s'), $timezone);
        $today = $reference->copy()->startOfDay();

        foreach ($times as $time) {
            $candidate = $today->copy()->setTimeFromTimeString($time);

            if ($candidate->greaterThan($reference)) {
                return $candidate;
            }
        }

        return $today->copy()->addDay()->setTimeFromTimeString($times[0]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private function normalizeClockTimes(array $data): array
    {
        $raw = $data['clock_times'] ?? $data['clock_time'] ?? null;
        $values = is_array($raw) ? $raw : [$raw];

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

        throw_if($times === [], Exception::class, 'Please choose at least one daily send time');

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
     * @param  array<int, string>  $clockTimes
     * @return array<int, string>
     */
    private function sortClockTimes(array $clockTimes): array
    {
        $times = array_values(array_filter(
            $clockTimes,
            static fn (mixed $time): bool => is_string($time) && preg_match('/^\d{2}:\d{2}$/', $time) === 1,
        ));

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
     * Generate and advance one series under a row lock so two workers cannot
     * create the same slot twice.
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
                // A gate rejection or invalid template is handled by later
                // tickets. Keep the slot due so the next pass can retry once
                // the blocking condition clears, without killing the series.
                Log::warning('Broadcast series run was not generated', [
                    'broadcast_series_id' => $locked->id,
                    'gym_id' => $locked->gym_id,
                    'due_at' => $dueAt->toDateTimeString(),
                    'error' => $exception->getMessage(),
                ]);

                return false;
            }

            $locked->update([
                'next_run_at' => $this->nextSlotAfter($locked->clock_times, now()),
                'generated_runs' => $locked->generated_runs + 1,
            ]);

            return true;
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $gym_id
 * @property int|null $created_by_user_id
 * @property int|null $whatsapp_template_id
 * @property string|null $template_display_name
 * @property array<array-key, mixed>|null $template_variables
 * @property BroadcastAudienceModeEnum $audience_mode
 * @property array<array-key, mixed>|null $target_filters
 * @property array<int, int>|null $selected_member_ids
 * @property BroadcastSeriesCadenceEnum $cadence
 * @property Carbon|null $anchor_date
 * @property array<int, string> $clock_times
 * @property Carbon|null $next_run_at
 * @property Carbon|null $end_date
 * @property int|null $max_runs
 * @property int $generated_runs
 * @property BroadcastSeriesStatusEnum $status
 * @property string|null $pause_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Gym $gym
 * @property-read User|null $creator
 * @property-read WhatsAppTemplate|null $template
 * @property-read \Illuminate\Database\Eloquent\Collection<int, WhatsAppBroadcast> $broadcasts
 *
 * @method static Builder<static>|BroadcastSeries newModelQuery()
 * @method static Builder<static>|BroadcastSeries newQuery()
 * @method static Builder<static>|BroadcastSeries query()
 *
 * @mixin \Eloquent
 */
class BroadcastSeries extends Model
{
    use HasFactory;

    /**
     * Safety cap for a series with neither an end date nor a maximum run count.
     */
    public const MAX_RUNS_SAFETY_CAP = 500;

    protected $table = 'broadcast_series';

    protected $fillable = [
        'gym_id',
        'created_by_user_id',
        'whatsapp_template_id',
        'template_display_name',
        'template_variables',
        'audience_mode',
        'target_filters',
        'selected_member_ids',
        'cadence',
        'anchor_date',
        'clock_times',
        'next_run_at',
        'end_date',
        'max_runs',
        'generated_runs',
        'status',
        'pause_reason',
    ];

    protected function casts(): array
    {
        return [
            'template_variables' => 'array',
            'target_filters' => 'array',
            'selected_member_ids' => 'array',
            'clock_times' => 'array',
            'anchor_date' => 'date',
            'next_run_at' => 'datetime',
            'end_date' => 'date',
            'max_runs' => 'integer',
            'generated_runs' => 'integer',
            'cadence' => BroadcastSeriesCadenceEnum::class,
            'audience_mode' => BroadcastAudienceModeEnum::class,
            'status' => BroadcastSeriesStatusEnum::class,
        ];
    }

    /**
     * @return BelongsTo<Gym, $this>
     */
    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class, 'gym_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<WhatsAppTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsAppTemplate::class, 'whatsapp_template_id');
    }

    /**
     * @return HasMany<WhatsAppBroadcast, $this>
     */
    public function broadcasts(): HasMany
    {
        return $this->hasMany(WhatsAppBroadcast::class, 'broadcast_series_id');
    }

    /**
     * Series that are currently eligible to generate runs.
     *
     * @param  Builder<BroadcastSeries>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', BroadcastSeriesStatusEnum::ACTIVE->value);
    }

    /**
     * Active series whose durable next-run timestamp is due.
     *
     * @param  Builder<BroadcastSeries>  $query
     */
    #[Scope]
    protected function due(Builder $query): void
    {
        $query->where('status', BroadcastSeriesStatusEnum::ACTIVE->value)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now());
    }

    /**
     * Filament option map for the cadence selects.
     *
     * @return array<string, string>
     */
    public static function cadenceOptions(): array
    {
        $options = [];

        foreach (BroadcastSeriesCadenceEnum::cases() as $cadence) {
            $options[$cadence->value] = $cadence->getLabel();
        }

        return $options;
    }

    /**
     * ISO-8601 weekdays: 1 (Monday) through 7 (Sunday).
     *
     * @return array<int, string>
     */
    public static function weekdayOptions(): array
    {
        return [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            7 => 'Sunday',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === BroadcastSeriesStatusEnum::ACTIVE;
    }

    public function isCompleted(): bool
    {
        return $this->status === BroadcastSeriesStatusEnum::COMPLETED;
    }

    /**
     * Runs that actually delivered at least one message. Non-counting statuses
     * (draft, cancelled, failed, skipped) never appear in this figure.
     */
    public function sentRunsCount(): int
    {
        return $this->broadcasts()
            ->whereIn('status', [
                WhatsAppBroadcastStatusEnum::COMPLETED->value,
                WhatsAppBroadcastStatusEnum::COMPLETED_WITH_ERRORS->value,
            ])
            ->count();
    }

    public function failedRunsCount(): int
    {
        return $this->broadcasts()
            ->where('status', WhatsAppBroadcastStatusEnum::FAILED->value)
            ->count();
    }

    /**
     * Skipped runs are non-counting for quota and cooldown, but they remain a
     * distinct audit figure in the resource.
     */
    public function skippedRunsCount(): int
    {
        return $this->broadcasts()
            ->where('status', WhatsAppBroadcastStatusEnum::SKIPPED->value)
            ->count();
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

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
 * @property int|null $whatsapp_template_id
 * @property string|null $template_display_name
 * @property array<array-key, mixed>|null $template_variables
 * @property string $audience_mode
 * @property array<array-key, mixed>|null $target_filters
 * @property array<int, int>|null $selected_member_ids
 * @property string $cadence
 * @property Carbon|null $anchor_date
 * @property array<int, string> $clock_times
 * @property Carbon|null $next_run_at
 * @property Carbon|null $end_date
 * @property int|null $max_runs
 * @property int $generated_runs
 * @property string $status
 * @property string|null $pause_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Gym $gym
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

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_COMPLETED = 'completed';

    public const CADENCE_DAILY = 'daily';

    public const AUDIENCE_MODE_FILTER = 'filter';

    public const AUDIENCE_MODE_MEMBER = 'member';

    protected $table = 'broadcast_series';

    protected $fillable = [
        'gym_id',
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
        ];
    }

    // =========================
    // Relationships
    // =========================

    /**
     * @return BelongsTo<Gym, $this>
     */
    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class, 'gym_id');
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

    // =========================
    // Query scopes
    // =========================

    /**
     * Series that are currently eligible to generate runs.
     *
     * @param  Builder<BroadcastSeries>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Active series whose durable next-run timestamp is due.
     *
     * @param  Builder<BroadcastSeries>  $query
     */
    #[Scope]
    protected function due(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now());
    }

    // =========================
    // Helpers
    // =========================

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}

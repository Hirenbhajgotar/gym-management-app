<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BroadcastRunSkipReasonEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Jobs\SendBroadcastJob;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;

/**
 * @property int $id
 * @property int $gym_id
 * @property int $whatsapp_template_id
 * @property int|null $broadcast_series_id
 * @property string $title
 * @property string|null $description
 * @property array<array-key, mixed>|null $target_filters
 * @property int $target_count
 * @property WhatsAppBroadcastStatusEnum|null $status
 * @property string|null $skip_reason
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property int $sent_count
 * @property int $failed_count
 * @property int $credits_used
 * @property array<array-key, mixed>|null $message_variables
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Gym $gym
 * @property-read BroadcastSeries|null $series
 * @property-read Collection<int, WhatsAppBroadcastRecipient> $recipients
 * @property-read int|null $recipients_count
 * @property-read WhatsAppTemplate $template
 *
 * @method static Builder<static>|WhatsAppBroadcast newModelQuery()
 * @method static Builder<static>|WhatsAppBroadcast newQuery()
 * @method static Builder<static>|WhatsAppBroadcast query()
 * @method static Builder<static>|WhatsAppBroadcast whereCompletedAt($value)
 * @method static Builder<static>|WhatsAppBroadcast whereCreatedAt($value)
 * @method static Builder<static>|WhatsAppBroadcast whereCreditsUsed($value)
 * @method static Builder<static>|WhatsAppBroadcast whereDescription($value)
 * @method static Builder<static>|WhatsAppBroadcast whereFailedCount($value)
 * @method static Builder<static>|WhatsAppBroadcast whereGymId($value)
 * @method static Builder<static>|WhatsAppBroadcast whereId($value)
 * @method static Builder<static>|WhatsAppBroadcast whereMessageVariables($value)
 * @method static Builder<static>|WhatsAppBroadcast whereScheduledAt($value)
 * @method static Builder<static>|WhatsAppBroadcast whereSentCount($value)
 * @method static Builder<static>|WhatsAppBroadcast whereStartedAt($value)
 * @method static Builder<static>|WhatsAppBroadcast whereStatus($value)
 * @method static Builder<static>|WhatsAppBroadcast whereTargetCount($value)
 * @method static Builder<static>|WhatsAppBroadcast whereWelcomeCreditsUsed($value)
 * @method static Builder<static>|WhatsAppBroadcast whereTargetFilters($value)
 * @method static Builder<static>|WhatsAppBroadcast whereTitle($value)
 * @method static Builder<static>|WhatsAppBroadcast whereUpdatedAt($value)
 * @method static Builder<static>|WhatsAppBroadcast whereWhatsappTemplateId($value)
 *
 * @mixin \Eloquent
 */
class WhatsAppBroadcast extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_broadcasts';

    protected $fillable = [
        'gym_id',
        'whatsapp_template_id',
        'broadcast_series_id',
        'title',
        'description',
        'target_filters',
        'target_count',
        'status',
        'skip_reason',
        'batch_id',
        'scheduled_at',
        'started_at',
        'completed_at',
        'sent_count',
        'failed_count',
        'credits_used',
        'credits_deducted_upfront',
        'refunded_credits',
        'refunded_at',
        'message_variables',
    ];

    protected function casts(): array
    {
        return [
            'target_filters' => 'array',
            'target_count' => 'integer',
            'status' => WhatsAppBroadcastStatusEnum::class,
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'credits_used' => 'integer',
            'credits_deducted_upfront' => 'boolean',
            'refunded_credits' => 'integer',
            'refunded_at' => 'datetime',
            'message_variables' => 'array',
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
     * @return BelongsTo<BroadcastSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(BroadcastSeries::class, 'broadcast_series_id');
    }

    /**
     * @return HasMany<WhatsAppBroadcastRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(WhatsAppBroadcastRecipient::class, 'whatsapp_broadcast_id');
    }

    /**
     * Scope broadcasts that should count toward daily quota / cooldown.
     *
     * Excludes "non-counting" statuses — i.e. broadcasts that have not yet
     * consumed a send slot (DRAFT) or did not complete (FAILED/CANCELLED).
     * Callers MUST also scope by `gym_id`; this scope does not add a tenant
     * guard on its own.
     *
     * @param  Builder<WhatsAppBroadcast>  $query
     */
    #[Scope]
    protected function excludingTerminalStatuses(Builder $query): void
    {
        $query->whereNotIn('status', WhatsAppBroadcastStatusEnum::nonCountingValues());
    }

    // =========================
    // Helper Methods
    // =========================

    /**
     * Id subquery for broadcasts owned by one gym, shared by tenant-scoped
     * recipient joins and drill-down queries.
     *
     * @return Builder<static>
     */
    public static function tenantScopedIdSubquery(int $gymId): Builder
    {
        return static::query()
            ->select('id')
            ->where('gym_id', $gymId);
    }

    public function isDraft(): bool
    {
        return $this->status === WhatsAppBroadcastStatusEnum::DRAFT;
    }

    public function isScheduled(): bool
    {
        return $this->status === WhatsAppBroadcastStatusEnum::SCHEDULED;
    }

    public function isSending(): bool
    {
        return $this->status === WhatsAppBroadcastStatusEnum::SENDING;
    }

    public function isCompleted(): bool
    {
        return $this->status === WhatsAppBroadcastStatusEnum::COMPLETED;
    }

    public function markAsSending(): void
    {
        $this->update([
            'status' => WhatsAppBroadcastStatusEnum::SENDING,
            'started_at' => now(),
        ]);
    }

    public function markAsCompleted(): void
    {
        $this->update([
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'completed_at' => now(),
        ]);
    }

    public function markAsCancelled(?bool $creditsWereDeductedUpfront = null): void
    {
        $this->update(['status' => WhatsAppBroadcastStatusEnum::CANCELLED]);

        $shouldRefund = $creditsWereDeductedUpfront ?? $this->credits_deducted_upfront;

        if ($shouldRefund && $this->credits_used > 0) {
            SendBroadcastJob::refundFailedUpfrontCredits($this->gym_id, $this->id, true);
        }
    }

    public function markAsFailed(): void
    {
        $this->update([
            'status' => WhatsAppBroadcastStatusEnum::FAILED,
            'completed_at' => null,
        ]);
    }

    /**
     * Record a run that never sent because a gate blocked it. Skipped runs are
     * non-counting, so no credits are reserved and no refund is required.
     */
    public function markAsSkipped(BroadcastRunSkipReasonEnum $reason): void
    {
        $this->update([
            'status' => WhatsAppBroadcastStatusEnum::SKIPPED,
            'skip_reason' => $reason->value,
            'completed_at' => now(),
        ]);
    }

    /**
     * Statuses that are terminal / non-counting for daily quota & cooldown.
     *
     * @return array<int, string>
     *
     * @deprecated use WhatsAppBroadcastStatusEnum::nonCountingValues() instead
     */
    public static function terminalStatusValues(): array
    {
        return WhatsAppBroadcastStatusEnum::nonCountingValues();
    }

    public function incrementSentCount(): void
    {
        $this->increment('sent_count');
    }

    public function incrementFailedCount(): void
    {
        $this->increment('failed_count');
    }

    public function getDeliveryRate(): float
    {
        $total = $this->sent_count + $this->failed_count;

        if ($total === 0) {
            return 0;
        }

        return ($this->sent_count / $total) * 100;
    }

    public function batch(): ?Batch
    {
        return $this->batch_id ? Bus::findBatch($this->batch_id) : null;
    }

    /**
     * @return array{total: int, pending: int, failed: int, progress: int}|null
     */
    protected function progress(): Attribute
    {
        return Attribute::make(get: function () {
            $batch = $this->batch();
            if (! $batch) {
                return null;
            }

            return [
                'total' => $batch->totalJobs,
                'pending' => $batch->pendingJobs,
                'failed' => $batch->failedJobs,
                'progress' => $batch->progress(),
            ];
        });
    }
}

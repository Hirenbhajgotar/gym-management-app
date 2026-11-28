<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Observers\TrainerObserver;
use Database\Factories\TrainerFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $gym_id
 * @property int|null $user_id
 * @property string|null $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $profile_photo
 * @property string|null $specialization
 * @property int|null $experience_years
 * @property string|null $certifications
 * @property bool|null $is_available
 * @property string|null $available_hours
 * @property numeric|null $basic_salary
 * @property numeric|null $pt_salary_per_member
 * @property string|null $currency
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Attendances> $attendances
 * @property-read int|null $attendances_count
 * @property-read float $total_earnings
 * @property-read Gym $gym
 * @property-read Collection<int, GymMember> $members
 * @property-read int|null $members_count
 * @property-read User|null $user
 *
 * @method static Builder<static>|Trainer available()
 * @method static TrainerFactory factory($count = null, $state = [])
 * @method static Builder<static>|Trainer newModelQuery()
 * @method static Builder<static>|Trainer newQuery()
 * @method static Builder<static>|Trainer query()
 * @method static Builder<static>|Trainer whereAvailableHours($value)
 * @method static Builder<static>|Trainer whereBasicSalary($value)
 * @method static Builder<static>|Trainer whereCertifications($value)
 * @method static Builder<static>|Trainer whereCreatedAt($value)
 * @method static Builder<static>|Trainer whereCurrency($value)
 * @method static Builder<static>|Trainer whereEmail($value)
 * @method static Builder<static>|Trainer whereExperienceYears($value)
 * @method static Builder<static>|Trainer whereGymId($value)
 * @method static Builder<static>|Trainer whereId($value)
 * @method static Builder<static>|Trainer whereIsAvailable($value)
 * @method static Builder<static>|Trainer whereName($value)
 * @method static Builder<static>|Trainer wherePhone($value)
 * @method static Builder<static>|Trainer whereProfilePhoto($value)
 * @method static Builder<static>|Trainer wherePtSalaryPerMember($value)
 * @method static Builder<static>|Trainer whereSpecialization($value)
 * @method static Builder<static>|Trainer whereUpdatedAt($value)
 * @method static Builder<static>|Trainer whereUserId($value)
 *
 * @mixin \Eloquent
 */
#[ObservedBy([TrainerObserver::class])]
class Trainer extends Model
{
    /** @use HasFactory<TrainerFactory> */
    use HasFactory;

    public const NAVIGATION_BADGE_CACHE_KEY = 'trainer_navigation_badge_count_';

    protected $fillable = [
        'gym_id',
        'user_id',
        'name',
        'email',
        'phone',
        'specialization',
        'experience_years',
        'certifications',
        'is_available',
        'available_hours',
        'basic_salary',
        'pt_salary_per_member',
        'currency',
        'profile_photo',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'is_available' => 'boolean',
            'basic_salary' => 'decimal:2',
            'pt_salary_per_member' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Gym, $this>
     */
    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    /**
     * The staged user identity this roster row has been folded into.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<GymMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(GymMember::class);
    }

    protected function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_available', 1);
    }

    protected function totalEarnings(): Attribute
    {
        return Attribute::make(get: function () {
            $basicSalary = (float) ($this->basic_salary ?? 0);
            $rate = (float) ($this->pt_salary_per_member ?? 0);

            if ($rate <= 0) {
                return $basicSalary;
            }

            $ptEarnings = $this->members->reduce(function (float $carry, $member) use ($rate) {
                // Only consider completed payments within the member's current membership period
                $paymentsInPeriod = $member->payments->filter(function ($payment) use ($member) {
                    return $payment->payment_date
                        && $member->membership_start
                        && $member->membership_end
                        && $payment->payment_date->between($member->membership_start, $member->membership_end)
                        && $payment->status === PaymentStatus::COMPLETED;
                });

                $totalPaid = (float) $paymentsInPeriod->sum('amount');

                return $carry + ($totalPaid * $rate / 100);
            }, 0.0);

            return $basicSalary + $ptEarnings;
        });
    }

    /**
     * @return MorphMany<Attendances, $this>
     */
    public function attendances(): MorphMany
    {
        return $this->morphMany(Attendances::class, 'attendanceable');
    }

    public function currentAttendance()
    {
        return $this->attendances()
            ->where('status', 'checked_in')
            ->whereDate('check_in_time', today())
            ->first();
    }

    public function isCurrentlyCheckedIn(): bool
    {
        return $this->currentAttendance() !== null;
    }
}

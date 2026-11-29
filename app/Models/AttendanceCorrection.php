<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only audit record for a manager correction of an attendance session.
 *
 * A correction keeps the reason and the before/after values so a changed record
 * can always be explained. Entries are never edited or removed: the model
 * refuses any update or delete, and no Filament resource exposes those actions.
 *
 * @property int $id
 * @property int $attendance_id
 * @property int $gym_id
 * @property int $corrected_by
 * @property string $reason
 * @property \Illuminate\Support\Carbon|null $previous_check_in_time
 * @property \Illuminate\Support\Carbon|null $previous_check_out_time
 * @property \Illuminate\Support\Carbon|null $new_check_in_time
 * @property \Illuminate\Support\Carbon|null $new_check_out_time
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class AttendanceCorrection extends Model
{
    protected $table = 'attendance_corrections';

    protected $fillable = [
        'attendance_id',
        'gym_id',
        'corrected_by',
        'reason',
        'previous_check_in_time',
        'previous_check_out_time',
        'new_check_in_time',
        'new_check_out_time',
    ];

    protected function casts(): array
    {
        return [
            'previous_check_in_time' => 'datetime',
            'previous_check_out_time' => 'datetime',
            'new_check_in_time' => 'datetime',
            'new_check_out_time' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Attendance correction audit entries are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Attendance correction audit entries are immutable.');
        });
    }

    /**
     * @return BelongsTo<Attendances, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendances::class);
    }

    /**
     * @return BelongsTo<Gym, $this>
     */
    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}

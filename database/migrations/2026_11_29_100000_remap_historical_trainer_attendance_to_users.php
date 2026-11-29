<?php

declare(strict_types=1);

use App\Models\Trainer;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

return new class() extends Migration
{
    /**
     * Contract the staged trainer identity alias (#392).
     *
     * Historical attendance rows keep their original check-in times and
     * sessions; only their subject is folded onto the trainer's linked user so
     * every attendance reader can use the unified staff subject. Rows whose
     * trainer roster entry has no user link are left untouched.
     */
    public function up(): void
    {
        DB::table('attendances as attendance')
            ->join('trainers as trainer', function (JoinClause $join): void {
                $join->on('attendance.attendanceable_id', '=', 'trainer.id')
                    ->on('attendance.gym_id', '=', 'trainer.gym_id')
                    ->where('attendance.attendanceable_type', Trainer::class)
                    ->whereNotNull('trainer.user_id');
            })
            ->update([
                'attendance.attendanceable_type' => User::class,
                'attendance.attendanceable_id' => DB::raw('trainer.user_id'),
            ]);
    }

    public function down(): void
    {
        // The original trainer id is not recoverable from a folded row, so the
        // data change is intentionally irreversible. Re-running up() is safe.
    }
};

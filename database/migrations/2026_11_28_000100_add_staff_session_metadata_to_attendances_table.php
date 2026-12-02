<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Session metadata for staff attendance under ADR-0019.
 *
 * A staff session is no longer collapsed to one check-in per day: it owns the
 * date of its opening check-in, records its break punches, carries a needs-review
 * flag when the twelve-hour safety guard closed it, and remembers the last
 * accepted punch so a replay can be recognized. Member and trainer rows keep
 * their existing shape and are never assigned this metadata.
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->date('session_date')->nullable()->after('check_in_time');
            $table->boolean('needs_review')->default(false)->after('status');
            $table->json('break_punches')->nullable()->after('note');
            $table->dateTime('last_punch_at')->nullable()->after('synced_at');
            $table->string('last_punch_status')->nullable()->after('last_punch_at');
            $table->unsignedBigInteger('last_punch_device_id')->nullable()->after('last_punch_status');
            $table->index(
                ['gym_id', 'attendanceable_type', 'attendanceable_id', 'last_punch_at'],
                'attendances_subject_last_punch_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropIndex('attendances_subject_last_punch_index');
            $table->dropColumn([
                'session_date',
                'needs_review',
                'break_punches',
                'last_punch_at',
                'last_punch_status',
                'last_punch_device_id',
            ]);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Immutable audit trail for manager corrections of attendance times.
     *
     * The rows intentionally carry no foreign keys: an audit entry must survive
     * the deletion of the attendance record it describes.
     */
    public function up(): void
    {
        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('attendance_id');
            $table->unsignedBigInteger('gym_id');
            $table->unsignedBigInteger('corrected_by');
            $table->text('reason');
            $table->dateTime('previous_check_in_time')->nullable();
            $table->dateTime('previous_check_out_time')->nullable();
            $table->dateTime('new_check_in_time')->nullable();
            $table->dateTime('new_check_out_time')->nullable();
            $table->timestamps();

            $table->index(['gym_id', 'attendance_id']);
            $table->index('corrected_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
    }
};

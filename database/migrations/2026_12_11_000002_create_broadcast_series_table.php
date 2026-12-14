<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Run the migrations.
     *
     * The series table stores the standing recurrence instruction and only a
     * durable next-run timestamp; recurrence state never lives in a delayed
     * queue job. Columns for weekly/monthly/yearly cadence, multiple clock
     * times, end bounds and pause reasons are present now so later tickets can
     * extend the feature without a destructive migration.
     */
    public function up(): void
    {
        Schema::create('broadcast_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gym_id')->constrained('gyms')->cascadeOnDelete();
            $table->foreignId('whatsapp_template_id')->nullable()->constrained('whatsapp_templates')->nullOnDelete();
            $table->string('template_display_name')->nullable();
            $table->json('template_variables')->nullable();
            $table->string('audience_mode', 20)->default('filter')
                ->comment('filter or member; the two audience modes are mutually exclusive');
            $table->json('target_filters')->nullable();
            $table->json('selected_member_ids')->nullable();
            $table->string('cadence', 20)->default('daily')
                ->comment('daily, weekly, monthly or yearly; anchor_date selects the matching recurrence');
            $table->date('anchor_date')->nullable()
                ->comment('Slot anchor used by weekly/monthly/yearly cadence');
            $table->json('clock_times')
                ->comment('Array of HH:MM clock times in the app timezone');
            $table->timestamp('next_run_at')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedInteger('max_runs')->nullable();
            $table->unsignedInteger('generated_runs')->default(0);
            $table->string('status', 20)->default('active');
            $table->text('pause_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_run_at']);
            $table->index(['gym_id', 'status']);
        });

        Schema::table('whatsapp_broadcasts', function (Blueprint $table): void {
            $table->foreignId('broadcast_series_id')
                ->nullable()
                ->after('whatsapp_template_id')
                ->constrained('broadcast_series')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_broadcasts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('broadcast_series_id');
        });

        Schema::dropIfExists('broadcast_series');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Add the outcome reason carried by a broadcast run and the series creator.
     *
     * Both columns are additive and nullable: existing runs and series keep
     * their current values. A skipped or rejected run stores the exact reason
     * here, while the series creator is the additional notification recipient
     * for those outcomes.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('whatsapp_broadcasts', 'skip_reason')) {
            Schema::table('whatsapp_broadcasts', function (Blueprint $table): void {
                $table->text('skip_reason')
                    ->nullable()
                    ->after('status')
                    ->comment('Exact reason for a skipped run or a provider rejection');
            });
        }

        if (! Schema::hasColumn('broadcast_series', 'created_by_user_id')) {
            Schema::table('broadcast_series', function (Blueprint $table): void {
                $table->foreignId('created_by_user_id')
                    ->nullable()
                    ->after('gym_id')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('broadcast_series', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by_user_id');
        });

        Schema::table('whatsapp_broadcasts', function (Blueprint $table): void {
            $table->dropColumn('skip_reason');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Gym settings are tenant-owned. The original global key uniqueness was
     * already removed by 2025_10_06_111031_remove_unique_key_from_gym_settings,
     * leaving no uniqueness at all and allowing duplicate per-gym keys. Scope
     * uniqueness to the owning gym so a setting can be resolved unambiguously.
     */
    public function up(): void
    {
        Schema::table('gym_settings', function (Blueprint $table): void {
            $table->unique(['gym_id', 'key'], 'gym_settings_gym_id_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('gym_settings', function (Blueprint $table): void {
            $table->dropUnique('gym_settings_gym_id_key_unique');
        });
    }
};

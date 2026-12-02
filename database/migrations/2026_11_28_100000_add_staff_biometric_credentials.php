<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Give biometric templates and consents a staff subject alongside members.
     *
     * A staff member is an existing user with a gym-scoped manager,
     * receptionist or trainer role (ADR-0021), so no standalone staff identity
     * table is introduced. The member columns stay in place and stay keyed by
     * gym member id; only their NOT NULL constraint is relaxed so a row can
     * point at a staff user instead.
     */
    public function up(): void
    {
        Schema::table('biometric_templates', function (Blueprint $table): void {
            $table->foreignId('gym_member_id')->nullable()->change();
            $table->foreignId('user_id')->nullable()->after('gym_member_id')
                ->constrained('users')->nullOnDelete();
            $table->index(['user_id', 'gym_id', 'biometric_type', 'is_active'], 'biometric_templates_staff_lookup_idx');
        });

        Schema::table('biometric_consents', function (Blueprint $table): void {
            $table->foreignId('gym_member_id')->nullable()->change();
            $table->foreignId('user_id')->nullable()->after('gym_member_id')
                ->constrained('users')->nullOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            // One active consent per subject type per gym. The two partial
            // indexes cannot be merged: a member id and a user id are different
            // identities that may legitimately share the same number.
            DB::statement('ALTER TABLE biometric_consents DROP INDEX biometric_consents_active_unique, ADD UNIQUE KEY biometric_consents_member_active_unique (gym_member_id, gym_id, ((CASE WHEN revoked_at IS NULL THEN 1 ELSE NULL END))), ADD UNIQUE KEY biometric_consents_staff_active_unique (user_id, gym_id, ((CASE WHEN revoked_at IS NULL THEN 1 ELSE NULL END)))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE biometric_consents DROP INDEX biometric_consents_staff_active_unique, DROP INDEX biometric_consents_member_active_unique, ADD UNIQUE KEY biometric_consents_active_unique (gym_member_id, gym_id, ((CASE WHEN revoked_at IS NULL THEN 1 ELSE NULL END)))');
        }

        DB::table('biometric_consents')->whereNotNull('user_id')->delete();
        DB::table('biometric_templates')->whereNotNull('user_id')->delete();

        Schema::table('biometric_templates', function (Blueprint $table): void {
            $table->dropIndex('biometric_templates_staff_lookup_idx');
            $table->dropConstrainedForeignId('user_id');
            $table->foreignId('gym_member_id')->nullable(false)->change();
        });

        Schema::table('biometric_consents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
            $table->foreignId('gym_member_id')->nullable(false)->change();
        });
    }
};

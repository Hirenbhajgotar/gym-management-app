<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Add the staged, nullable trainer-to-user identity link.
     *
     * The link is scoped by gym as well as user: a person may hold the trainer
     * role at several gyms, and each gym keeps its own trainer roster row.
     */
    public function up(): void
    {
        Schema::table('trainers', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->after('gym_id')
                ->constrained('users')->nullOnDelete();

            $table->unique(['gym_id', 'user_id'], 'trainers_gym_id_user_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('trainers', function (Blueprint $table): void {
            $table->dropUnique('trainers_gym_id_user_id_unique');
            $table->dropConstrainedForeignId('user_id');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('whatsapp_accounts', 'broadcast_daily_limit')) {
            Schema::table('whatsapp_accounts', function (Blueprint $table): void {
                $table->unsignedInteger('broadcast_daily_limit')
                    ->nullable()
                    ->after('billing_mode')
                    ->comment('Tenant override for the daily broadcast allowance; null uses provider defaults');
            });
        }

        if (! Schema::hasColumn('whatsapp_accounts', 'broadcast_cooldown_minutes')) {
            Schema::table('whatsapp_accounts', function (Blueprint $table): void {
                $table->unsignedInteger('broadcast_cooldown_minutes')
                    ->nullable()
                    ->after('broadcast_daily_limit')
                    ->comment('Local cooldown policy in minutes; never written by a provider sync');
            });
        }

        if (! Schema::hasColumn('whatsapp_accounts', 'broadcast_limit_source')) {
            Schema::table('whatsapp_accounts', function (Blueprint $table): void {
                $table->string('broadcast_limit_source', 20)
                    ->nullable()
                    ->default('manual')
                    ->after('broadcast_cooldown_minutes')
                    ->comment('Origin of the authoritative daily limit: manual or meta');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            $table->dropColumn([
                'broadcast_daily_limit',
                'broadcast_cooldown_minutes',
                'broadcast_limit_source',
            ]);
        });
    }
};

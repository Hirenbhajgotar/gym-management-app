<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Replace the single account/phone ordering timestamp with one timestamp
     * per tracked Meta fact, so a newer event for one fact cannot block an
     * older event for an unrelated fact.
     */
    public function up(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_accounts', 'status_synced_at')) {
                $table->timestamp('status_synced_at')->nullable()->after('meta_state_synced_at');
            }

            if (! Schema::hasColumn('whatsapp_accounts', 'verification_status_synced_at')) {
                $table->timestamp('verification_status_synced_at')->nullable()->after('status_synced_at');
            }

            if (! Schema::hasColumn('whatsapp_accounts', 'provider_messaging_limit_tier_synced_at')) {
                $table->timestamp('provider_messaging_limit_tier_synced_at')->nullable()->after('verification_status_synced_at');
            }
        });

        Schema::table('whatsapp_phone_numbers', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_phone_numbers', 'friendly_name_synced_at')) {
                $table->timestamp('friendly_name_synced_at')->nullable()->after('meta_state_synced_at');
            }

            if (! Schema::hasColumn('whatsapp_phone_numbers', 'quality_rating_synced_at')) {
                $table->timestamp('quality_rating_synced_at')->nullable()->after('friendly_name_synced_at');
            }
        });

        if (Schema::hasColumn('whatsapp_accounts', 'meta_state_synced_at')) {
            DB::table('whatsapp_accounts')
                ->whereNotNull('meta_state_synced_at')
                ->update([
                    'status_synced_at' => DB::raw('meta_state_synced_at'),
                    'verification_status_synced_at' => DB::raw('meta_state_synced_at'),
                    'provider_messaging_limit_tier_synced_at' => DB::raw('meta_state_synced_at'),
                ]);

            Schema::table('whatsapp_accounts', function (Blueprint $table): void {
                $table->dropColumn('meta_state_synced_at');
            });
        }

        if (Schema::hasColumn('whatsapp_phone_numbers', 'meta_state_synced_at')) {
            DB::table('whatsapp_phone_numbers')
                ->whereNotNull('meta_state_synced_at')
                ->update([
                    'friendly_name_synced_at' => DB::raw('meta_state_synced_at'),
                    'quality_rating_synced_at' => DB::raw('meta_state_synced_at'),
                ]);

            Schema::table('whatsapp_phone_numbers', function (Blueprint $table): void {
                $table->dropColumn('meta_state_synced_at');
            });
        }
    }

    /**
     * Reverse the migration by restoring the shared ordering timestamp.
     */
    public function down(): void
    {
        Schema::table('whatsapp_phone_numbers', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_phone_numbers', 'meta_state_synced_at')) {
                $table->timestamp('meta_state_synced_at')->nullable();
            }

            $table->dropColumn(['friendly_name_synced_at', 'quality_rating_synced_at']);
        });

        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_accounts', 'meta_state_synced_at')) {
                $table->timestamp('meta_state_synced_at')->nullable();
            }

            $table->dropColumn([
                'status_synced_at',
                'verification_status_synced_at',
                'provider_messaging_limit_tier_synced_at',
            ]);
        });
    }
};

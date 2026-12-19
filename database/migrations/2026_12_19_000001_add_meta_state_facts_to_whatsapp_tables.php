<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Add the provider state facts delivered by the Meta webhook. The provider
     * messaging limit tier is deliberately separate from the local broadcast
     * allowance; neither the allowance nor its source is changed here.
     */
    public function up(): void
    {
        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_accounts', 'provider_messaging_limit_tier')) {
                $table->string('provider_messaging_limit_tier', 32)
                    ->nullable()
                    ->after('broadcast_limit_source')
                    ->comment("Meta's rolling 24-hour unique-recipient tier; not the local broadcast allowance");
            }

            if (! Schema::hasColumn('whatsapp_accounts', 'meta_state_synced_at')) {
                $table->timestamp('meta_state_synced_at')
                    ->nullable()
                    ->after('provider_messaging_limit_tier')
                    ->comment('Newest Meta webhook event time applied to this account');
            }
        });

        Schema::table('whatsapp_phone_numbers', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_phone_numbers', 'quality_rating')) {
                $table->string('quality_rating', 16)
                    ->nullable()
                    ->after('status')
                    ->comment("Meta's quality rating for this phone number");
            }

            if (! Schema::hasColumn('whatsapp_phone_numbers', 'meta_state_synced_at')) {
                $table->timestamp('meta_state_synced_at')
                    ->nullable()
                    ->after('quality_rating')
                    ->comment('Newest Meta webhook event time applied to this phone number');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_phone_numbers', function (Blueprint $table): void {
            $table->dropColumn(['quality_rating', 'meta_state_synced_at']);
        });

        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            $table->dropColumn(['provider_messaging_limit_tier', 'meta_state_synced_at']);
        });
    }
};

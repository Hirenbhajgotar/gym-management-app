<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records when a tenant's WABA was confirmed subscribed to this Meta app
 * (`POST /{waba_id}/subscribed_apps`). Tenant pages read this column instead
 * of calling the Meta Graph API on render.
 */
return new class() extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('whatsapp_accounts', 'webhook_subscribed_at')) {
            Schema::table('whatsapp_accounts', function (Blueprint $table): void {
                $table->timestamp('webhook_subscribed_at')
                    ->nullable()
                    ->after('waba_status_synced_at')
                    ->comment('When the WABA was subscribed to this Meta app for webhooks');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('whatsapp_accounts', 'webhook_subscribed_at')) {
            return;
        }

        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            $table->dropColumn('webhook_subscribed_at');
        });
    }
};

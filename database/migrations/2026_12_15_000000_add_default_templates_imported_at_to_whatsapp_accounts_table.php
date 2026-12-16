<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the one-time Default template import marker to WhatsApp accounts.
 *
 * The marker is server-managed and records that the activation import has
 * already run for the gym so later syncs and backfills do not resurrect
 * deliberately deleted Default templates.
 */
return new class() extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('whatsapp_accounts', 'default_templates_imported_at')) {
            Schema::table('whatsapp_accounts', function (Blueprint $table): void {
                $table->timestamp('default_templates_imported_at')
                    ->nullable()
                    ->after('waba_status_synced_at')
                    ->comment('Marks the one-time Default template import for this gym');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('whatsapp_accounts', 'default_templates_imported_at')) {
            return;
        }

        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            $table->dropColumn('default_templates_imported_at');
        });
    }
};

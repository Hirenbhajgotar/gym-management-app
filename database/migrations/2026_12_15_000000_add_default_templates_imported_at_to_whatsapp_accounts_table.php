<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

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
        Schema::table('whatsapp_accounts', function (Blueprint $table): void {
            $table->dropColumn('default_templates_imported_at');
        });
    }
};

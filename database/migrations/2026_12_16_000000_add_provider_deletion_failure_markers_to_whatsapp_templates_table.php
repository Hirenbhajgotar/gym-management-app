<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_templates', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_templates', 'provider_deletion_permanent_failure_at')) {
                $table->timestamp('provider_deletion_permanent_failure_at')
                    ->nullable()
                    ->after('deleted_at')
                    ->comment('Marks a template whose provider deletion failed permanently and must not be retried');
            }

            if (! Schema::hasColumn('whatsapp_templates', 'provider_deletion_failure_reason')) {
                $table->string('provider_deletion_failure_reason')
                    ->nullable()
                    ->after('provider_deletion_permanent_failure_at')
                    ->comment('Provider error that permanently stopped deletion retries');
            }
        });
    }

    public function down(): void
    {
        foreach ([
            'provider_deletion_failure_reason',
            'provider_deletion_permanent_failure_at',
        ] as $column) {
            if (! Schema::hasColumn('whatsapp_templates', $column)) {
                continue;
            }

            Schema::table('whatsapp_templates', function (Blueprint $table) use ($column): void {
                $table->dropColumn($column);
            });
        }
    }
};

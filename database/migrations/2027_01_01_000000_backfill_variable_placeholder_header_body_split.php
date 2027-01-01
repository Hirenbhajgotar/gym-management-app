<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration
{
    public function up(): void
    {
        DB::table('whatsapp_templates')
            ->select(['id', 'variable_placeholder'])
            ->whereNotNull('variable_placeholder')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $raw = $row->variable_placeholder;

                    if (! is_string($raw) || $raw === '') {
                        continue;
                    }

                    $decoded = json_decode($raw, true);

                    if (! is_array($decoded)) {
                        continue;
                    }

                    if (
                        array_key_exists('header', $decoded)
                        && array_key_exists('body', $decoded)
                        && is_array($decoded['header'])
                        && is_array($decoded['body'])
                    ) {
                        continue;
                    }

                    if (array_key_exists('header', $decoded) || array_key_exists('body', $decoded)) {
                        $normalized = [
                            'header' => is_array($decoded['header'] ?? null) ? $decoded['header'] : [],
                            'body' => is_array($decoded['body'] ?? null) ? $decoded['body'] : [],
                        ];
                    } else {
                        $normalized = [
                            'header' => [],
                            'body' => $decoded,
                        ];
                    }

                    DB::table('whatsapp_templates')
                        ->where('id', $row->id)
                        ->update([
                            'variable_placeholder' => json_encode($normalized, JSON_THROW_ON_ERROR),
                        ]);
                }
            });
    }

    public function down(): void
    {
        // Irreversible backfill data migration.
    }
};

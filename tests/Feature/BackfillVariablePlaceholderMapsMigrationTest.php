<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Gym;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class BackfillVariablePlaceholderMapsMigrationTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function migration_wraps_legacy_maps_under_body_and_is_idempotent(): void
    {
        $legacyMap = [
            '1' => ['placeholder' => 'Member Name', 'example' => 'Jane'],
            '2' => ['placeholder' => 'Gym Name', 'example' => 'FitZone'],
        ];
        $canonicalMap = [
            'header' => [
                '1' => ['placeholder' => 'Header Name', 'example' => 'Header Example'],
            ],
            'body' => [
                '1' => ['placeholder' => 'Body Name', 'example' => 'Body Example'],
            ],
        ];

        $legacyId = $this->insertRawTemplate('legacy_template', json_encode($legacyMap));
        $canonicalJson = json_encode($canonicalMap, JSON_THROW_ON_ERROR);
        $canonicalId = $this->insertRawTemplate('canonical_template', $canonicalJson);
        $nullId = $this->insertRawTemplate('null_template', null);
        $emptyId = $this->insertRawTemplate('empty_template', '[]');
        $canonicalRawBefore = $this->rawValue($canonicalId);

        $migration = require database_path('migrations/2027_01_01_000000_backfill_variable_placeholder_header_body_split.php');

        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'), 'The migration must expose up().');
        $this->assertTrue(method_exists($migration, 'down'), 'The migration must expose down().');

        call_user_func([$migration, 'up']);

        $legacyDecoded = $this->decodeRaw($legacyId);
        $this->assertEquals([
            'header' => [],
            'body' => $legacyMap,
        ], $legacyDecoded);
        $this->assertCount(2, $legacyDecoded);

        $this->assertSame($canonicalRawBefore, $this->rawValue($canonicalId));
        $this->assertNull($this->rawValue($nullId));
        $this->assertEquals([
            'header' => [],
            'body' => [],
        ], $this->decodeRaw($emptyId));

        $snapshot = $this->snapshotRaw();

        // A repeated run must leave every row byte-for-byte unchanged.
        call_user_func([$migration, 'up']);

        $this->assertSame($snapshot, $this->snapshotRaw());
    }

    #[Test]
    public function migration_processes_more_rows_than_a_single_chunk(): void
    {
        $rows = [];

        for ($i = 1; $i <= 501; $i++) {
            $rows[] = [
                'gym_id' => null,
                'name' => 'chunk_template_' . $i,
                'display_name' => 'Chunk Template ' . $i,
                'body' => 'Hi {{1}}.',
                'category' => 'utility',
                'language' => 'en_US',
                'variables' => json_encode([['name' => 'variable_1', 'format' => 'text', 'example' => 'Example 1']]),
                'variable_count' => 1,
                'variable_placeholder' => json_encode(['1' => ['placeholder' => 'Name', 'example' => 'Jane']]),
                'status' => 'draft',
                'is_default' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('whatsapp_templates')->insert($chunk);
        }

        $migration = require database_path('migrations/2027_01_01_000000_backfill_variable_placeholder_header_body_split.php');

        call_user_func([$migration, 'up']);

        $stillLegacy = DB::table('whatsapp_templates')
            ->where('name', 'like', 'chunk_template_%')
            ->get()
            ->filter(function (object $row): bool {
                $decoded = json_decode((string) $row->variable_placeholder, true);

                return ! is_array($decoded)
                    || ! array_key_exists('header', $decoded)
                    || ! array_key_exists('body', $decoded);
            })
            ->count();

        $this->assertSame(0, $stillLegacy);
    }

    private function insertRawTemplate(string $name, ?string $rawPlaceholder): int
    {
        $gym = Gym::factory()->create();

        return (int) DB::table('whatsapp_templates')->insertGetId([
            'gym_id' => $gym->id,
            'name' => $name,
            'display_name' => ucwords(str_replace('_', ' ', $name)),
            'body' => 'Hi {{1}}.',
            'category' => 'utility',
            'language' => 'en_US',
            'variables' => json_encode([['name' => 'variable_1', 'format' => 'text', 'example' => 'Jane']]),
            'variable_count' => 1,
            'variable_placeholder' => $rawPlaceholder,
            'status' => 'draft',
            'is_default' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function rawValue(int $id): ?string
    {
        $value = DB::table('whatsapp_templates')->where('id', $id)->value('variable_placeholder');

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeRaw(int $id): array
    {
        $raw = $this->rawValue($id);
        $this->assertIsString($raw);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @return array<int, array{id: int, variable_placeholder: string|null}>
     */
    private function snapshotRaw(): array
    {
        return DB::table('whatsapp_templates')
            ->orderBy('id')
            ->get(['id', 'variable_placeholder'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'variable_placeholder' => is_string($row->variable_placeholder) ? $row->variable_placeholder : null,
            ])
            ->all();
    }
}

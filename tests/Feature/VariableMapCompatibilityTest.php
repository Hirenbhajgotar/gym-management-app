<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use Database\Seeders\WhatsAppDefaultTemplatesSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class VariableMapCompatibilityTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function legacy_numeric_stored_map_is_read_as_body_map_in_canonical_shape(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => Gym::factory(),
            'body' => 'Hi {{1}}, welcome to {{2}}.',
        ]);

        DB::table('whatsapp_templates')
            ->where('id', $template->id)
            ->update([
                'variable_placeholder' => json_encode([
                    '1' => ['placeholder' => 'Member Name', 'example' => 'Jane'],
                    '2' => ['placeholder' => 'Gym Name', 'example' => 'FitZone'],
                ]),
            ]);

        $loaded = WhatsAppTemplate::query()->findOrFail($template->id);

        $this->assertEquals([
            'header' => [],
            'body' => [
                1 => ['placeholder' => 'Member Name', 'example' => 'Jane'],
                2 => ['placeholder' => 'Gym Name', 'example' => 'FitZone'],
            ],
        ], $loaded->variable_placeholder);

        $this->assertEquals([
            1 => ['placeholder' => 'Member Name', 'example' => 'Jane'],
            2 => ['placeholder' => 'Gym Name', 'example' => 'FitZone'],
        ], $loaded->getVariablePlaceholders());
        $this->assertSame([], $loaded->getHeaderPlaceholders());
    }

    #[Test]
    public function canonical_map_reads_header_and_body_maps_independently_and_formats_body_only(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => Gym::factory(),
            'body' => 'Hi {{1}}, your code is {{2}}.',
            'variable_placeholder' => [
                'header' => [
                    '1' => ['placeholder' => 'Header Name', 'example' => 'Header Example'],
                ],
                'body' => [
                    '1' => ['placeholder' => 'Body Name', 'example' => 'Body Example'],
                    '2' => ['placeholder' => 'Body Code', 'example' => 'ABC'],
                ],
            ],
        ]);

        $this->assertEquals([
            'header' => [
                1 => ['placeholder' => 'Header Name', 'example' => 'Header Example'],
            ],
            'body' => [
                1 => ['placeholder' => 'Body Name', 'example' => 'Body Example'],
                2 => ['placeholder' => 'Body Code', 'example' => 'ABC'],
            ],
        ], $template->variable_placeholder);
        $this->assertEquals([
            1 => ['placeholder' => 'Body Name', 'example' => 'Body Example'],
            2 => ['placeholder' => 'Body Code', 'example' => 'ABC'],
        ], $template->getVariablePlaceholders());
        $this->assertEquals([
            1 => ['placeholder' => 'Header Name', 'example' => 'Header Example'],
        ], $template->getHeaderPlaceholders());
        $this->assertSame('Hi Body Example, your code is ABC.', $template->formatted_body);
    }

    #[Test]
    public function writing_a_legacy_numeric_map_persists_canonical_header_body_shape(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => Gym::factory(),
            'body' => 'Hi {{1}}.',
            'variable_placeholder' => [
                '1' => ['placeholder' => 'Member Name', 'example' => 'Jane'],
            ],
        ]);

        $raw = DB::table('whatsapp_templates')
            ->where('id', $template->id)
            ->value('variable_placeholder');

        $this->assertIsString($raw);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey('header', $decoded);
        $this->assertArrayHasKey('body', $decoded);
        $this->assertCount(2, $decoded);
        $this->assertSame([], $decoded['header']);
        $this->assertEquals([
            1 => ['placeholder' => 'Member Name', 'example' => 'Jane'],
        ], $decoded['body']);
    }

    #[Test]
    public function updating_with_a_legacy_numeric_map_persists_canonical_shape(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => Gym::factory(),
            'body' => 'Hi {{1}}.',
            'variable_placeholder' => [
                'header' => [
                    '1' => ['placeholder' => 'Header Name', 'example' => 'Header Example'],
                ],
                'body' => [
                    '1' => ['placeholder' => 'Old Name', 'example' => 'Old Example'],
                ],
            ],
        ]);

        $template->update([
            'variable_placeholder' => [
                '1' => ['placeholder' => 'New Name', 'example' => 'New Example'],
            ],
        ]);

        $raw = DB::table('whatsapp_templates')
            ->where('id', $template->id)
            ->value('variable_placeholder');

        $this->assertIsString($raw);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([], $decoded['header']);
        $this->assertEquals([
            1 => ['placeholder' => 'New Name', 'example' => 'New Example'],
        ], $decoded['body']);
    }

    #[Test]
    public function null_variable_map_stays_null_and_accessors_return_empty_maps(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => Gym::factory(),
            'variable_placeholder' => null,
        ]);

        $this->assertNull($template->variable_placeholder);
        $this->assertSame([], $template->getVariablePlaceholders());
        $this->assertSame([], $template->getHeaderPlaceholders());
    }

    #[Test]
    public function default_blueprint_seeder_writes_canonical_shape(): void
    {
        $this->seed(WhatsAppDefaultTemplatesSeeder::class);

        $rows = DB::table('whatsapp_templates')->whereNull('gym_id')->pluck('variable_placeholder');

        $this->assertNotEmpty($rows);

        foreach ($rows as $raw) {
            $this->assertIsString($raw);

            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            $this->assertArrayHasKey('header', $decoded);
            $this->assertArrayHasKey('body', $decoded);
            $this->assertSame([], $decoded['header']);
            $this->assertNotEmpty($decoded['body']);
        }
    }
}

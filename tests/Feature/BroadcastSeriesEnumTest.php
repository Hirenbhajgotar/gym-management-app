<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\BroadcastSeriesService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

#[CoversClass(BroadcastSeries::class)]
#[CoversClass(BroadcastSeriesStatusEnum::class)]
#[CoversClass(BroadcastSeriesCadenceEnum::class)]
#[CoversClass(BroadcastAudienceModeEnum::class)]
final class BroadcastSeriesEnumTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function it_casts_stored_strings_to_enums_without_changing_the_database_values(): void
    {
        $series = BroadcastSeries::factory()->create([
            'status' => 'active',
            'cadence' => 'weekly',
            'audience_mode' => 'member',
            'anchor_date' => '2026-12-14',
        ]);

        $series->refresh();

        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $series->status);
        $this->assertSame(BroadcastSeriesCadenceEnum::WEEKLY, $series->cadence);
        $this->assertSame(BroadcastAudienceModeEnum::MEMBER, $series->audience_mode);
        $this->assertTrue($series->isActive());
        $this->assertFalse($series->isCompleted());

        $this->assertDatabaseHas('broadcast_series', [
            'id' => $series->id,
            'status' => 'active',
            'cadence' => 'weekly',
            'audience_mode' => 'member',
        ]);
    }

    #[Test]
    public function it_exposes_the_status_labels_and_colors_used_by_the_resource(): void
    {
        $this->assertSame(
            [
                'Active' => 'success',
                'Paused' => 'warning',
                'Cancelled' => 'danger',
                'Completed' => 'gray',
            ],
            collect(BroadcastSeriesStatusEnum::cases())
                ->mapWithKeys(fn (BroadcastSeriesStatusEnum $status): array => [$status->getLabel() => $status->getColor()])
                ->all(),
        );
    }

    #[Test]
    public function it_exposes_cadence_and_audience_labels_for_the_composer(): void
    {
        $this->assertSame(
            ['Daily', 'Weekly', 'Monthly', 'Yearly'],
            array_map(
                static fn (BroadcastSeriesCadenceEnum $cadence): string => $cadence->getLabel(),
                BroadcastSeriesCadenceEnum::cases(),
            ),
        );

        $this->assertSame(
            ['Audience filter', 'Selected members'],
            array_map(
                static fn (BroadcastAudienceModeEnum $mode): string => $mode->getLabel(),
                BroadcastAudienceModeEnum::cases(),
            ),
        );

        $this->assertSame(
            [
                'daily' => 'Daily',
                'weekly' => 'Weekly',
                'monthly' => 'Monthly',
                'yearly' => 'Yearly',
            ],
            BroadcastSeries::cadenceOptions(),
        );
    }

    #[Test]
    public function it_accepts_form_strings_and_returns_enum_instances(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $gym = Gym::factory()->create();
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'is_active' => true,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $series = resolve(BroadcastSeriesService::class)->createSeries([
            'template_id' => $template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => 'weekly',
            'anchor_weekday' => 1,
            'clock_times' => ['09:00'],
        ], $gym->id);

        $series->refresh();

        $this->assertSame(BroadcastSeriesCadenceEnum::WEEKLY, $series->cadence);
        $this->assertSame(BroadcastAudienceModeEnum::FILTER, $series->audience_mode);
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $series->status);
        $this->assertSame('2026-12-14 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_rejects_an_unknown_cadence_with_the_existing_message(): void
    {
        $gym = Gym::factory()->create();
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'is_active' => true,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $this->expectExceptionMessage('Please choose a valid repeat cadence');

        resolve(BroadcastSeriesService::class)->createSeries([
            'template_id' => $template->id,
            'variables' => [],
            'audience_mode' => 'filter',
            'filters' => [],
            'cadence' => 'hourly',
            'clock_times' => ['09:00'],
        ], $gym->id);
    }

    #[Test]
    public function it_rejects_an_unknown_audience_mode_with_the_existing_message(): void
    {
        $gym = Gym::factory()->create();
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'is_active' => true,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
        ]);

        $this->expectExceptionMessage('Please choose a valid audience mode');

        resolve(BroadcastSeriesService::class)->createSeries([
            'template_id' => $template->id,
            'variables' => [],
            'audience_mode' => 'everyone',
            'filters' => [],
            'cadence' => 'daily',
            'clock_times' => ['09:00'],
        ], $gym->id);
    }
}

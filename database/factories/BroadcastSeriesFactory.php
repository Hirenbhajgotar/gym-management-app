<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BroadcastSeries>
 */
class BroadcastSeriesFactory extends Factory
{
    protected $model = BroadcastSeries::class;

    public function definition(): array
    {
        return [
            'gym_id' => Gym::factory(),
            'whatsapp_template_id' => WhatsAppTemplate::factory(),
            'template_display_name' => fake()->words(3, true),
            'template_variables' => [],
            'audience_mode' => BroadcastAudienceModeEnum::FILTER,
            'target_filters' => [],
            'selected_member_ids' => null,
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'anchor_date' => null,
            'clock_times' => ['09:00'],
            'next_run_at' => now()->addHour(),
            'end_date' => null,
            'max_runs' => null,
            'generated_runs' => 0,
            'status' => BroadcastSeriesStatusEnum::ACTIVE,
            'pause_reason' => null,
        ];
    }
}

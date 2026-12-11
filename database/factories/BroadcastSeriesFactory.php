<?php

declare(strict_types=1);

namespace Database\Factories;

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
            'audience_mode' => BroadcastSeries::AUDIENCE_MODE_FILTER,
            'target_filters' => [],
            'selected_member_ids' => null,
            'cadence' => BroadcastSeries::CADENCE_DAILY,
            'anchor_date' => null,
            'clock_times' => ['09:00'],
            'next_run_at' => now()->addHour(),
            'end_date' => null,
            'max_runs' => null,
            'generated_runs' => 0,
            'status' => BroadcastSeries::STATUS_ACTIVE,
            'pause_reason' => null,
        ];
    }
}

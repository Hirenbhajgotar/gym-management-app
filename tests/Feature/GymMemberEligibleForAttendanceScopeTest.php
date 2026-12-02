<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Gym;
use App\Models\GymMember;
use Illuminate\Support\Facades\Date;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class GymMemberEligibleForAttendanceScopeTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-24 12:00:00');

        $this->gym = Gym::factory()->create();
    }

    public function test_only_members_eligible_for_attendance_are_returned(): void
    {
        $liveMembership = [
            'membership_start' => now()->subMonth(),
            'membership_end' => now()->addMonth(),
        ];

        $eligible = $this->member([...$liveMembership, 'payment_status' => PaymentStatus::COMPLETED]);
        $partial = $this->member([...$liveMembership, 'payment_status' => PaymentStatus::PARTIAL]);
        $this->member([
            'membership_start' => now()->subYear(),
            'membership_end' => now()->subDay(),
            'payment_status' => PaymentStatus::COMPLETED,
        ]);
        $this->member(['membership_end' => null, 'payment_status' => PaymentStatus::COMPLETED]);
        $this->member([...$liveMembership, 'payment_status' => PaymentStatus::PENDING]);
        GymMember::factory()->archived()->create([
            'gym_id' => $this->gym->id,
            ...$liveMembership,
            'payment_status' => PaymentStatus::COMPLETED,
        ]);
        $frozenWithExpiredWindow = $this->member([
            ...$liveMembership,
            'payment_status' => PaymentStatus::COMPLETED,
            'is_frozen' => true,
            'frozen_until' => now()->subDay(),
        ]);

        $this->assertEqualsCanonicalizing(
            [$eligible->id, $partial->id, $frozenWithExpiredWindow->id],
            GymMember::query()->where('gym_id', $this->gym->id)->eligibleForAttendance()->pluck('id')->all()
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(array $attributes): GymMember
    {
        return GymMember::factory()->create(['gym_id' => $this->gym->id, ...$attributes]);
    }
}

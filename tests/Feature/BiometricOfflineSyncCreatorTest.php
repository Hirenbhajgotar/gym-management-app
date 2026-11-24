<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BiometricDevicePurpose;
use App\Enums\BiometricDeviceStatusEnum;
use App\Enums\DefaultRole;
use App\Enums\PaymentStatus;
use App\Models\Attendances;
use App\Models\BiometricConsent;
use App\Models\BiometricDevice;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Offline punches are attendance check-ins created through the shared creator.
 *
 * These tests drive the offline-sync HTTP seam and assert the observable
 * outcome: the attendance row, its provenance and the replay behaviour.
 */
class BiometricOfflineSyncCreatorTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const SYNC_TOKEN = 'offline-creator-sync-token-001';

    protected Gym $gym;

    protected BiometricDevice $device;

    protected function setUp(): void
    {
        parent::setUp();

        // Freeze the clock so "same day" and TTL assertions are deterministic.
        $this->travelTo(Carbon::parse('2026-11-21 15:00:00', 'UTC'));

        $user = User::factory()->create();
        $this->gym = Gym::factory()
            ->hasAttached($user, ['role' => DefaultRole::GYM_OWNER->value], 'users')
            ->create();

        $this->device = BiometricDevice::factory()
            ->withToken(self::SYNC_TOKEN)
            ->create([
                'gym_id' => $this->gym->id,
                'status' => BiometricDeviceStatusEnum::Active,
                'is_enabled' => true,
                'provider_type' => null,
                'purpose' => BiometricDevicePurpose::DoorAccess,
            ]);
    }

    private function createMember(): GymMember
    {
        $member = GymMember::factory()->create([
            'gym_id' => $this->gym->id,
            'membership_start' => now()->subMonth(),
            'membership_end' => now()->addMonth(),
            'payment_status' => PaymentStatus::COMPLETED,
            'is_frozen' => false,
        ]);

        BiometricConsent::query()->create([
            'gym_member_id' => $member->id,
            'gym_id' => $this->gym->id,
            'version' => '1.0',
            'ip_address' => '127.0.0.1',
            'consented_at' => now(),
        ]);

        return $member;
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     */
    private function postEvents(array $events): TestResponse
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer ' . self::SYNC_TOKEN,
        ])->postJson('/api/v1/biometric/offline-sync', ['events' => $events]);
    }

    public function test_offline_punch_keeps_captured_time_and_provenance(): void
    {
        $member = $this->createMember();
        $capturedAt = now()->subHours(2);

        $this->postEvents([[
            'offline_id' => 'off-provenance-001',
            'gym_member_id' => $member->id,
            'captured_at' => $capturedAt->toIso8601String(),
            'biometric_type' => 'fingerprint',
            'confidence_score' => 0.91,
            'liveness_score' => 0.82,
        ]])->assertOk()->assertJson([
            'success' => true,
            'total_events' => 1,
            'accepted' => 1,
        ]);

        /** @var Attendances $attendance */
        $attendance = Attendances::query()->where('offline_id', 'off-provenance-001')->firstOrFail();

        $this->assertSame($capturedAt->toDateTimeString(), $attendance->check_in_time->toDateTimeString());
        $this->assertSame($this->device->id, $attendance->device_id);
        $this->assertSame($this->gym->id, $attendance->gym_id);
        $this->assertSame($member->id, $attendance->attendanceable_id);
        $this->assertSame('granted', $attendance->check_in_result);
        $this->assertSame('device_native', $attendance->provider_type);
        $this->assertSame('fingerprint', $attendance->biometric_type->value);
        $this->assertEquals(0.91, $attendance->confidence_score);
        $this->assertEquals(0.82, $attendance->liveness_score);
        $this->assertNotNull($attendance->synced_at);
        $this->assertTrue($attendance->synced_at->gt($attendance->check_in_time));
    }

    public function test_distinct_offline_punches_for_one_member_on_one_day_create_one_check_in(): void
    {
        $member = $this->createMember();

        $this->postEvents([
            [
                'offline_id' => 'off-morning-001',
                'gym_member_id' => $member->id,
                'captured_at' => now()->subHours(3)->toIso8601String(),
                'biometric_type' => 'face',
            ],
            [
                'offline_id' => 'off-afternoon-002',
                'gym_member_id' => $member->id,
                'captured_at' => now()->subHour()->toIso8601String(),
                'biometric_type' => 'face',
            ],
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(1, Attendances::query()
            ->where('attendanceable_id', $member->id)
            ->where('attendanceable_type', GymMember::class)
            ->where('gym_id', $this->gym->id)
            ->count());
    }

    public function test_replaying_offline_batch_does_not_create_second_row(): void
    {
        $member = $this->createMember();
        $events = [[
            'offline_id' => 'off-replay-001',
            'gym_member_id' => $member->id,
            'captured_at' => now()->subHours(2)->toIso8601String(),
            'biometric_type' => 'face',
        ]];

        $this->postEvents($events)->assertOk()->assertJson(['accepted' => 1]);
        $this->postEvents($events)->assertOk();

        $this->assertSame(1, Attendances::query()
            ->where('attendanceable_id', $member->id)
            ->where('gym_id', $this->gym->id)
            ->count());
    }

    public function test_offline_exit_event_closes_open_check_in_without_new_row(): void
    {
        $member = $this->createMember();
        $exitAt = now()->subHour();

        $this->postEvents([
            [
                'offline_id' => 'off-entry-001',
                'gym_member_id' => $member->id,
                'captured_at' => now()->subHours(2)->toIso8601String(),
                'biometric_type' => 'face',
            ],
            [
                'offline_id' => 'off-exit-002',
                'gym_member_id' => $member->id,
                'captured_at' => $exitAt->toIso8601String(),
                'direction' => 'exit',
                'biometric_type' => 'face',
            ],
        ])->assertOk()->assertJson(['success' => true]);

        $attendances = Attendances::query()
            ->where('attendanceable_id', $member->id)
            ->where('gym_id', $this->gym->id)
            ->get();

        $this->assertCount(1, $attendances);
        $this->assertSame($exitAt->toDateTimeString(), $attendances->first()->check_out_time->toDateTimeString());
        $this->assertSame('Completed', $attendances->first()->status->value);
    }

    public function test_pending_review_offline_punch_keeps_outcome_and_note(): void
    {
        $member = $this->createMember();

        $this->postEvents([[
            'offline_id' => 'off-stale-001',
            'gym_member_id' => $member->id,
            'captured_at' => now()->subHours(26)->toIso8601String(),
            'biometric_type' => 'face',
        ]])->assertOk()->assertJson(['success' => true, 'requires_review' => 1]);

        /** @var Attendances $attendance */
        $attendance = Attendances::query()->where('offline_id', 'off-stale-001')->firstOrFail();

        $this->assertSame('pending_review', $attendance->check_in_result);
        $this->assertSame('Offline event older than 24 hours. Requires manager review.', $attendance->note);
    }

    public function test_deduplicated_over_ttl_punch_keeps_its_review_signal(): void
    {
        $member = $this->createMember();
        $staleTime = now()->subHours(26);

        $response = $this->postEvents([
            [
                'offline_id' => 'off-stale-first-001',
                'gym_member_id' => $member->id,
                'captured_at' => $staleTime->toIso8601String(),
                'biometric_type' => 'face',
            ],
            [
                'offline_id' => 'off-stale-second-002',
                'gym_member_id' => $member->id,
                'captured_at' => $staleTime->copy()->addMinutes(5)->toIso8601String(),
                'biometric_type' => 'face',
            ],
        ])->assertOk();

        // The second punch is suppressed by the one-per-day lock, but its
        // stale captured-at time still requires review. The response must not
        // drop that signal just because no second row was written.
        $secondResult = $response->json('results.1');
        $this->assertSame('requires_review', $secondResult['status']);
        $this->assertTrue($secondResult['requires_review']);
        $this->assertTrue($secondResult['duplicate_suppressed']);
        $this->assertNull($secondResult['attendance_id']);
        $this->assertSame(2, $response->json('requires_review'));

        $this->assertSame(1, Attendances::query()
            ->where('attendanceable_id', $member->id)
            ->where('gym_id', $this->gym->id)
            ->count());
    }

    public function test_deduplicated_suspicious_punch_keeps_its_suspicion_signal(): void
    {
        $member = $this->createMember();

        $response = $this->postEvents([
            [
                'offline_id' => 'off-open-001',
                'gym_member_id' => $member->id,
                'captured_at' => now()->subHours(3)->toIso8601String(),
                'biometric_type' => 'face',
            ],
            [
                'offline_id' => 'off-suspicious-002',
                'gym_member_id' => $member->id,
                'captured_at' => now()->subHour()->toIso8601String(),
                'biometric_type' => 'face',
            ],
        ])->assertOk();

        // The member is already checked in, so the second punch is flagged and
        // then suppressed by the one-per-day lock. Suppression must not erase
        // the suspicion signal from the response.
        $secondResult = $response->json('results.1');

        $this->assertTrue($secondResult['is_suspicious']);
        $this->assertFalse($secondResult['requires_review']);
        $this->assertSame('accepted', $secondResult['status']);
        $this->assertTrue($secondResult['duplicate_suppressed']);

        $this->assertSame(1, Attendances::query()
            ->where('attendanceable_id', $member->id)
            ->where('gym_id', $this->gym->id)
            ->count());
    }
}

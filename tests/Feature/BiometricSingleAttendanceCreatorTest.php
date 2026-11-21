<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Biometrics\Services\AdmsEventService;
use App\Biometrics\Services\CheckInService;
use App\Biometrics\Services\OfflineSyncService;
use App\Biometrics\Services\RedisBiometricCacheService;
use App\Enums\AttendanceStatus;
use App\Enums\BiometricDevicePurpose;
use App\Enums\BiometricDeviceStatusEnum;
use App\Enums\DefaultRole;
use App\Enums\PaymentStatus;
use App\Events\MemberCheckedIn;
use App\Models\Attendances;
use App\Models\BiometricConsent;
use App\Models\BiometricDevice;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use ReflectionClass;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Contract for ticket #369: every biometric attendance row — including the
 * device-native/webhook denial audit rows — originates from the shared
 * AttendanceCheckInCreator. Behavioural assertions prove the creator owns the
 * row metadata; the final assertion forbids a second creation path returning.
 */
class BiometricSingleAttendanceCreatorTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const WEBHOOK_SECRET = 'single-creator-webhook-secret';

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $this->gym = Gym::factory()
            ->hasAttached($user, ['role' => DefaultRole::GYM_OWNER->value], 'users')
            ->create();
    }

    public function test_device_native_denial_audit_row_is_written_by_the_shared_creator(): void
    {
        $member = $this->expiredMemberWithConsent();
        $token = 'single-creator-denial-token';
        $device = $this->webhookDevice(BiometricDevicePurpose::DoorAccess, $token);

        $this->postSignedWebhook($token, $member)->assertForbidden();

        /** @var Attendances $audit */
        $audit = Attendances::query()
            ->where('device_id', $device->id)
            ->where('check_in_result', 'denied')
            ->firstOrFail();

        // The denial audit shape is unchanged.
        $this->assertSame($this->gym->id, $audit->gym_id);
        $this->assertSame($member->id, $audit->attendanceable_id);
        $this->assertSame(AttendanceStatus::Absent, $audit->status);
        $this->assertNotNull($audit->check_out_time);
        $this->assertSame('membership_expired', $audit->denial_reason);
        $this->assertSame('locked', $audit->door_status);
        $this->assertSame('membership_expired', $audit->door_denial_reason);

        // Source IP is only stamped by the shared creator. An inline
        // attendances()->create() in CheckInService::denyAndLog() leaves it null.
        $this->assertSame('127.0.0.1', $audit->check_in_ip);
    }

    public function test_denial_audit_row_does_not_broadcast_member_checked_in(): void
    {
        Event::fake([MemberCheckedIn::class]);

        $member = $this->expiredMemberWithConsent();
        $token = 'single-creator-no-broadcast-token';
        $device = $this->webhookDevice(BiometricDevicePurpose::AttendanceOnly, $token);

        $this->postSignedWebhook($token, $member)->assertForbidden();

        Event::assertNotDispatched(MemberCheckedIn::class);
        $this->assertDatabaseHas('attendances', [
            'device_id' => $device->id,
            'check_in_result' => 'denied',
            'denial_reason' => 'membership_expired',
        ]);
    }

    public function test_denial_audit_row_does_not_consume_the_one_check_in_per_day_slot(): void
    {
        $member = $this->expiredMemberWithConsent();
        $token = 'single-creator-dedupe-token';
        $device = $this->webhookDevice(BiometricDevicePurpose::AttendanceOnly, $token);

        $this->postSignedWebhook($token, $member)->assertForbidden();

        // Renew the membership so the same member may now check in.
        $member->update(['membership_end' => now()->addMonth()]);
        app(RedisBiometricCacheService::class)->releaseAntiPassbackLock($this->gym->id, $member->id);

        $this->postSignedWebhook($token, $member)->assertOk();

        $rows = Attendances::query()
            ->where('attendanceable_id', $member->id)
            ->where('gym_id', $this->gym->id)
            ->get();

        $this->assertCount(2, $rows);
        $this->assertSame(1, $rows->where('check_in_result', 'denied')->count());
        $this->assertSame(1, $rows->where('check_in_result', 'granted')->count());
        $this->assertSame($device->id, $rows->firstWhere('check_in_result', 'granted')->device_id);
    }

    public function test_biometric_services_contain_no_inline_attendance_creation(): void
    {
        foreach ([AdmsEventService::class, CheckInService::class, OfflineSyncService::class] as $service) {
            $path = (new ReflectionClass($service))->getFileName();
            $this->assertIsString($path);
            $source = (string) file_get_contents($path);

            $this->assertDoesNotMatchRegularExpression(
                '/->attendances\(\)->create\s*\(/',
                $source,
                "{$service} must not create attendance rows inline"
            );
            $this->assertDoesNotMatchRegularExpression(
                '/Attendances::(?:query\(\)->)?create\s*\(/',
                $source,
                "{$service} must not create attendance rows inline"
            );
        }
    }

    private function expiredMemberWithConsent(): GymMember
    {
        $member = GymMember::factory()->create([
            'gym_id' => $this->gym->id,
            'membership_start' => now()->subMonths(2),
            'membership_end' => now()->subDays(5),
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

    private function webhookDevice(BiometricDevicePurpose $purpose, string $token): BiometricDevice
    {
        return BiometricDevice::factory()
            ->withToken($token)
            ->withWebhookSecret(self::WEBHOOK_SECRET)
            ->create([
                'gym_id' => $this->gym->id,
                'status' => BiometricDeviceStatusEnum::Active,
                'provider_type' => null,
                'purpose' => $purpose,
            ]);
    }

    private function postSignedWebhook(string $token, GymMember $member): TestResponse
    {
        $payload = ['member_id' => $member->id];

        return $this->postJson("/api/v1/biometric/webhook/{$token}", $payload, [
            'X-Signature' => 'sha256=' . hash_hmac('sha256', (string) json_encode($payload), self::WEBHOOK_SECRET),
        ]);
    }
}

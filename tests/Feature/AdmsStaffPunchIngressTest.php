<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Biometrics\Support\StaffCredentialPolicy;
use App\Enums\BiometricDevicePurpose;
use App\Enums\BiometricDeviceStatusEnum;
use App\Enums\BiometricReceiptStatusEnum;
use App\Enums\BiometricTemplateSyncStatusEnum;
use App\Enums\BiometricTypeEnum;
use App\Enums\DefaultRole;
use App\Models\Attendances;
use App\Models\BiometricConsent;
use App\Models\BiometricDevice;
use App\Models\BiometricEventReceipt;
use App\Models\BiometricTemplate;
use App\Models\Gym;
use App\Models\User;
use App\Services\StaffAttendanceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\Concerns\SkipsFilamentBoot;
use Tests\TestCase;

/**
 * HTTP-seam contract for ticket #388: staff punches arriving over ADMS must
 * open, break and close attendance sessions while member receipts, denials and
 * fail-open behavior keep their existing outcomes.
 */
final class AdmsStaffPunchIngressTest extends TestCase
{
    use ReusesMigratedTestDatabase;
    use SkipsFilamentBoot;

    private const DEVICE_SERIAL = 'STAFF-SN-001';

    private Gym $gym;

    private BiometricDevice $device;

    private User $staff;

    protected function setUp(): void
    {
        $this->skipFilamentBoot();

        parent::setUp();

        config(['biometrics.adms.require_comm_key' => false]);
        Cache::flush();
        Date::setTestNow('2026-11-28 18:00:00');

        $this->gym = Gym::factory()->create();
        $this->device = BiometricDevice::factory()
            ->admsEnabled(self::DEVICE_SERIAL)
            ->create([
                'gym_id' => $this->gym->id,
                'status' => BiometricDeviceStatusEnum::Active,
                'purpose' => BiometricDevicePurpose::AttendanceOnly,
            ]);

        $this->staff = $this->enrolledStaff(DefaultRole::MANAGER);
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();

        $this->restoreFilamentBoot();
    }

    public function test_a_normal_punch_opens_a_staff_session_and_the_next_punch_closes_it(): void
    {
        $this->push(StaffCredentialPolicy::pin($this->staff), '09:00:00', 255)->assertOk();
        $this->push(StaffCredentialPolicy::pin($this->staff), '13:00:00', 255)->assertOk();

        $sessions = $this->staffSessions();
        $this->assertCount(1, $sessions);

        $session = $sessions->first();
        $this->assertSame(User::class, $session->attendanceable_type);
        $this->assertSame($this->staff->id, $session->attendanceable_id);
        $this->assertSame('09:00:00', $session->check_in_time->format('H:i:s'));
        $this->assertSame('13:00:00', $session->check_out_time->format('H:i:s'));
        $this->assertSame('adms', $session->provider_type);
        $this->assertSame('granted', $session->check_in_result);
        $this->assertSame($this->gym->id, $session->gym_id);
        $this->assertSame($session->check_in_time->toDateString(), $session->session_date->toDateString());

        // The staff page reads these sessions through its own summary service.
        $summary = collect(resolve(StaffAttendanceService::class)->summaries($this->gym))
            ->firstWhere('user_id', $this->staff->id);
        $this->assertNotNull($summary);
        $this->assertSame(1, $summary['session_count']);
        $this->assertSame(4.0, $summary['worked_hours']);

        $receipt = $this->latestReceipt();
        $this->assertSame(BiometricReceiptStatusEnum::PROCESSED, $receipt->status);
        $this->assertSame('check_out', $receipt->payload_summary['action']);
        $this->assertSame($session->id, $receipt->attendance_id);
    }

    public function test_check_in_break_and_explicit_checkout_produce_one_session_with_a_break(): void
    {
        $pin = StaffCredentialPolicy::pin($this->staff);
        $this->push($pin, '09:00:00', 0)->assertOk();
        $this->push($pin, '12:00:00', 2)->assertOk();
        $this->push($pin, '17:00:00', 1)->assertOk();

        $sessions = $this->staffSessions();
        $this->assertCount(1, $sessions);

        $session = $sessions->first();
        $this->assertSame('17:00:00', $session->check_out_time->format('H:i:s'));
        $this->assertCount(1, $session->break_punches);
        $this->assertSame(2, $session->break_punches[0]['status']);
        $this->assertSame('12:00:00', Carbon::parse($session->break_punches[0]['at'])->format('H:i:s'));
        $this->assertSame($this->device->id, $session->break_punches[0]['device_id']);

        $receipt = $this->latestReceipt();
        $this->assertSame(BiometricReceiptStatusEnum::PROCESSED, $receipt->status);
        $this->assertSame('check_out', $receipt->payload_summary['action']);
    }

    #[DataProvider('breakStatuses')]
    public function test_every_break_status_is_recorded_against_the_open_session(int $status): void
    {
        $pin = StaffCredentialPolicy::pin($this->staff);
        $this->push($pin, '09:00:00', 0)->assertOk();
        $this->push($pin, '11:00:00', $status)->assertOk();

        $session = $this->staffSessions()->firstOrFail();
        $this->assertCount(1, $session->break_punches);
        $this->assertSame($status, $session->break_punches[0]['status']);
        $this->assertNull($session->check_out_time);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function breakStatuses(): array
    {
        return [
            'break out' => [2],
            'break in' => [3],
            'overtime in' => [4],
            'overtime out' => [5],
        ];
    }

    public function test_a_break_punch_with_no_open_session_is_ignored(): void
    {
        $response = $this->push(StaffCredentialPolicy::pin($this->staff), '09:00:00', 2);
        $response->assertOk();
        $this->assertSame('OK', $response->getContent());

        $this->assertCount(0, $this->staffSessions());
        $this->assertSame(BiometricReceiptStatusEnum::IGNORED, $this->latestReceipt()->status);
    }

    public function test_an_explicit_checkout_with_no_open_session_is_ignored(): void
    {
        $this->push(StaffCredentialPolicy::pin($this->staff), '09:00:00', 1)->assertOk();

        $this->assertCount(0, $this->staffSessions());
        $this->assertSame(BiometricReceiptStatusEnum::IGNORED, $this->latestReceipt()->status);
    }

    public function test_a_replayed_staff_punch_does_not_open_or_close_a_session(): void
    {
        $pin = StaffCredentialPolicy::pin($this->staff);
        $this->push($pin, '09:00:00', 0)->assertOk();
        $this->push($pin, '09:00:10', 0)->assertOk();

        $sessions = $this->staffSessions();
        $this->assertCount(1, $sessions);
        $this->assertNull($sessions->first()->check_out_time);

        $receipt = $this->latestReceipt();
        $this->assertSame(BiometricReceiptStatusEnum::IGNORED, $receipt->status);
        $this->assertSame('ignored', $receipt->payload_summary['action']);
        $this->assertSame('replayed_punch', $receipt->payload_summary['denial_reason']);
    }

    public function test_the_cdata_aspx_alias_records_staff_sessions(): void
    {
        $response = $this->push(
            StaffCredentialPolicy::pin($this->staff),
            '09:00:00',
            255,
            '/api/iclock/cdata.aspx?SN=' . self::DEVICE_SERIAL . '&table=ATTLOG'
        );

        $response->assertOk();
        $this->assertCount(1, $this->staffSessions());
    }

    public function test_a_staff_punch_without_active_consent_is_denied(): void
    {
        $unconsented = $this->enrolledStaff(DefaultRole::RECEPTIONIST);
        BiometricConsent::query()
            ->where('user_id', $unconsented->id)
            ->update(['revoked_at' => now()]);

        $response = $this->push(StaffCredentialPolicy::pin($unconsented), '09:00:00', 0);
        $response->assertOk();

        $this->assertCount(0, $this->staffSessions($unconsented));
        $receipt = $this->latestReceipt();
        $this->assertSame(BiometricReceiptStatusEnum::DENIED, $receipt->status);
        $this->assertSame('denied', $receipt->payload_summary['action']);
    }

    private function enrolledStaff(DefaultRole $role): User
    {
        $staff = User::factory()->create();
        $this->gym->users()->attach($staff, [
            'role' => $role->value,
            'active' => true,
        ]);

        BiometricConsent::query()->create([
            'gym_id' => $this->gym->id,
            'user_id' => $staff->id,
            'version' => '1.0',
            'ip_address' => '127.0.0.1',
            'consented_at' => now(),
            'revoked_at' => null,
        ]);

        BiometricTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'user_id' => $staff->id,
            'gym_member_id' => null,
            'enrolled_by_device_id' => $this->device->id,
            'biometric_type' => BiometricTypeEnum::Fingerprint,
            'provider_type' => 'device_native',
            'template_ref' => StaffCredentialPolicy::pin($staff),
            'quality_score' => 0.95,
            'is_active' => true,
            'enrolled_at' => now(),
            'sync_status' => BiometricTemplateSyncStatusEnum::Synced,
            'hardware_confirmed_at' => now(),
        ]);

        return $staff;
    }

    private function push(
        string $pin,
        string $time,
        int $status,
        string $path = '/api/iclock/cdata?SN=STAFF-SN-001&table=ATTLOG'
    ): TestResponse {
        return $this->call(
            'POST',
            $path,
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'text/plain'],
            "{$pin}\t" . now()->toDateString() . " {$time}\t{$status}\t1\t0"
        );
    }

    /**
     * @return \Illuminate\Support\Collection<int, Attendances>
     */
    private function staffSessions(?User $staff = null): \Illuminate\Support\Collection
    {
        return Attendances::query()
            ->where('gym_id', $this->gym->id)
            ->where('attendanceable_type', User::class)
            ->where('attendanceable_id', ($staff ?? $this->staff)->id)
            ->orderBy('check_in_time')
            ->get();
    }

    private function latestReceipt(): BiometricEventReceipt
    {
        $receipt = BiometricEventReceipt::query()
            ->where('device_id', $this->device->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($receipt);

        return $receipt;
    }
}

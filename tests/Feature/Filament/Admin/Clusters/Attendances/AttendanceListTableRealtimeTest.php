<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Attendances;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Pages\ListGymMemberAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\TrainerAttendanceResource\Pages\ListTrainerAttendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class AttendanceListTableRealtimeTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $user->gyms()->attach($this->gym->id, ['role' => DefaultRole::RECEPTIONIST->value]);

        $this->actingAs($user);
        // Authorization is not under test here; only the realtime wiring is.
        Gate::before(fn () => true);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);
    }

    public function test_member_attendance_list_registers_private_listener_and_flushes_cached_rows(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $existing = $member->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now()->subHour(),
            'status' => AttendanceStatus::Present,
        ]);

        $component = Livewire::test(ListGymMemberAttendances::class)
            ->assertCanSeeTableRecords([$existing]);

        $instance = $component->instance();
        $expectedEvent = "echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated";
        $listeners = $instance->getListeners();
        $this->assertArrayHasKey($expectedEvent, $listeners);
        $this->assertSame('refreshWidget', $listeners[$expectedEvent]);

        $cachedRecords = $instance->getTableRecords();

        $newCheckIn = $member->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now(),
            'status' => AttendanceStatus::Present,
        ]);

        // The rows cached before the check-in do not contain it.
        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($cachedRecords));
        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $instance->refreshWidget();

        // Resetting the table flushes the cached rows so the next read sees it.
        $this->assertContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $component->call('refreshWidget')
            ->assertCanSeeTableRecords([$newCheckIn]);
    }

    public function test_trainer_attendance_list_registers_private_listener_and_flushes_cached_rows(): void
    {
        $trainer = Trainer::factory()->create(['gym_id' => $this->gym->id]);
        $existing = $trainer->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now()->subHour(),
            'status' => AttendanceStatus::Present,
        ]);

        $component = Livewire::test(ListTrainerAttendances::class)
            ->assertCanSeeTableRecords([$existing]);

        $instance = $component->instance();
        $expectedEvent = "echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated";
        $listeners = $instance->getListeners();
        $this->assertArrayHasKey($expectedEvent, $listeners);
        $this->assertSame('refreshWidget', $listeners[$expectedEvent]);

        $cachedRecords = $instance->getTableRecords();

        $newCheckIn = $trainer->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now(),
            'status' => AttendanceStatus::Present,
        ]);

        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($cachedRecords));
        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $instance->refreshWidget();

        $this->assertContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $component->call('refreshWidget')
            ->assertCanSeeTableRecords([$newCheckIn]);
    }

    /**
     * @return array<int, int>
     */
    private function tableRecordIds(mixed $records): array
    {
        $items = method_exists($records, 'items') ? $records->items() : $records->all();

        return collect($items)->pluck('id')->all();
    }
}

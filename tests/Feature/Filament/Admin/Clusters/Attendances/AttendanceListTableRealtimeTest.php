<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Attendances;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Pages\ListGymMemberAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\TrainerAttendanceResource\Pages\ListTrainerAttendances;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use App\Services\ReportCacheService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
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
        Gate::before(fn () => true);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);
    }

    public function test_member_attendance_list_registers_private_listener_and_flushes_cached_rows(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $existing = $this->createAttendance($member, 60);

        $component = Livewire::test(ListGymMemberAttendances::class)
            ->assertCanSeeTableRecords([$existing]);

        $instance = $component->instance();
        $expectedEvent = "echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated";
        $listeners = $instance->getListeners();
        $this->assertArrayHasKey($expectedEvent, $listeners);
        $this->assertSame('resetAttendanceTable', $listeners[$expectedEvent]);

        $cachedRecords = $instance->getTableRecords();

        $newCheckIn = $this->createAttendance($member);

        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($cachedRecords));
        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $instance->resetAttendanceTable();

        $this->assertContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $component->call('resetAttendanceTable')
            ->assertCanSeeTableRecords([$newCheckIn]);
    }

    public function test_trainer_attendance_list_registers_private_listener_and_flushes_cached_rows(): void
    {
        $trainer = Trainer::factory()->create(['gym_id' => $this->gym->id]);
        $existing = $this->createAttendance($trainer, 60);

        $component = Livewire::test(ListTrainerAttendances::class)
            ->assertCanSeeTableRecords([$existing]);

        $instance = $component->instance();
        $expectedEvent = "echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated";
        $listeners = $instance->getListeners();
        $this->assertArrayHasKey($expectedEvent, $listeners);
        $this->assertSame('resetAttendanceTable', $listeners[$expectedEvent]);

        $cachedRecords = $instance->getTableRecords();

        $newCheckIn = $this->createAttendance($trainer);

        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($cachedRecords));
        $this->assertNotContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $instance->resetAttendanceTable();

        $this->assertContains($newCheckIn->id, $this->tableRecordIds($instance->getTableRecords()));

        $component->call('resetAttendanceTable')
            ->assertCanSeeTableRecords([$newCheckIn]);
    }

    public function test_tab_badges_read_from_the_central_cache_and_refresh_after_a_write(): void
    {
        Date::setTestNow('2026-11-27 12:00:00');

        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $this->createAttendanceWithCreatedAt($member, '2026-11-27 09:00:00');
        $this->createAttendanceWithCreatedAt($member, '2026-11-19 09:00:00');

        $key = ReportCacheService::getAttendanceTabCountsCacheKey($this->gym->id, GymMember::class);
        $this->seedTabCountsCache($key, ['today' => 99, 'week' => 99, 'month' => 99, 'all' => 99]);

        $component = Livewire::test(ListGymMemberAttendances::class);
        $this->assertSame([99, 99, 99, 99], $this->badges($component->instance()));

        $this->createAttendanceWithCreatedAt($member, '2026-11-27 10:00:00');

        $this->assertFalse(Cache::has($key));
        $this->assertSame([99, 99, 99, 99], $this->badges($component->instance()));

        $component->call('resetAttendanceTable');

        $this->assertSame([2, 2, 3, 3], $this->badges($component->instance()));
    }

    public function test_trainer_tab_badges_use_their_own_key_and_refresh(): void
    {
        Date::setTestNow('2026-11-27 12:00:00');

        $trainer = Trainer::factory()->create(['gym_id' => $this->gym->id]);
        $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 09:00:00');

        $key = ReportCacheService::getAttendanceTabCountsCacheKey($this->gym->id, Trainer::class);
        $this->seedTabCountsCache($key, ['today' => 99, 'week' => 99, 'month' => 99, 'all' => 99]);

        $component = Livewire::test(ListTrainerAttendances::class);
        $this->assertSame([99, 99, 99, 99], $this->badges($component->instance()));

        $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 10:00:00');
        $component->call('resetAttendanceTable');

        $this->assertSame([2, 2, 2, 2], $this->badges($component->instance()));
    }

    public function test_member_attendance_list_keeps_filters_and_pagination_when_refreshed(): void
    {
        // created_at is stored with second precision; pin the rows so the
        // refreshed row stays on page 2 instead of drifting on to page 1.
        Date::setTestNow('2026-11-27 12:00:00');

        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $this->createAttendanceWithCreatedAt($member, '2026-11-27 11:30:00');
        $this->createAttendanceWithCreatedAt($member, '2026-11-27 11:00:00');
        $third = $this->createAttendanceWithCreatedAt($member, '2026-11-27 10:30:00');

        $component = Livewire::test(ListGymMemberAttendances::class)
            ->filterTable('status', AttendanceStatus::Present->value)
            ->set('tableRecordsPerPage', 2)
            ->set('activeTab', 'all')
            ->set('paginators.page', 2)
            ->assertSet('tableFilters.status.value', AttendanceStatus::Present->value)
            ->assertSet('paginators.page', 2)
            ->assertCanSeeTableRecords([$third]);

        $newCheckIn = $this->createAttendanceWithCreatedAt($member, '2026-11-27 10:00:00');

        $component->call('resetAttendanceTable')
            ->assertSet('activeTab', 'all')
            ->assertSet('tableFilters.status.value', AttendanceStatus::Present->value)
            ->assertSet('paginators.page', 2)
            ->assertCanSeeTableRecords([$newCheckIn]);
    }

    public function test_trainer_attendance_list_keeps_filters_and_pagination_when_refreshed(): void
    {
        // created_at is stored with second precision; pin the rows so the
        // refreshed row stays on page 2 instead of drifting on to page 1.
        Date::setTestNow('2026-11-27 12:00:00');

        $trainer = Trainer::factory()->create(['gym_id' => $this->gym->id]);
        $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 11:30:00');
        $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 11:00:00');
        $third = $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 10:30:00');

        $component = Livewire::test(ListTrainerAttendances::class)
            ->filterTable('status', AttendanceStatus::Present->value)
            ->set('tableRecordsPerPage', 2)
            ->set('paginators.page', 2)
            ->assertSet('tableFilters.status.value', AttendanceStatus::Present->value)
            ->assertSet('paginators.page', 2)
            ->assertCanSeeTableRecords([$third]);

        $newCheckIn = $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 10:00:00');

        $component->call('resetAttendanceTable')
            ->assertSet('tableFilters.status.value', AttendanceStatus::Present->value)
            ->assertSet('paginators.page', 2)
            ->assertCanSeeTableRecords([$newCheckIn]);
    }

    private function createAttendance(GymMember|Trainer $attendanceable, int $minutesAgo = 0): Attendances
    {
        return $attendanceable->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now()->subMinutes($minutesAgo),
            'status' => AttendanceStatus::Present,
        ]);
    }

    private function createAttendanceWithCreatedAt(GymMember|Trainer $attendanceable, string $createdAt): Attendances
    {
        $attendance = $attendanceable->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => Date::parse($createdAt),
            'status' => AttendanceStatus::Present,
        ]);

        $attendance->forceFill([
            'created_at' => Date::parse($createdAt),
            'updated_at' => Date::parse($createdAt),
        ])->save();

        return $attendance;
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function seedTabCountsCache(string $key, array $counts): void
    {
        Cache::put($key, $counts, now()->addMinutes(15));
        Cache::put("illuminate:cache:flexible:created:{$key}", now()->getTimestamp(), now()->addMinutes(15));
    }

    /**
     * @return array<int, int|float|string|null>
     */
    private function badges(object $component): array
    {
        return array_map(
            fn ($tab) => $tab->getBadge(),
            array_values($component->getCachedTabs())
        );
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

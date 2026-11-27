<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\AttendanceStatus;
use App\Filament\Admin\Clusters\Reports\Widgets\RealtimeAttendanceWidget;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class RealtimeAttendanceWidgetTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-24 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->gym = Gym::factory()->create();
        $this->actingAs(User::factory()->create());
        Filament::setTenant($this->gym);
    }

    public function test_panel_listens_for_attendance_updates_on_the_gym_private_channel(): void
    {
        $component = Livewire::test(RealtimeAttendanceWidget::class);
        $listeners = (new ReflectionMethod($component->instance(), 'getListeners'))->invoke($component->instance());

        $this->assertSame(
            'refreshAttendance',
            $listeners["echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated"] ?? null
        );
        $this->assertArrayNotHasKey("attendance.{$this->gym->id}", $listeners);
    }

    public function test_private_channel_event_refreshes_figures_after_check_in_and_check_out(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $member->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now(),
            'check_out_time' => now()->addHour(),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
        ]);

        $component = Livewire::test(RealtimeAttendanceWidget::class);
        $component->assertSet('currentlyIn', 0)
            ->assertSet('todayTotal', 1)
            ->assertSet('peakToday', 1);

        $member->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now(),
            'status' => AttendanceStatus::Present,
            'check_in_result' => 'granted',
        ]);

        $component->dispatch("echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated")
            ->assertSet('currentlyIn', 1)
            ->assertSet('todayTotal', 2)
            ->assertSet('peakToday', 2);

        Attendances::query()
            ->where('gym_id', $this->gym->id)
            ->whereNull('check_out_time')
            ->update(['check_out_time' => now()->addMinute()]);

        $component->dispatch("echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated")
            ->assertSet('currentlyIn', 0)
            ->assertSet('todayTotal', 2)
            ->assertSet('peakToday', 2);
    }

    public function test_panel_view_has_no_polling_or_public_channel_subscription(): void
    {
        $view = (string) file_get_contents(resource_path('views/filament/clusters/reports/widgets/realtime-attendance-widget.blade.php'));

        $this->assertStringNotContainsString('wire:poll', $view);
        $this->assertStringNotContainsString('Echo.channel', $view);
        $this->assertStringNotContainsString('AttendanceUpdated', $view);
    }
}

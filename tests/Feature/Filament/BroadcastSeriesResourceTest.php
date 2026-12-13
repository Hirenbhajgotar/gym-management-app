<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\BroadcastSeriesResource\Pages\ListBroadcastSeries;
use App\Filament\Admin\Resources\BroadcastSeriesResource\Pages\ViewBroadcastSeries;
use App\Filament\Admin\Resources\BroadcastSeriesResource\RelationManagers\RunsRelationManager;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\WhatsAppSetupTestCase;

final class BroadcastSeriesResourceTest extends WhatsAppSetupTestCase
{
    private User $user;

    private Gym $gym;

    private WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();

        /** @var Gym $gym */
        $gym = Filament::getTenant();
        $this->gym = $gym;

        config(['services.twilio.use_sandbox' => false]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $this->gym->id,
            'total_credits' => 100,
            'used_credits' => 0,
            'remaining_credits' => 100,
        ]);

        GymMember::factory()->count(3)->create(['gym_id' => $this->gym->id]);

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'display_name' => 'Daily Reminder',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);

        /** @var Role $role */
        $role = Role::query()
            ->where('name', DefaultRole::GYM_OWNER->value)
            ->where('gym_id', $this->gym->id)
            ->firstOrFail();

        $role->syncPermissions(Permission::query()
            ->whereIn('name', [
                'view_any_broadcast_series',
                'view_broadcast_series',
                'update_broadcast_series',
            ])
            ->get());

        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeSeries(array $overrides = []): BroadcastSeries
    {
        return BroadcastSeries::factory()->create(array_merge([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'template_display_name' => 'Daily Reminder',
            'status' => BroadcastSeriesStatusEnum::ACTIVE,
            'clock_times' => ['09:00'],
            'next_run_at' => now()->addDay(),
        ], $overrides));
    }

    #[Test]
    public function it_lists_only_series_belonging_to_the_current_tenant(): void
    {
        $own = BroadcastSeries::factory()->count(2)->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
        ]);

        $otherGym = Gym::factory()->create();
        $other = BroadcastSeries::factory()->create(['gym_id' => $otherGym->id]);

        /** @var Testable $page */
        $page = Livewire::test(ListBroadcastSeries::class);

        $page->assertCanSeeTableRecords($own)
            ->assertCanNotSeeTableRecords([$other]);
    }

    #[Test]
    public function it_shows_series_details_and_its_run_history(): void
    {
        $series = $this->makeSeries([
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'generated_runs' => 2,
        ]);

        $scheduled = WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'broadcast_series_id' => $series->id,
            'status' => WhatsAppBroadcastStatusEnum::SCHEDULED,
            'scheduled_at' => now()->addDay(),
            'target_count' => 3,
        ]);
        $completed = WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'broadcast_series_id' => $series->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'scheduled_at' => now()->subDay(),
            'sent_count' => 3,
        ]);

        /** @var Testable $page */
        $page = Livewire::test(ViewBroadcastSeries::class, ['record' => $series->getKey()]);

        $page->assertSee('Daily Reminder')
            ->assertSee('Daily');

        /** @var Testable $history */
        $history = Livewire::test(RunsRelationManager::class, [
            'ownerRecord' => $series,
            'pageClass' => ViewBroadcastSeries::class,
        ]);

        $history->assertCanSeeTableRecords([$scheduled, $completed]);
    }

    #[Test]
    public function it_pauses_resumes_edits_timing_and_cancels_from_the_resource_table(): void
    {
        $this->travelTo('2026-12-11 08:00:00');

        $series = $this->makeSeries();

        /** @var Testable $page */
        $page = Livewire::test(ListBroadcastSeries::class);

        $page->callTableAction('pause', $series);
        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $series->fresh()->status);

        $page->callTableAction('resume', $series->fresh());
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $series->fresh()->status);
        $this->assertSame(1, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->count());

        // Replace the whole repeater state: passing partial data to a mounted
        // Filament action only patches individual item keys.
        $page->mountTableAction('editTiming', $series->fresh());
        $statePath = 'mountedTableActionsData.' . array_key_last($page->instance()->mountedTableActionsData);
        $page->set($statePath . '.clock_times', [['time' => '18:00']]);
        $page->set($statePath . '.end_date', null);
        $page->set($statePath . '.max_runs', null);
        $page->callMountedTableAction();
        $this->assertSame(['18:00'], $series->fresh()->clock_times);
        $this->assertSame('2026-12-12 18:00:00', $series->fresh()->next_run_at?->format('Y-m-d H:i:s'));

        $page->callTableAction('cancel', $series->fresh());
        $this->assertSame(BroadcastSeriesStatusEnum::CANCELLED, $series->fresh()->status);
        $this->assertNull($series->fresh()->next_run_at);
        $this->assertSame(0, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->count());
    }

    #[Test]
    public function it_edits_the_cadence_and_anchor_from_the_resource_table(): void
    {
        $this->travelTo('2026-12-11 08:00:00');

        $series = $this->makeSeries();

        /** @var Testable $page */
        $page = Livewire::test(ListBroadcastSeries::class);

        $page->mountTableAction('editTiming', $series);
        $statePath = 'mountedTableActionsData.' . array_key_last($page->instance()->mountedTableActionsData);

        $page->set($statePath . '.cadence', BroadcastSeriesCadenceEnum::WEEKLY->value);
        $page->set($statePath . '.anchor_weekday', 1);
        $page->set($statePath . '.clock_times', [['time' => '09:00']]);
        $page->set($statePath . '.end_date', null);
        $page->set($statePath . '.max_runs', null);
        $page->callMountedTableAction();

        $updated = $series->fresh();
        $this->assertSame(BroadcastSeriesCadenceEnum::WEEKLY, $updated->cadence);
        $this->assertSame(1, $updated->anchor_date?->dayOfWeekIso);
        $this->assertSame('2026-12-21 09:00:00', $updated->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame($this->template->id, $updated->whatsapp_template_id);
        $this->assertSame(1, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->where('scheduled_at', '2026-12-14 09:00:00')
            ->count());
    }

    #[Test]
    public function a_role_without_the_update_permission_cannot_manage_series(): void
    {
        $managerRole = Role::query()->firstOrCreate([
            'name' => DefaultRole::MANAGER->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);
        $managerRole->syncPermissions(Permission::query()
            ->whereIn('name', ['view_any_broadcast_series', 'view_broadcast_series'])
            ->get());

        $manager = User::factory()->create();
        $manager->gyms()->attach($this->gym);
        $manager->assignRole(DefaultRole::MANAGER->value);
        $manager->load('gyms');

        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($manager);

        $this->assertFalse($manager->can('update_broadcast_series'));
        $this->assertTrue($manager->can('view_any_broadcast_series'));
    }

    #[Test]
    public function the_resource_renders_sent_failed_and_skipped_run_counts(): void
    {
        $series = $this->makeSeries();

        foreach ([1, 2, 3] as $index) {
            WhatsAppBroadcast::factory()->create([
                'gym_id' => $this->gym->id,
                'whatsapp_template_id' => $this->template->id,
                'broadcast_series_id' => $series->id,
                'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
                'sent_count' => 1,
                'scheduled_at' => now()->subDays($index),
            ]);
        }
        foreach ([1, 2] as $index) {
            WhatsAppBroadcast::factory()->create([
                'gym_id' => $this->gym->id,
                'whatsapp_template_id' => $this->template->id,
                'broadcast_series_id' => $series->id,
                'status' => WhatsAppBroadcastStatusEnum::FAILED,
                'scheduled_at' => now()->subDays($index + 3),
            ]);
        }
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'broadcast_series_id' => $series->id,
            'status' => WhatsAppBroadcastStatusEnum::SKIPPED,
            'skip_reason' => 'Cooldown active',
            'scheduled_at' => now()->subDays(6),
        ]);

        $this->assertSame(3, $series->sentRunsCount());
        $this->assertSame(2, $series->failedRunsCount());
        $this->assertSame(1, $series->skippedRunsCount());

        /** @var Testable $list */
        $list = Livewire::test(ListBroadcastSeries::class);

        $list->assertSeeText('Sent runs')
            ->assertSeeText('Failed runs')
            ->assertSeeText('Skipped runs')
            ->assertSeeTextInOrder(['3', '2', '1']);

        /** @var Testable $detail */
        $detail = Livewire::test(ViewBroadcastSeries::class, ['record' => $series->getKey()]);

        $detail->assertSeeText('Sent runs')
            ->assertSeeText('Failed runs')
            ->assertSeeText('Skipped runs');
    }

    #[Test]
    public function the_resource_shows_the_stored_pause_warning_and_what_to_fix(): void
    {
        $reason = "Template 'Daily Reminder' is deactivated. Reactivate it in WhatsApp Templates and then resume the series.";

        $series = $this->makeSeries([
            'status' => BroadcastSeriesStatusEnum::PAUSED,
            'next_run_at' => null,
            'pause_reason' => $reason,
        ]);

        /** @var Testable $list */
        $list = Livewire::test(ListBroadcastSeries::class);

        $list->assertSeeText($reason);

        /** @var Testable $detail */
        $detail = Livewire::test(ViewBroadcastSeries::class, ['record' => $series->getKey()]);

        $detail->assertSeeText($reason)
            ->assertSeeText('Fix the template');
    }

    #[Test]
    public function resuming_a_series_with_an_invalid_template_keeps_it_paused_and_shows_the_warning(): void
    {
        $this->template->update(['is_active' => false]);

        $series = $this->makeSeries([
            'status' => BroadcastSeriesStatusEnum::PAUSED,
            'next_run_at' => null,
            'pause_reason' => "Template 'Daily Reminder' is deactivated. Reactivate it in WhatsApp Templates and then resume the series.",
        ]);

        /** @var Testable $page */
        $page = Livewire::test(ListBroadcastSeries::class);

        $page->callTableAction('resume', $series);

        $paused = $series->fresh();
        $this->assertSame(BroadcastSeriesStatusEnum::PAUSED, $paused->status);
        $this->assertNull($paused->next_run_at);
        $this->assertStringContainsString('deactivated', (string) $paused->pause_reason);
        $this->assertSame(0, WhatsAppBroadcast::query()
            ->where('broadcast_series_id', $series->id)
            ->where('status', WhatsAppBroadcastStatusEnum::SCHEDULED)
            ->count());

        $page->assertSeeText('deactivated');
    }
}

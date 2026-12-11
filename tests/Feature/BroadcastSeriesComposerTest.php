<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\Broadcast;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;

#[CoversClass(Broadcast::class)]
final class BroadcastSeriesComposerTest extends WhatsAppSetupTestCase
{
    private User $user;

    private Gym $gym;

    private WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();

        $gym = Filament::getTenant();
        assert($gym instanceof Gym);
        $this->gym = $gym;

        config(['services.twilio.use_sandbox' => false]);

        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $this->gym->id,
            'total_credits' => 100,
            'used_credits' => 0,
            'remaining_credits' => 100,
        ]);

        GymMember::factory()->count(3)->create([
            'gym_id' => $this->gym->id,
        ]);

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'display_name' => 'Daily Reminder',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);
    }

    private function createTestPage(): Testable
    {
        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        return Livewire::test(Broadcast::class);
    }

    /**
     * @return list<int>
     */
    private function memberIds(): array
    {
        return GymMember::query()->where('gym_id', $this->gym->id)->pluck('id')->all();
    }

    #[Test]
    public function it_saves_a_daily_filter_series_without_creating_a_broadcast(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'variables' => ['name' => '[member_name]'],
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_clock_time' => '09:00',
        ]);
        $page->set('data.broadcast_mode', 'filter');
        $page->set('data.filters', []);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(BroadcastSeries::CADENCE_DAILY, $series->cadence);
        $this->assertSame(BroadcastSeries::AUDIENCE_MODE_FILTER, $series->audience_mode);
        $this->assertSame(['09:00'], $series->clock_times);
        $this->assertSame(['name' => '[member_name]'], $series->template_variables);
        $this->assertSame('Daily Reminder', $series->template_display_name);
        $this->assertSame('2026-12-11 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertSame(0, $series->generated_runs);

        $this->assertDatabaseCount('whatsapp_broadcasts', 0);

        $credit = WhatsAppMessageCredit::query()->where('gym_id', $this->gym->id)->first();
        assert($credit instanceof WhatsAppMessageCredit);
        $this->assertSame(100, $credit->remaining_credits);
    }

    #[Test]
    public function it_saves_a_daily_series_for_selected_members(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_clock_time' => '18:30',
        ]);
        $page->set('data.broadcast_mode', 'member');
        $page->set('data.selected_member_ids', $memberIds);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(BroadcastSeries::AUDIENCE_MODE_MEMBER, $series->audience_mode);
        $this->assertSame($memberIds, $series->selected_member_ids);
        $this->assertSame(['member_ids' => $memberIds], $series->target_filters);
        $this->assertSame('2026-12-11 18:30:00', $series->next_run_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('whatsapp_broadcasts', 0);
    }

    #[Test]
    public function it_allows_saving_a_series_when_the_daily_allowance_is_already_exhausted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 1,
            'broadcast_cooldown_minutes' => 0,
        ]);

        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::SCHEDULED,
            'created_at' => now(),
        ]);

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_clock_time' => '09:00',
        ]);
        $page->set('data.broadcast_mode', 'filter');
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->assertActionEnabled('sendBroadcastAction');

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $this->assertDatabaseHas('broadcast_series', [
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => BroadcastSeries::STATUS_ACTIVE,
        ]);

        // The pre-existing broadcast is still the only run; saving a series
        // created no broadcast row and consumed no allowance.
        $this->assertSame(1, WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->count());
    }

    #[Test]
    public function it_shows_the_daily_recurrence_in_the_confirmation_modal(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_clock_time' => '09:00',
        ]);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->mountAction('sendBroadcastAction')
            ->assertSeeText('Schedule: Daily at 9:00 AM')
            ->assertSeeText('This will be scheduled for Daily at 9:00 AM');
    }

    #[Test]
    public function it_reveals_the_recurring_control_only_in_later_mode(): void
    {
        $page = $this->createTestPage();

        $page->assertDontSee('Repeat daily');

        $page->set('data.schedule_type', 'later');
        $page->assertSee('Repeat daily');

        $page->set('data.recurring_enabled', true);
        $page->assertSee('Daily send time');
    }
}

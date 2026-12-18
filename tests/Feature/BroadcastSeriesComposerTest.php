<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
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
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TimePicker;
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
     * @param  list<string>  $times
     * @return list<array{time: string}>
     */
    private function clockTimes(array $times): array
    {
        return array_map(static fn (string $time): array => ['time' => $time], $times);
    }

    /**
     * Repeater state is a map of item arrays; replacing the whole state mirrors
     * an operator editing the send-times control.
     *
     * @param  list<string>  $times
     */
    private function setClockTimes(Testable $page, array $times): void
    {
        $page->set('data.recurring_clock_times', $this->clockTimes($times));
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
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('data.broadcast_mode', 'filter');
        $page->set('data.filters', []);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(BroadcastSeriesCadenceEnum::DAILY, $series->cadence);
        $this->assertSame(BroadcastAudienceModeEnum::FILTER, $series->audience_mode);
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
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['18:30']),
        ]);
        $this->setClockTimes($page, ['18:30']);
        $page->set('data.broadcast_mode', 'member');
        $page->set('data.selected_member_ids', $memberIds);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(BroadcastAudienceModeEnum::MEMBER, $series->audience_mode);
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
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('data.broadcast_mode', 'filter');
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->assertActionEnabled('sendBroadcastAction');

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $this->assertDatabaseHas('broadcast_series', [
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => BroadcastSeriesStatusEnum::ACTIVE->value,
        ]);

        // The pre-existing broadcast is still the only run; saving a series
        // created no broadcast row and consumed no allowance.
        $this->assertSame(1, WhatsAppBroadcast::query()->where('gym_id', $this->gym->id)->count());
    }

    #[Test]
    public function it_saves_a_weekly_series_with_the_chosen_weekday(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::WEEKLY->value,
            'recurring_weekday' => 1,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(BroadcastSeriesCadenceEnum::WEEKLY, $series->cadence);
        $this->assertSame(1, $series->anchor_date?->dayOfWeekIso);
        $this->assertSame('2026-12-14 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_saves_a_monthly_series_and_clamps_the_first_run_to_a_short_month(): void
    {
        $this->travelTo(Carbon::parse('2026-02-01 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::MONTHLY->value,
            'recurring_day' => 31,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(BroadcastSeriesCadenceEnum::MONTHLY, $series->cadence);
        $this->assertSame(31, $series->anchor_date?->day);
        $this->assertSame('2026-02-28 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_saves_a_yearly_series_with_a_leap_day_anchor(): void
    {
        $this->travelTo(Carbon::parse('2026-01-01 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::YEARLY->value,
            'recurring_month' => 2,
            'recurring_day' => 29,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(BroadcastSeriesCadenceEnum::YEARLY, $series->cadence);
        $this->assertSame(2, $series->anchor_date?->month);
        $this->assertSame(29, $series->anchor_date?->day);
        $this->assertSame('2026-02-28 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_accepts_multiple_clock_times_in_the_composer(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['18:00', '09:00']),
        ]);
        $this->setClockTimes($page, ['18:00', '09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame(['09:00', '18:00'], $series->clock_times);
        $this->assertSame('2026-12-11 09:00:00', $series->next_run_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function it_saves_end_date_and_maximum_runs_together(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
            'recurring_end_date' => '2026-12-31',
            'recurring_max_runs' => 4,
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!');

        $series = BroadcastSeries::query()->where('gym_id', $this->gym->id)->first();
        assert($series instanceof BroadcastSeries);

        $this->assertSame('2026-12-31', $series->end_date?->format('Y-m-d'));
        $this->assertSame(4, $series->max_runs);
        $this->assertSame(BroadcastSeriesStatusEnum::ACTIVE, $series->status);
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
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->mountAction('sendBroadcastAction')
            ->assertSeeText('Schedule: Daily at 9:00 AM')
            ->assertSeeText('This will be scheduled for Daily at 9:00 AM');
    }

    #[Test]
    public function it_shows_the_series_confirmation_after_saving_a_series(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->assertNotified('Broadcast Series Created!')
            ->assertSee('Send another')
            ->assertSee('First run Dec 11, 2026 9:00 AM');
    }

    #[Test]
    public function send_another_after_saving_a_series_returns_to_a_clean_composer(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
            'recurring_clock_times' => $this->clockTimes(['09:00']),
        ]);
        $this->setClockTimes($page, ['09:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->call('sendBroadcast')
            ->call('sendAnother')
            ->assertSet('lastSeriesId', null)
            ->assertSet('lastBroadcastId', null)
            ->assertSet('data.template_id', '')
            ->assertSet('data.schedule_type', 'now')
            ->assertSet('data.recurring_enabled', false)
            ->assertSet('targetCount', 0)
            ->assertSet('selectedMemberIds', [])
            ->assertSet('excludedMemberIds', [])
            ->assertSee('Audience Filtering');
    }

    #[Test]
    public function it_summarises_cadence_multiple_times_and_the_first_bound_reached(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 08:00:00'));

        $memberIds = $this->memberIds();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::WEEKLY->value,
            'recurring_weekday' => 1,
            'recurring_clock_times' => $this->clockTimes(['09:00', '18:00']),
            'recurring_end_date' => '2026-12-31',
            'recurring_max_runs' => 4,
        ]);
        $this->setClockTimes($page, ['09:00', '18:00']);
        $page->set('targetCount', count($memberIds));
        $page->set('selectedMemberIds', $memberIds);

        $page->mountAction('sendBroadcastAction')
            ->assertSeeText('Every Monday at 9:00 AM and 6:00 PM')
            ->assertSeeText('up to 4 runs')
            ->assertSeeText('until Dec 31, 2026')
            ->assertSeeText('whichever comes first');
    }

    #[Test]
    public function it_hides_the_delete_control_when_only_one_send_time_remains(): void
    {
        $page = $this->createTestPage();
        $page->set('data.schedule_type', 'later');
        $page->set('data.recurring_enabled', true);
        $page->set('data.recurring_clock_times', $this->clockTimes(['09:00']));

        $this->assertFalse($this->clockTimesRepeater($page)->isDeletable());

        $page->set('data.recurring_clock_times', $this->clockTimes(['09:00', '18:00']));

        $this->assertTrue($this->clockTimesRepeater($page)->isDeletable());

        $page->set('data.recurring_clock_times', $this->clockTimes(['09:00']));

        $this->assertFalse(
            $this->clockTimesRepeater($page)->isDeletable(),
            'Deleting down to the last send time must hide the delete control again.',
        );
    }

    #[Test]
    public function send_time_fields_bind_live_so_the_schedule_preview_refreshes(): void
    {
        $repeater = $this->clockTimesRepeater($this->createTestPage());

        $this->assertTrue(
            $repeater->isLive(),
            'Adding or removing a send time must re-render the schedule preview.',
        );

        $timePicker = collect($repeater->getChildComponents())
            ->first(fn (mixed $component): bool => $component instanceof TimePicker);

        assert($timePicker instanceof TimePicker);

        $this->assertTrue(
            $timePicker->isLive(),
            'Editing a send time must re-render the schedule preview.',
        );
    }

    #[Test]
    public function schedule_preview_source_fields_bind_live(): void
    {
        $page = $this->createTestPage();

        foreach ([
            'recurring_cadence' => 'the cadence',
            'recurring_weekday' => 'the weekday choice',
            'recurring_month' => 'the month',
            'recurring_day' => 'the day of month',
            'recurring_end_date' => 'the end date',
            'recurring_max_runs' => 'the maximum runs',
        ] as $key => $label) {
            $this->assertTrue(
                $this->formField($page, $key)->isLive(),
                "Changing {$label} must re-render the schedule preview.",
            );
        }
    }

    private function formField(Testable $page, string $keySuffix): Field
    {
        $field = collect($page->instance()->form->getFlatComponents(withHidden: true))
            ->first(fn (mixed $component): bool => $component instanceof Field
                && str_ends_with((string) $component->getKey(), $keySuffix));

        $this->assertInstanceOf(Field::class, $field, "No form field ends with {$keySuffix}.");

        return $field;
    }

    private function clockTimesRepeater(Testable $page): Repeater
    {
        $repeater = $this->formField($page, 'recurring_clock_times');

        $this->assertInstanceOf(Repeater::class, $repeater);

        return $repeater;
    }

    #[Test]
    public function it_reveals_cadence_anchors_bounds_and_timezone_copy_in_later_mode(): void
    {
        $page = $this->createTestPage();

        $page->assertDontSee('Repeat as a series');

        $page->set('data.schedule_type', 'later');
        $page->assertSee('Repeat as a series');

        $page->set('data.recurring_enabled', true);
        $page->assertSee('Cadence')
            ->assertSee('Send times')
            ->assertSee('app timezone')
            ->assertSee('up to five minutes after the chosen time')
            ->assertSee('End date')
            ->assertSee('Maximum runs')
            ->assertDontSee('Weekday');

        $page->set('data.recurring_cadence', BroadcastSeriesCadenceEnum::WEEKLY->value);
        $page->assertSee('Weekday');

        $page->set('data.recurring_cadence', BroadcastSeriesCadenceEnum::MONTHLY->value);
        $page->assertSee('Day of month');

        $page->set('data.recurring_cadence', BroadcastSeriesCadenceEnum::YEARLY->value);
        $page->assertSee('Month')
            ->assertSee('Day of month');
    }
}

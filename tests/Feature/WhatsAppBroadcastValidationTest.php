<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppBillingModeEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\Broadcast;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;

#[CoversClass(Broadcast::class)]
final class WhatsAppBroadcastValidationTest extends WhatsAppSetupTestCase
{
    protected User $user;

    protected Gym $gym;

    protected WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();

        $gym = Filament::getTenant();
        assert($gym instanceof Gym);
        $this->gym = $gym;

        Role::query()->firstOrCreate([
            'name' => DefaultRole::SUPER_ADMIN->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);
        $this->user->assignRole(DefaultRole::SUPER_ADMIN->value);

        config(['services.twilio.use_sandbox' => false]);

        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        WhatsAppMessageCredit::query()->firstOrCreate(
            ['gym_id' => $this->gym->id],
            [
                'total_credits' => 100,
                'used_credits' => 0,
                'remaining_credits' => 100,
            ]
        );

        $this->template = WhatsAppTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'name' => 'test_template',
            'display_name' => 'Test Template',
            'body' => 'Hello {{1}}',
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

    #[Test]
    public function it_requires_template_id(): void
    {
        $this->createTestPage()
            ->fillForm([
                'template_id' => null,
            ])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->call('sendBroadcast')
            ->assertHasFormErrors(['template_id']);
    }

    #[Test]
    public function it_requires_scheduled_at_when_schedule_type_is_later(): void
    {
        $this->createTestPage()
            ->set('data.schedule_type', 'later')
            ->fillForm([
                'template_id' => $this->template->id,
                'schedule_type' => 'later',
                'scheduled_at' => null,
            ])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->call('sendBroadcast')
            ->assertHasFormErrors(['scheduled_at']);
    }

    #[Test]
    public function it_keeps_send_disabled_for_a_one_time_later_schedule_without_a_date_and_time(): void
    {
        $page = $this->createTestPage();

        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'scheduled_at' => null,
        ]);
        $page->set('targetCount', 1);
        $page->set('selectedMemberIds', [1]);

        $page->assertActionDisabled('sendBroadcastAction');
        $this->assertSame(
            'Choose a schedule date and time to enable scheduling.',
            $page->instance()->getSendBlockedGuidance(),
        );

        $page->set('data.scheduled_at', now()->addDay()->format('Y-m-d H:i:s'));
        $page->assertActionEnabled('sendBroadcastAction');

        $page->set('data.scheduled_at', null);
        $page->assertActionDisabled('sendBroadcastAction');
    }

    #[Test]
    public function it_keeps_send_enabled_for_a_recurring_series_with_clock_times_and_no_scheduled_at(): void
    {
        $page = $this->createTestPage();

        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => 'daily',
            'recurring_clock_times' => [['time' => '09:00']],
            'scheduled_at' => null,
        ]);
        $page->set('targetCount', 1);
        $page->set('selectedMemberIds', [1]);

        $page->assertActionEnabled('sendBroadcastAction');
    }

    #[Test]
    public function it_fails_broadcast_when_no_members_are_selected_in_filtered_mode(): void
    {
        $this->createTestPage()
            ->fillForm([
                'template_id' => $this->template->id,
                'schedule_type' => 'now',
            ])
            ->set('selectedMemberIds', [])
            ->set('targetCount', 0)
            ->call('sendBroadcast')
            ->assertHasFormErrors(['broadcast_mode']);
    }

    #[Test]
    public function it_sends_broadcast_successfully_with_valid_data(): void
    {
        // A page-level send assertion must not execute the outbound pipeline:
        // the chunk jobs use Redis rate limiting, which is unavailable in the
        // test environment, and a failed job would replace the success notice.
        Queue::fake();

        $member = GymMember::factory()->create([
            'gym_id' => $this->gym->id,
            'membership_start' => now(),
            'membership_end' => now()->addMonth(),
            'allow_whatsapp_marketing' => true,
            'is_archived' => false,
            'phone' => '+1234567890',
        ]);

        $this->createTestPage()
            ->fillForm([
                'template_id' => $this->template->id,
                'schedule_type' => 'now',
            ])
            ->set('selectedMemberIds', [$member->id])
            ->set('targetCount', 1)
            ->call('sendBroadcast')
            ->assertNotified('Broadcast Started!')
            ->assertSeeText('Send another');
    }

    #[Test]
    public function it_fails_updated_filters_when_no_filters_are_selected(): void
    {
        $this->createTestPage()
            ->fillForm([
                'filters' => [
                    'plans' => null,
                    'trainers' => null,
                    'membership_type' => null,
                    'payment_status' => null,
                ],
            ])
            ->call('applyFilters')
            ->assertHasFormErrors(['broadcast_mode']);
    }

    #[Test]
    public function it_fails_updated_filters_when_zero_members_match(): void
    {
        $this->createTestPage()
            ->fillForm([
                'filters' => [
                    'membership_type' => 'active',
                ],
            ])
            ->call('applyFilters')
            ->assertHasFormErrors(['broadcast_mode']);
    }

    #[Test]
    public function it_succeeds_updated_filters_when_matching_members_are_found(): void
    {
        GymMember::factory()->create([
            'gym_id' => $this->gym->id,
            'membership_start' => now(),
            'membership_end' => now()->addMonth(),
            'allow_whatsapp_marketing' => true,
            'is_archived' => false,
            'phone' => '+1234567890',
        ]);

        $page = $this->createTestPage();
        $page->fillForm([
            'filters' => [
                'membership_type' => 'active',
            ],
        ]);
        $page->call('applyFilters');
        $page->assertHasNoFormErrors();
        $page->assertSet('filtersApplied', true);
        $page->assertSet('targetCount', 1);
    }

    #[Test]
    public function it_shows_credits_in_summary_stat_card_when_billing_mode_is_not_self_managed(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ]);

        $page = $this->createTestPage();
        $page->assertSee('Required Credits');
    }

    #[Test]
    public function it_shows_expected_cost_in_summary_stat_card_when_billing_mode_is_self_managed(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED,
        ]);

        $page = $this->createTestPage();
        $page->assertSee('Expected Cost');
    }

    #[Test]
    public function it_disables_send_until_template_and_recipients_are_present(): void
    {
        $page = $this->createTestPage();
        $page->assertActionDisabled('sendBroadcastAction');

        $page->fillForm(['template_id' => $this->template->id]);
        $page->assertActionDisabled('sendBroadcastAction');

        $page->set('targetCount', 1);
        $page->set('selectedMemberIds', [1]);
        $page->assertActionEnabled('sendBroadcastAction');
    }

    #[Test]
    public function it_summarises_the_broadcast_in_the_confirmation_modal(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ]);

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'now',
        ]);
        $page->set('targetCount', 2);
        $page->set('selectedMemberIds', [1, 2]);
        $page->set('excludedMemberIds', [3]);

        $page->mountAction('sendBroadcastAction')
            ->assertSeeText('Recipients: 2')
            ->assertSeeText('Template: Test Template')
            ->assertSeeText('Schedule: Send now')
            ->assertSeeText('This send uses 2 of your 100 credits')
            ->assertSeeText('Excluded: 1 recipient(s)');
    }

    #[Test]
    public function it_always_shows_the_excluded_count_even_when_zero(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ]);

        $this->createTestPage()
            ->fillForm([
                'template_id' => $this->template->id,
                'schedule_type' => 'now',
            ])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->set('excludedMemberIds', [])
            ->mountAction('sendBroadcastAction')
            ->assertSeeText('Excluded: 0 recipient(s)');
    }

    #[Test]
    public function it_labels_an_unscheduled_later_broadcast_clearly(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ]);

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $this->template->id,
            'schedule_type' => 'later',
            'scheduled_at' => null,
        ]);
        $page->set('targetCount', 1);
        $page->set('selectedMemberIds', [1]);

        // A one-time later schedule without a date is blocked, so the
        // confirmation modal never mounts. Assert the label on its data source
        // and the guidance shown on the page instead.
        $this->assertSame('Not scheduled yet', $page->instance()->getBroadcastConfirmationData()['schedule']);
        $page->assertActionDisabled('sendBroadcastAction')
            ->assertSeeText('Choose a schedule date and time to enable scheduling.')
            ->assertDontSee('Scheduled for not set');
    }

    #[Test]
    public function it_does_not_use_a_template_belonging_to_another_gym_in_the_summary(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED,
        ]);

        $otherGym = Gym::factory()->create();
        $foreignTemplate = WhatsAppTemplate::query()->create([
            'gym_id' => $otherGym->id,
            'name' => 'foreign_template',
            'display_name' => 'Other Gym Secret',
            'body' => 'Secret body',
            'category' => TemplateCategoryEnum::MARKETING,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);

        $this->createTestPage()
            ->fillForm([
                'template_id' => $foreignTemplate->id,
                'schedule_type' => 'now',
            ])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->mountAction('sendBroadcastAction')
            ->assertSeeText('Template: Not selected')
            ->assertDontSee('Other Gym Secret')
            ->assertDontSee('$0.01');
    }

    #[Test]
    public function it_shows_the_quota_cooldown_without_an_emoji(): void
    {
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'created_at' => now()->subMinutes(10),
        ]);

        $this->createTestPage()
            ->assertSee("Today's quota", escape: false)
            ->assertSee('Next broadcast available')
            ->assertDontSee('⏱');
    }

    #[Test]
    public function it_blocks_send_when_the_daily_quota_is_exhausted(): void
    {
        WhatsAppBroadcast::factory()->count(2)->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::SCHEDULED,
        ]);

        $this->createTestPage()
            ->fillForm(['template_id' => $this->template->id])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->assertSeeText('Daily broadcast limit reached');
    }

    #[Test]
    public function it_blocks_send_when_credits_are_insufficient(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ]);

        WhatsAppMessageCredit::query()
            ->where('gym_id', $this->gym->id)
            ->update(['remaining_credits' => 1]);

        $this->createTestPage()
            ->fillForm(['template_id' => $this->template->id])
            ->set('targetCount', 2)
            ->set('selectedMemberIds', [1, 2])
            ->assertSeeText('Insufficient credits');
    }

    #[Test]
    public function it_shows_the_tenant_allowance_and_cooldown(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 7,
            'broadcast_cooldown_minutes' => 42,
        ]);

        $this->createTestPage()
            ->assertSee('7/7 remaining', escape: false)
            ->assertSeeText('Cooldown: 42 minute(s) between broadcasts');
    }

    #[Test]
    public function it_names_the_exhausted_tenant_allowance_as_the_blocking_condition(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_daily_limit' => 1,
        ]);

        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::SCHEDULED,
        ]);

        $this->createTestPage()
            ->fillForm(['template_id' => $this->template->id])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->assertSeeText('Daily broadcast limit reached (1 of 1 used)');
    }

    #[Test]
    public function it_names_the_tenant_cooldown_as_the_blocking_condition(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_cooldown_minutes' => 30,
        ]);

        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'created_at' => now()->subMinutes(10),
        ]);

        $this->createTestPage()
            ->fillForm(['template_id' => $this->template->id])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->assertSeeText('Please wait')
            ->assertSeeText('minimum 30 minutes between sends');
    }

    #[Test]
    public function it_links_the_quota_to_the_broadcast_limits_settings_tab(): void
    {
        $this->createTestPage()
            ->assertSeeText('Adjust broadcast limits')
            ->assertSee('tab=broadcast_limits', escape: false);
    }

    #[Test]
    public function it_blocks_send_during_the_hourly_cooldown(): void
    {
        WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'created_at' => now()->subMinutes(10),
        ]);

        $this->createTestPage()
            ->fillForm(['template_id' => $this->template->id])
            ->set('targetCount', 1)
            ->set('selectedMemberIds', [1])
            ->assertSeeText('Please wait');
    }

    #[Test]
    public function it_names_the_meta_recipient_budget_as_the_blocking_condition(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA->value,
            'broadcast_daily_limit' => 2,
            'broadcast_cooldown_minutes' => 0,
            'broadcast_limit_source' => 'meta',
        ]);

        $this->createTestPage()
            ->fillForm(['template_id' => $this->template->id])
            ->set('targetCount', 3)
            ->set('selectedMemberIds', [1, 2, 3])
            ->assertSeeText("Meta's 24-hour recipient budget has 2 recipient(s) left; this send needs 3.")
            ->assertSeeText('Adjust the audience or wait for the window to reset.');
    }
}

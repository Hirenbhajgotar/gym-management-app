<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppBillingModeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\Broadcast;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\MembershipPlan;
use App\Models\Role;
use App\Models\Trainer;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;

#[CoversClass(Broadcast::class)]
final class WhatsAppBroadcastAudienceFiltersTest extends WhatsAppSetupTestCase
{
    protected User $user;

    protected Gym $gym;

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
    }

    private function createTestPage(): Testable
    {
        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        return Livewire::test(Broadcast::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createMember(array $attributes = []): GymMember
    {
        return GymMember::factory()->create(array_merge([
            'gym_id' => $this->gym->id,
            'membership_start' => now()->subDay(),
            'membership_end' => now()->addMonth(),
            'allow_whatsapp_marketing' => true,
            'is_archived' => false,
            'phone' => fake()->unique()->phoneNumber(),
            'payment_status' => 'pending',
        ], $attributes));
    }

    /**
     * @param  array<int, int>  $expected
     * @param  array<int, int>  $actual
     */
    private function assertSameMemberIds(array $expected, array $actual): void
    {
        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    #[Test]
    public function it_applies_multiple_plan_and_trainer_values_from_the_page(): void
    {
        $planA = MembershipPlan::factory()->create(['gym_id' => $this->gym->id]);
        $planB = MembershipPlan::factory()->create(['gym_id' => $this->gym->id]);
        $planC = MembershipPlan::factory()->create(['gym_id' => $this->gym->id]);
        $trainerA = Trainer::factory()->create(['gym_id' => $this->gym->id]);
        $trainerB = Trainer::factory()->create(['gym_id' => $this->gym->id]);

        $planATrainerA = $this->createMember([
            'gym_membership_plan_id' => $planA->id,
            'trainer_id' => $trainerA->id,
        ]);
        $planBTrainerA = $this->createMember([
            'gym_membership_plan_id' => $planB->id,
            'trainer_id' => $trainerA->id,
        ]);
        $this->createMember([
            'gym_membership_plan_id' => $planC->id,
            'trainer_id' => $trainerA->id,
        ]);
        $this->createMember([
            'gym_membership_plan_id' => $planA->id,
            'trainer_id' => $trainerB->id,
        ]);

        $page = $this->createTestPage();
        $page->fillForm([
            'filters' => [
                'plans' => [$planA->id, $planB->id],
                'trainers' => [$trainerA->id],
            ],
        ]);
        $page->call('applyFilters');

        $page->assertHasNoFormErrors()
            ->assertSet('filtersApplied', true)
            ->assertSet('targetCount', 2)
            ->assertSet('selectedMemberIds', [$planATrainerA->id, $planBTrainerA->id]);
    }

    #[Test]
    public function it_applies_multiple_validity_and_payment_status_values_from_the_page(): void
    {
        $activePending = $this->createMember([
            'membership_end' => now()->addMonth(),
            'payment_status' => 'pending',
        ]);
        $expiredCompleted = $this->createMember([
            'membership_end' => now()->subDay(),
            'payment_status' => 'completed',
        ]);
        $this->createMember([
            'membership_end' => now()->addMonth(),
            'payment_status' => 'failed',
        ]);

        $page = $this->createTestPage();
        $page->fillForm([
            'filters' => [
                'membership_type' => ['active', 'inactive'],
                'payment_status' => ['pending', 'completed'],
            ],
        ]);
        $page->call('applyFilters');

        $page->assertHasNoFormErrors()
            ->assertSet('targetCount', 2)
            ->assertSet('selectedMemberIds', [$activePending->id, $expiredCompleted->id]);
    }

    #[Test]
    public function it_keeps_a_scalar_filter_value_working_from_the_page(): void
    {
        $member = $this->createMember();
        $this->createMember([
            'membership_end' => now()->subDay(),
            'payment_status' => 'completed',
        ]);

        $page = $this->createTestPage();
        $page->fillForm([
            'filters' => [
                'plans' => null,
                'trainers' => null,
                'membership_type' => 'active',
                'payment_status' => null,
            ],
        ]);
        $page->call('applyFilters');

        $page->assertHasNoFormErrors()
            ->assertSet('targetCount', 1)
            ->assertSet('selectedMemberIds', [$member->id]);
    }

    #[Test]
    public function it_shows_the_filtered_recipient_count_and_required_credits_in_the_summary(): void
    {
        $this->createMember();
        $this->createMember();

        $page = $this->createTestPage();
        $page->fillForm([
            'filters' => [
                'membership_type' => ['active'],
            ],
        ]);
        $page->call('applyFilters');

        $page->assertHasNoFormErrors()
            ->assertSet('targetCount', 2)
            ->assertSeeText('Total Recipients')
            ->assertSeeText('Required Credits')
            ->assertSeeText('Wallet')
            ->assertSeeText('2');
    }

    #[Test]
    public function it_shows_expected_cost_based_on_the_filtered_recipient_count(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED,
        ]);
        $template = WhatsAppTemplate::query()->create([
            'gym_id' => $this->gym->id,
            'name' => 'cost_test_template',
            'display_name' => 'Cost Test Template',
            'body' => 'Hello',
            'category' => TemplateCategoryEnum::MARKETING,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);

        $this->createMember();
        $this->createMember();

        $page = $this->createTestPage();
        $page->fillForm([
            'template_id' => $template->id,
            'filters' => [
                'membership_type' => ['active'],
            ],
        ]);
        $page->call('applyFilters');

        $page->assertHasNoFormErrors()
            ->assertSet('targetCount', 2)
            ->assertSeeText('Expected Cost')
            ->assertSeeText('₹1.80');
    }

    #[Test]
    public function it_keeps_zero_match_guidance_and_no_recipients(): void
    {
        $page = $this->createTestPage();
        $page->fillForm([
            'filters' => [
                'membership_type' => ['active'],
            ],
        ]);
        $page->call('applyFilters');

        $page->assertHasFormErrors(['broadcast_mode'])
            ->assertSet('targetCount', 0)
            ->assertSet('selectedMemberIds', [])
            ->assertSet('filtersApplied', false)
            ->assertSeeText('No members match these filters');
    }

    #[Test]
    public function it_clears_filters_and_hides_the_filter_controls_in_member_mode(): void
    {
        $this->createMember();

        $page = $this->createTestPage();
        $page->fillForm([
            'filters' => [
                'membership_type' => ['active'],
            ],
        ]);
        $page->call('applyFilters')->assertHasNoFormErrors();
        $page->assertSee('Apply Filters')
            ->assertSee('Membership Plan');

        $page->fillForm(['broadcast_mode' => 'member']);

        $page->assertSet('data.filters.plans', null)
            ->assertSet('data.filters.trainers', null)
            ->assertSet('data.filters.membership_type', null)
            ->assertSet('data.filters.payment_status', null)
            ->assertDontSee('Apply Filters')
            ->assertDontSee('Membership Plan');

        $page->fillForm(['broadcast_mode' => 'filter']);

        $page->assertSee('Apply Filters')
            ->assertSee('Membership Plan');
    }
}

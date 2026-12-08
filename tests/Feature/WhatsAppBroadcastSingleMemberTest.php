<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Filament\Admin\Pages\WhatsApp\Broadcast;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;

#[CoversClass(Broadcast::class)]
final class WhatsAppBroadcastSingleMemberTest extends WhatsAppSetupTestCase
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

    #[Test]
    public function it_shows_the_member_picker_only_in_single_member_mode(): void
    {
        $page = $this->createTestPage();

        $page->assertDontSee('Select Member');

        $page->fillForm(['broadcast_mode' => 'member']);

        $page->assertSee('Select Member');
    }

    #[Test]
    public function it_selects_an_eligible_member_as_the_sole_recipient(): void
    {
        $chosen = $this->createMember(['name' => 'Chosen Member']);
        $this->createMember();
        $this->createMember();

        $page = $this->createTestPage();
        $page->fillForm([
            'broadcast_mode' => 'member',
            'selected_member_id' => $chosen->id,
        ]);
        $page->call('applyFilters');

        $page->assertHasNoFormErrors()
            ->assertSet('filtersApplied', true)
            ->assertSet('targetCount', 1)
            ->assertSet('selectedMemberIds', [$chosen->id])
            ->assertSeeText('Total Recipients')
            ->assertSeeText('Required Credits')
            ->assertSeeText('1');
    }

    #[Test]
    public function it_rejects_an_ineligible_member_supplied_directly_in_single_member_mode(): void
    {
        $optedOut = $this->createMember(['allow_whatsapp_marketing' => false]);
        $phoneLess = $this->createMember(['phone' => '']);
        $archived = $this->createMember(['is_archived' => true]);
        $otherGym = Gym::factory()->create();
        $fromOtherGym = GymMember::factory()->create([
            'gym_id' => $otherGym->id,
            'membership_start' => now()->subDay(),
            'membership_end' => now()->addMonth(),
            'allow_whatsapp_marketing' => true,
            'is_archived' => false,
            'phone' => fake()->unique()->phoneNumber(),
            'payment_status' => 'pending',
        ]);

        $page = $this->createTestPage();
        $page->fillForm(['broadcast_mode' => 'member']);

        foreach ([$optedOut, $phoneLess, $archived, $fromOtherGym] as $ineligible) {
            $page->fillForm(['selected_member_id' => $ineligible->id]);
            $page->call('applyFilters');

            $page->assertHasFormErrors(['selected_member_id'])
                ->assertSet('targetCount', 0)
                ->assertSet('selectedMemberIds', []);
        }
    }

    #[Test]
    public function it_counts_the_member_immediately_when_the_picker_selection_changes(): void
    {
        $chosen = $this->createMember();
        $this->createMember();

        $page = $this->createTestPage();
        $page->fillForm(['broadcast_mode' => 'member']);
        $page->set('data.selected_member_id', $chosen->id);

        $page->assertSet('targetCount', 1)
            ->assertSet('selectedMemberIds', [$chosen->id]);
    }

    #[Test]
    public function it_clears_the_single_member_selection_when_switching_to_filter_mode(): void
    {
        $chosen = $this->createMember();

        $page = $this->createTestPage();
        $page->fillForm([
            'broadcast_mode' => 'member',
            'selected_member_id' => $chosen->id,
        ]);
        $page->call('applyFilters');
        $page->assertSet('targetCount', 1);

        $page->fillForm(['broadcast_mode' => 'filter']);

        $page->assertSet('data.broadcast_mode', 'filter')
            ->assertSet('data.selected_member_id', null)
            ->assertSet('selectedMemberIds', [])
            ->assertSet('targetCount', 0)
            ->assertHasNoFormErrors();
    }
}

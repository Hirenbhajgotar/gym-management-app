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
final class WhatsAppBroadcastRecipientModalTest extends WhatsAppSetupTestCase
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

    private function applyFilterRecipients(Testable $page): void
    {
        $page->fillForm([
            'filters' => [
                'membership_type' => ['active'],
            ],
        ])->call('applyFilters')->assertHasNoFormErrors();
    }

    #[Test]
    public function it_shows_the_recipient_modal_with_a_total_count_and_member_table(): void
    {
        $first = $this->createMember(['name' => 'Modal Member One']);
        $second = $this->createMember(['name' => 'Modal Member Two']);

        $page = $this->createTestPage();
        $this->applyFilterRecipients($page);

        $page->assertSeeText('View recipients')
            ->mountAction('viewRecipients')
            ->assertSeeText('Total recipients: 2')
            ->assertSeeText($first->name)
            ->assertSeeText($second->name)
            ->assertSeeText('Phone')
            ->assertSeeText('Plan')
            ->assertSeeText('Status');
    }

    #[Test]
    public function it_shows_no_members_before_an_audience_is_applied(): void
    {
        $first = $this->createMember(['name' => 'Should Not Appear One']);
        $second = $this->createMember(['name' => 'Should Not Appear Two']);

        $page = $this->createTestPage();

        $page->mountAction('viewRecipients')
            ->assertSeeText('Total recipients: 0')
            ->assertSeeText('Apply filters or select members to see recipients.')
            ->assertCanNotSeeTableRecords([$first, $second]);
    }

    #[Test]
    public function it_removes_a_recipient_from_the_table_and_reduces_the_count(): void
    {
        $removed = $this->createMember(['name' => 'Removed Member']);
        $kept = $this->createMember(['name' => 'Kept Member']);

        $page = $this->createTestPage();
        $this->applyFilterRecipients($page);

        $page->assertSet('targetCount', 2)
            ->assertTableActionVisible('removeRecipient', $removed);

        $page->callTableAction('removeRecipient', $removed)
            ->assertSet('excludedMemberIds', [$removed->id])
            ->assertSet('targetCount', 1)
            ->assertSet('selectedMemberIds', [$kept->id]);

        $page->mountAction('viewRecipients')
            ->assertCanSeeTableRecords([$kept])
            ->assertCanNotSeeTableRecords([$removed])
            ->assertSeeText('Total recipients: 1')
            ->assertSeeText($kept->name)
            ->assertSeeText('Excluded (1)')
            ->assertSeeText($removed->name);
    }

    #[Test]
    public function it_keeps_an_excluded_recipient_out_when_filters_are_reapplied(): void
    {
        $removed = $this->createMember();
        $kept = $this->createMember();

        $page = $this->createTestPage();
        $this->applyFilterRecipients($page);

        $page->call('excludeMember', $removed->id)
            ->call('applyFilters')
            ->assertHasNoFormErrors()
            ->assertSet('targetCount', 1)
            ->assertSet('selectedMemberIds', [$kept->id])
            ->assertSet('excludedMemberIds', [$removed->id]);
    }

    #[Test]
    public function it_restores_an_excluded_recipient_from_the_modal(): void
    {
        $restored = $this->createMember(['name' => 'Restored Member']);
        $kept = $this->createMember(['name' => 'Kept Member']);

        $page = $this->createTestPage();
        $this->applyFilterRecipients($page);

        $page->call('excludeMember', $restored->id)
            ->assertSet('targetCount', 1);

        $page->mountAction('viewRecipients')
            ->assertSeeText('Excluded (1)')
            ->assertSeeText($restored->name)
            ->call('restoreMember', $restored->id)
            ->assertSet('targetCount', 2)
            ->assertSet('excludedMemberIds', [])
            ->assertSeeText('Total recipients: 2')
            ->assertSeeText('Excluded (0)')
            ->assertCanSeeTableRecords([$restored]);
    }

    #[Test]
    public function it_clears_exclusions_when_filters_are_cleared(): void
    {
        $member = $this->createMember();

        $page = $this->createTestPage();
        $this->applyFilterRecipients($page);

        $page->call('excludeMember', $member->id)
            ->assertSet('excludedMemberIds', [$member->id])
            ->call('clearFilters')
            ->assertSet('excludedMemberIds', [])
            ->assertSet('targetCount', 0)
            ->assertSet('selectedMemberIds', []);
    }

    #[Test]
    public function it_clears_exclusions_when_switching_modes(): void
    {
        $member = $this->createMember();

        $page = $this->createTestPage();
        $this->applyFilterRecipients($page);

        $page->call('excludeMember', $member->id)
            ->assertSet('excludedMemberIds', [$member->id])
            ->fillForm(['broadcast_mode' => 'member'])
            ->assertSet('excludedMemberIds', [])
            ->assertSet('targetCount', 0);
    }

    #[Test]
    public function it_keeps_an_excluded_single_member_out_after_recomputation(): void
    {
        $chosen = $this->createMember(['name' => 'Single Member']);
        $this->createMember(['name' => 'Other Member']);

        $page = $this->createTestPage();
        $page->fillForm([
            'broadcast_mode' => 'member',
            'selected_member_ids' => [$chosen->id],
        ])->call('applyFilters')->assertHasNoFormErrors();

        $page->call('excludeMember', $chosen->id)
            ->call('applyFilters')
            ->assertSet('targetCount', 0)
            ->assertSet('selectedMemberIds', [])
            ->assertSet('excludedMemberIds', [$chosen->id]);

        $page->mountAction('viewRecipients')
            ->assertSeeText('Total recipients: 0')
            ->assertSeeText('Excluded (1)');
    }
}

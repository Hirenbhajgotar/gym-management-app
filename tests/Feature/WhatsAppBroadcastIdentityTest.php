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
final class WhatsAppBroadcastIdentityTest extends WhatsAppSetupTestCase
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
    }

    private function createTestPage(): Testable
    {
        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        return Livewire::test(Broadcast::class);
    }

    #[Test]
    public function it_uses_the_broadcast_identity_without_changing_permissions(): void
    {
        $page = $this->createTestPage();

        self::assertSame('Broadcast', Broadcast::getNavigationLabel());
        self::assertSame('WhatsApp', Broadcast::getNavigationGroup());
        self::assertSame('heroicon-o-paper-airplane', Broadcast::getNavigationIcon());
        self::assertSame('broadcast', (new Broadcast())->getPagePermissionSlug());

        $page->assertSee('Broadcast');
    }

    #[Test]
    public function it_switches_modes_with_clean_reset(): void
    {
        $members = GymMember::factory()->count(2)->sequence(
            ['phone' => '+1234567890'],
            ['phone' => '+1234567891'],
        )->create([
            'gym_id' => $this->gym->id,
            'membership_start' => now(),
            'membership_end' => now()->addMonth(),
            'allow_whatsapp_marketing' => true,
            'is_archived' => false,
        ]);

        $page = $this->createTestPage();
        $page->assertSet('data.broadcast_mode', 'filter');

        $page->fillForm([
            'filters' => [
                'plans' => null,
                'trainers' => null,
                'membership_type' => 'active',
                'payment_status' => null,
            ],
        ]);
        $page->call('applyFilters');
        $expectedIds = $members->pluck('id')->sort()->values()->all();

        $page->assertHasNoFormErrors()
            ->assertSet('targetCount', 2)
            ->assertSet('selectedMemberIds', function (array $ids) use ($expectedIds): bool {
                sort($ids);

                return $ids === $expectedIds;
            });

        $page->set('excludedMemberIds', [$members->first()->id]);

        $page->fillForm([
            'filters' => [
                'plans' => null,
                'trainers' => null,
                'membership_type' => null,
                'payment_status' => null,
            ],
        ]);
        $page->call('applyFilters');
        $page->assertHasFormErrors(['broadcast_mode']);

        $page->fillForm(['broadcast_mode' => 'member']);

        $page->assertSet('data.broadcast_mode', 'member')
            ->assertSet('selectedMemberIds', [])
            ->assertSet('excludedMemberIds', [])
            ->assertSet('targetCount', 0)
            ->assertSet('filtersApplied', false)
            ->assertHasNoFormErrors()
            ->assertSee('Audience filter')
            ->assertSee('Selected members');

        $page->fillForm(['broadcast_mode' => 'filter']);

        $page->assertSet('data.broadcast_mode', 'filter')
            ->assertSet('selectedMemberIds', [])
            ->assertSet('excludedMemberIds', [])
            ->assertSet('targetCount', 0)
            ->assertSet('filtersApplied', false)
            ->assertHasNoFormErrors();
    }
}

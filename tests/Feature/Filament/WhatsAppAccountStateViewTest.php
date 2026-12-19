<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberQualityRatingEnum;
use App\Filament\Admin\Pages\WhatsAppSetup;
use App\Filament\SuperAdmin\Resources\WhatsAppAccountResource\Pages\ViewWhatsAppAccount;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\RolesAndPermissionsService;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\WhatsAppSetupTestCase;
use Throwable;

/**
 * Focused render check after adding the provider messaging limit and quality
 * rating to the existing account and phone-number views.
 */
final class WhatsAppAccountStateViewTest extends WhatsAppSetupTestCase
{
    protected function tearDown(): void
    {
        try {
            Filament::setCurrentPanel(null);
            Filament::setTenant(null, true);
        } catch (Throwable) {
            // A test may have failed before a panel was selected.
        }

        parent::tearDown();
    }

    #[Test]
    public function it_shows_the_provider_messaging_limit_and_quality_rating_on_the_account_view(): void
    {
        $gym = Gym::factory()->create();
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => 'view_state_waba',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_messaging_limit_tier' => WhatsAppMessagingLimitTierEnum::TIER_2K,
        ]);
        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+919876543111',
            'phone_number_sid' => 'PNviewstatephone',
            'country_code' => 'IN',
            'waba_phone_number_id' => 'view_state_phone',
            'friendly_name' => 'Approved Gym Name',
            'quality_rating' => WhatsAppPhoneNumberQualityRatingEnum::RED,
            'status' => 'active',
            'type' => 'local',
        ]);

        $user = User::factory()->create(['email' => 'super@state-view.test']);
        $permissionNames = resolve(RolesAndPermissionsService::class)->discoverFilamentPermissions();
        $permissions = Permission::query()->whereIn('name', $permissionNames)->get();

        /** @var Role $role */
        $role = Role::query()->firstOrCreate([
            'name' => DefaultRole::SUPER_ADMIN->value,
            'guard_name' => 'web',
        ]);
        $role->syncPermissions($permissions);
        $user->assignRole($role);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));

        /** @var Testable $page */
        $page = Livewire::test(ViewWhatsAppAccount::class, ['record' => $account->getKey()]);

        $page->assertSee('Provider Messaging Limit')
            ->assertSee('2,000 recipients / 24 hours')
            ->assertSee('Phone Numbers')
            ->assertSee('Quality Rating')
            ->assertSee('Red')
            ->assertSee('Approved Gym Name');
    }

    #[Test]
    public function it_shows_the_provider_limit_and_quality_rating_in_the_gym_owner_status_view(): void
    {
        $this->actingAsGymOwner();

        /** @var Gym $gym */
        $gym = Filament::getTenant();

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
            'provider_messaging_limit_tier' => WhatsAppMessagingLimitTierEnum::TIER_UNLIMITED,
        ]);
        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone_number' => '+919876543222',
            'phone_number_sid' => 'PNsetupstatephone',
            'country_code' => 'IN',
            'quality_rating' => WhatsAppPhoneNumberQualityRatingEnum::YELLOW,
            'status' => 'active',
            'type' => 'local',
        ]);

        /** @var Testable $page */
        $page = Livewire::test(WhatsAppSetup::class);

        $page->assertSee('Provider Messaging Limit')
            ->assertSee('Unlimited recipients')
            ->assertSee('Quality Rating')
            ->assertSee('Yellow');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Filament\Admin\Pages\GymSettings;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class BroadcastLimitsSettingsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected User $user;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        resolve(PermissionRegistrar::class)->setPermissionsTeamId($this->gym->id);

        Role::query()->firstOrCreate([
            'name' => DefaultRole::GYM_OWNER->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);

        $this->user = User::factory()->create()->assignRole(DefaultRole::GYM_OWNER->value);
        $this->user->gyms()->attach($this->gym);

        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);
    }

    private function createAccount(?string $source = null): WhatsAppAccount
    {
        return WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO->value,
            'broadcast_limit_source' => $source,
        ]);
    }

    public function test_allowance_and_cooldown_are_saved_per_gym(): void
    {
        $account = $this->createAccount();

        Livewire::test(GymSettings::class)
            ->fillForm([
                'broadcast_daily_limit' => 6,
                'broadcast_cooldown_minutes' => 20,
            ])
            ->call('save')
            ->assertNotified();

        $account->refresh();

        $this->assertSame(6, $account->broadcast_daily_limit);
        $this->assertSame(20, $account->broadcast_cooldown_minutes);
    }

    public function test_broadcast_limits_tab_is_deep_linkable(): void
    {
        $this->createAccount();

        Livewire::withQueryParams(['tab' => 'broadcast_limits'])
            ->test(GymSettings::class)
            ->assertSee('data-active-settings-tab="broadcast_limits"', escape: false)
            ->assertSeeText('Broadcast Limits');
    }

    public function test_default_tab_is_unchanged_without_a_deep_link(): void
    {
        $this->createAccount();

        Livewire::test(GymSettings::class)
            ->assertSee('data-active-settings-tab="notifications"', escape: false);
    }

    public function test_broadcast_limits_tab_shows_the_meta_source_and_unlimited_allowance(): void
    {
        $account = $this->createAccount('meta');
        $account->update([
            'broadcast_daily_limit' => (int) config('services.whatsapp.messaging_limit.unlimited_allowance'),
            'broadcast_cooldown_minutes' => 35,
        ]);

        Livewire::withQueryParams(['tab' => 'broadcast_limits'])
            ->test(GymSettings::class)
            ->assertSeeText('Unlimited')
            ->assertSeeText('Synced from Meta')
            ->assertSeeText('35 minutes');
    }

    public function test_broadcast_limits_tab_shows_the_manual_source_by_default(): void
    {
        $this->createAccount();

        Livewire::withQueryParams(['tab' => 'broadcast_limits'])
            ->test(GymSettings::class)
            ->assertSeeText('Manual or provider default');
    }

    public function test_a_synced_allowance_is_not_clobbered_by_manual_edits(): void
    {
        $account = $this->createAccount('meta');
        $account->update(['broadcast_daily_limit' => 250]);

        Livewire::test(GymSettings::class)
            ->fillForm([
                'broadcast_daily_limit' => 6,
                'broadcast_cooldown_minutes' => 20,
            ])
            ->call('save');

        $account->refresh();

        $this->assertSame(250, $account->broadcast_daily_limit);
        $this->assertSame(20, $account->broadcast_cooldown_minutes);
    }
}

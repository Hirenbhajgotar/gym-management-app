<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\WhatsAppAccount\UpdateBillingModeAction;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppBillingModeEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Filament\Admin\Pages\WhatsApp\WhatsappDashboard;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppUsageLog;
use Exception;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\Expectation;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\WhatsAppSetupTestCase;
use Throwable;

/**
 * WhatsappDashboard tests: the change-billing-mode header action and the
 * super_admin / admin / gym_owner role gate on canAccess().
 */
class WhatsappDashboardTest extends WhatsAppSetupTestCase
{
    use MockeryPHPUnitIntegration;

    protected User $user;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();
        $tenant = Filament::getTenant();
        assert($tenant instanceof Gym);
        $this->gym = $tenant;
    }

    protected function tearDown(): void
    {
        try {
            Filament::setTenant(null);
        } catch (Throwable $_) {
            // ignore
        }

        parent::tearDown();
    }

    #[Test]
    public function change_billing_mode_action_updates_the_account(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ]);

        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $page->callAction('changeBillingMode', data: [
            'newBillingMode' => WhatsAppBillingModeEnum::SELF_MANAGED->value,
        ])->assertNotified('Billing mode updated successfully');

        $this->assertDatabaseHas('whatsapp_accounts', [
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::SELF_MANAGED->value,
        ]);
    }

    #[Test]
    public function change_billing_mode_action_notifies_when_update_fails(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'billing_mode' => WhatsAppBillingModeEnum::PAY_VIA_APP,
        ]);

        $mock = Mockery::mock(UpdateBillingModeAction::class);

        /** @var Expectation $expectation */
        $expectation = $mock->shouldReceive('__invoke');
        $expectation->once();
        $expectation->andThrow(new Exception('Simulated failure'));

        $this->app->instance(UpdateBillingModeAction::class, $mock);

        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $page->callAction('changeBillingMode', data: [
            'newBillingMode' => WhatsAppBillingModeEnum::SELF_MANAGED->value,
        ])->assertNotified('Failed to update billing mode');
    }

    #[Test]
    public function dashboard_statistics_read_from_the_usage_log_ledger(): void
    {
        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'recipient' => '+15550000001',
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'recipient' => '+15550000002',
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => 'delivered',
            'sent_at' => now(),
            'delivered_at' => now(),
        ]);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'recipient' => '+15550000003',
            'credits_used' => 0,
            'twilio_cost' => 0,
            'status' => 'failed',
            'error_message' => 'Invalid recipient',
            'sent_at' => now(),
        ]);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'recipient' => '+15550000004',
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => 'sent',
            'sent_at' => now()->subMonthNoOverflow()->startOfMonth(),
        ]);

        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $stats = $page->instance()->usageStats();

        $this->assertSame(3, $stats['messages_this_month']);
        $this->assertSame(1, $stats['delivered']);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame(33.3, $stats['delivery_rate']);
    }

    #[Test]
    public function dashboard_registers_the_gym_private_whatsapp_stats_listener(): void
    {
        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $listener = "echo-private:gym.{$this->gym->id}.whatsapp,.WhatsAppStatsUpdated";

        $listeners = $page->invade()->getListeners();

        $this->assertArrayHasKey($listener, $listeners);
        $this->assertSame('handleWhatsAppStatsUpdated', $listeners[$listener]);
    }

    #[Test]
    public function dashboard_does_not_persist_computed_statistics_in_the_cache_store(): void
    {
        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $page->instance()->usageStats();

        $componentId = $page->instance()->getId();

        $this->assertNull(Cache::get("lw_computed.{$componentId}.usageStats"));
        $this->assertNull(Cache::get("lw_computed.{$componentId}.whatsappAccount"));
        $this->assertNull(Cache::get("lw_computed.{$componentId}.creditBalance"));
    }

    #[Test]
    public function dashboard_recomputes_statistics_when_the_stats_updated_event_arrives(): void
    {
        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'recipient' => '+15550000001',
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $this->assertSame(1, $page->instance()->usageStats()['messages_this_month']);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'recipient' => '+15550000002',
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => 'delivered',
            'sent_at' => now(),
            'delivered_at' => now(),
        ]);

        $page->call('handleWhatsAppStatsUpdated');

        $stats = $page->instance()->usageStats();

        $this->assertSame(2, $stats['messages_this_month']);
        $this->assertSame(1, $stats['delivered']);
    }

    #[Test]
    public function super_admin_can_access_the_dashboard(): void
    {
        $user = $this->createUserWithRole(DefaultRole::SUPER_ADMIN->value, tenantScoped: false);

        $this->actingAs($user);

        $this->assertTrue(WhatsappDashboard::canAccess());
    }

    #[Test]
    public function admin_can_access_the_dashboard(): void
    {
        $user = $this->createUserWithRole(DefaultRole::ADMIN->value, tenantScoped: false);

        $this->actingAs($user);

        $this->assertTrue(WhatsappDashboard::canAccess());
    }

    #[Test]
    public function gym_owner_can_access_the_dashboard(): void
    {
        $user = $this->createUserWithRole(DefaultRole::GYM_OWNER->value, tenantScoped: true);

        $this->actingAs($user);

        $this->assertTrue(WhatsappDashboard::canAccess());
    }

    #[Test]
    public function non_privileged_roles_cannot_access_the_dashboard(): void
    {
        foreach (DefaultRole::tenantRoles() as $role) {
            if ($role === DefaultRole::GYM_OWNER) {
                continue;
            }

            $user = $this->createUserWithRole($role->value, tenantScoped: true);

            $this->actingAs($user);

            $this->assertFalse(WhatsappDashboard::canAccess(), "Role {$role->value} must not access the dashboard.");
        }
    }

    #[Test]
    public function unauthenticated_users_cannot_access_the_dashboard(): void
    {
        auth()->logout();

        $this->assertFalse(WhatsappDashboard::canAccess());
    }

    private function createUserWithRole(string $roleName, bool $tenantScoped): User
    {
        /** @var PermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($tenantScoped ? $this->gym->id : null);

        Role::query()->firstOrCreate([
            'name' => $roleName,
            'guard_name' => 'web',
            ...($tenantScoped ? ['gym_id' => $this->gym->id] : []),
        ]);

        $user = User::factory()->create();

        if ($tenantScoped) {
            $user->gyms()->attach($this->gym);
        }

        $user->assignRole($roleName);

        return $user;
    }
}

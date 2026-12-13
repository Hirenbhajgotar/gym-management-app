<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\WhatsAppAccount\UpdateBillingModeAction;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppBillingModeEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Filament\Admin\Pages\GymSettings;
use App\Filament\Admin\Pages\WhatsApp\WhatsappDashboard;
use App\Jobs\SendMessageChunkJob;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use App\Providers\MetaWhatsAppProvider;
use App\Services\Meta\MetaContext;
use App\Services\WhatsApp\DeliveryStatusIngestion;
use Exception;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\Expectation;
use Mockery\MockInterface;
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
    public function dispatching_the_gym_private_stats_event_refreshes_the_dashboard_statistics(): void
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

        $page->dispatch("echo-private:gym.{$this->gym->id}.whatsapp,.WhatsAppStatsUpdated");

        $stats = $page->instance()->usageStats();

        $this->assertSame(2, $stats['messages_this_month']);
        $this->assertSame(1, $stats['delivered']);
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
    public function a_completed_broadcast_chunk_is_reflected_in_the_dashboard_statistics(): void
    {
        Queue::fake();

        $template = WhatsAppTemplate::factory()->create(['gym_id' => $this->gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $template->id,
            'sent_count' => 0,
            'failed_count' => 0,
        ]);

        $recipientRows = [];
        $phones = [];

        for ($i = 0; $i < 3; $i++) {
            $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
            $recipient = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $broadcast->id,
                'member_id' => $member->id,
                'status' => 'pending',
            ]);

            $recipientRows[] = [
                'id' => $recipient->id,
                'phone_number' => $recipient->phone_number,
                'member_name' => $recipient->member_name,
                'resolved_variables' => ['name' => 'Test'],
            ];
            $phones[] = $recipient->phone_number;
        }

        $failedPhone = $phones[2];
        $successSids = ['wamid.e2e.1', 'wamid.e2e.2'];
        $successIndex = 0;

        $mockProvider = Mockery::mock(MetaWhatsAppProvider::class);
        /** @var Expectation $sendExpectation */
        $sendExpectation = $mockProvider->shouldReceive('sendTemplateMessage');
        $sendExpectation->andReturnUsing(function (string $to) use ($failedPhone, $successSids, &$successIndex): array {
            if ($to === $failedPhone) {
                return ['success' => false, 'error' => 'Invalid recipient phone number'];
            }

            return ['success' => true, 'message_id' => $successSids[$successIndex++]];
        });

        $contextMock = Mockery::mock(MetaContext::class);
        $contextMock->shouldReceive('getWabaId')->andReturn(null);
        $contextMock->shouldReceive('getAccessToken')->andReturn(null);
        $contextMock->shouldReceive('getPhoneNumberId')->andReturn(null);
        $contextMock->shouldReceive('getApiBaseUrl')->andReturn('https://graph.facebook.com/v22.0');
        $mockProvider->shouldReceive('getContext')->andReturn($contextMock);

        /** @var SendMessageChunkJob&MockInterface $job */
        $job = Mockery::mock(
            SendMessageChunkJob::class . '[resolveProvider]',
            [
                $broadcast->id,
                $recipientRows,
                [
                    'provider_template_id' => 'test_template',
                    'language' => 'en',
                    'components' => [],
                    'media_urls' => [],
                ],
                $this->gym->id,
            ],
        );
        $job->shouldAllowMockingProtectedMethods();
        $job->shouldReceive('resolveProvider')->once()->andReturn($mockProvider);

        $job->handle();

        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $stats = $page->instance()->usageStats();

        $this->assertSame(3, $stats['messages_this_month']);
        $this->assertSame(0, $stats['delivered']);
        $this->assertSame(1, $stats['failed']);
        $this->assertEqualsWithDelta(0.0, $stats['delivery_rate'], 0.01);

        resolve(DeliveryStatusIngestion::class)->applyStatus($successSids[0], 'delivered');

        $page->call('handleWhatsAppStatsUpdated');

        $stats = $page->instance()->usageStats();

        $this->assertSame(3, $stats['messages_this_month']);
        $this->assertSame(1, $stats['delivered']);
        $this->assertSame(1, $stats['failed']);
        $this->assertEqualsWithDelta(33.3, $stats['delivery_rate'], 0.01);
    }

    #[Test]
    public function the_dashboard_links_to_the_broadcast_series_resource(): void
    {
        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $seriesUrl = route('filament.admin.resources.broadcast-series.index', [
            'tenant' => $this->gym->slug,
        ]);

        $page->assertSeeHtml('href="' . $seriesUrl . '"')
            ->assertSeeText('Broadcast Series');
    }

    #[Test]
    public function the_dashboard_links_to_the_broadcast_limits_settings_tab(): void
    {
        /** @var Testable $page */
        $page = Livewire::actingAs($this->user)
            ->test(WhatsappDashboard::class);

        $limitsUrl = GymSettings::getUrl(
            ['tab' => GymSettings::BROADCAST_LIMITS_TAB_ID],
            true,
            'admin',
            $this->gym,
        );

        $page->assertSeeHtml('href="' . $limitsUrl . '"')
            ->assertSeeText('Broadcast Limits');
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

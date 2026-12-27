<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BroadcastRunSkipReasonEnum;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\MessageActivity;
use App\Filament\Admin\Pages\WhatsApp\MessageActivityBroadcast;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages\ListWhatsAppBroadcastActivities;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages\ViewWhatsAppBroadcastActivity;
use App\Filament\Admin\Resources\WhatsAppUsageLogResource;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use App\Services\RolesAndPermissionsService;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppMessageActivityTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function tearDown(): void
    {
        setPermissionsTeamId(null);
        Filament::setCurrentPanel(null);
        Filament::setTenant(null, true);
        resolve(PermissionRegistrar::class)->forgetAllCachedPermissions();

        parent::tearDown();
    }

    #[Test]
    public function the_permission_migration_creates_and_grants_the_page_permission_to_tenant_staff_roles(): void
    {
        $gym = Gym::factory()->create();

        $globalSuperAdmin = Role::query()->firstOrCreate([
            'name' => DefaultRole::SUPER_ADMIN->value,
            'guard_name' => 'web',
        ]);

        $tenantRoles = [];
        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
            DefaultRole::TRAINER->value,
        ] as $name) {
            $tenantRoles[$name] = Role::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
                'gym_id' => $gym->id,
            ]);
        }

        $migrationPath = database_path('migrations/2026_12_26_000000_create_message_activity_permissions.php');
        $this->assertFileExists($migrationPath);

        $migration = require $migrationPath;
        $migration->up();

        $permission = Permission::query()
            ->where('name', 'page_message_activity')
            ->where('guard_name', 'web')
            ->first();

        $this->assertNotNull($permission);
        $this->assertSame('Message Activity Page', $permission->display_name);
        $this->assertSame('communication', $permission->category?->value);

        foreach ([
            $globalSuperAdmin,
            $tenantRoles[DefaultRole::GYM_OWNER->value],
            $tenantRoles[DefaultRole::MANAGER->value],
            $tenantRoles[DefaultRole::RECEPTIONIST->value],
        ] as $role) {
            $this->assertDatabaseHas('role_has_permissions', [
                'permission_id' => $permission->id,
                'role_id' => $role->id,
            ]);
        }

        $this->assertDatabaseMissing('role_has_permissions', [
            'permission_id' => $permission->id,
            'role_id' => $tenantRoles[DefaultRole::TRAINER->value]->id,
        ]);
    }

    #[Test]
    public function permission_discovery_keeps_the_drill_down_on_the_shared_message_activity_permission(): void
    {
        $service = resolve(RolesAndPermissionsService::class);
        $discovered = $service->discoverFilamentPermissions();

        $this->assertContains('page_message_activity', $discovered);
        $this->assertNotContains('page_message_activity_broadcast', $discovered);

        $assignments = $service->getDiscoveredDefaultRoleAssignments();

        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
        ] as $roleName) {
            $this->assertContains('page_message_activity', $assignments[$roleName] ?? []);
        }

        $this->assertNotContains('page_message_activity', $assignments[DefaultRole::TRAINER->value] ?? []);
    }

    #[Test]
    public function the_page_lists_one_row_per_send_attempt_with_linked_context_and_unlinked_attribution(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $member = GymMember::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'Alice Member',
            'phone' => '+15551000001',
        ]);

        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Alpha Launch',
        ]);

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'member_name' => $member->name,
            'phone_number' => $member->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'twilio_message_sid' => 'wamid.linked.1',
            'sent_at' => now()->subMinutes(30),
            'delivered_at' => now()->subMinutes(29),
        ]);

        $linkedLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => 'wamid.linked.1',
            'recipient' => $member->phone,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'sent_at' => now()->subMinutes(30),
            'delivered_at' => now()->subMinutes(29),
        ]);

        $directLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.direct.2',
            'recipient' => '+15551000002',
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinutes(10),
        ]);

        $failedLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => null,
            'recipient' => '+15551000003',
            'credits_used' => 0,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::FAILED,
            'error_message' => 'Invalid recipient',
            'sent_at' => now()->subMinute(),
        ]);

        $page = Livewire::test(MessageActivity::class)->assertSuccessful();

        $records = $page->instance()->getTableRecords();
        $this->assertSame(
            [$failedLog->id, $directLog->id, $linkedLog->id],
            $records->pluck('id')->all(),
            'The table must have one row per usage-log send attempt, most recent send first.',
        );
        $this->assertSame(3, $records->count());

        $recordById = $records->keyBy('id');

        $this->assertSame('Alpha Launch', $recordById[$linkedLog->id]->broadcast_title);
        $this->assertSame('Alice Member', $recordById[$linkedLog->id]->member_name);
        $this->assertSame('+15551000001', $recordById[$linkedLog->id]->member_phone);
        $this->assertSame('wamid.linked.1', $recordById[$linkedLog->id]->twilio_message_sid);
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $recordById[$linkedLog->id]->status);
        $this->assertSame(1, $recordById[$linkedLog->id]->credits_used);

        $this->assertNull($recordById[$directLog->id]->broadcast_title);
        $this->assertNull($recordById[$directLog->id]->member_name);
        $this->assertSame('+15551000002', $recordById[$directLog->id]->member_phone);

        $this->assertNull($recordById[$failedLog->id]->broadcast_title);
        $this->assertNull($recordById[$failedLog->id]->member_name);
        $this->assertSame('+15551000003', $recordById[$failedLog->id]->member_phone);
        $this->assertSame('Invalid recipient', $recordById[$failedLog->id]->error_message);
        $this->assertSame(0, $recordById[$failedLog->id]->credits_used);

        $page->assertSeeText('Alice Member')
            ->assertSeeText('+15551000001')
            ->assertSeeText('Alpha Launch')
            ->assertSeeText('wamid.linked.1')
            ->assertSeeText('Invalid recipient')
            ->assertSeeText('+15551000002')
            ->assertSeeText('+15551000003')
            ->assertSeeText('—');
    }

    #[Test]
    public function the_page_is_tenant_scoped_for_rows_and_join_attribution(): void
    {
        $gymA = Gym::factory()->create(['slug' => 'message-activity-a']);
        $gymB = Gym::factory()->create(['slug' => 'message-activity-b']);

        $ownerA = $this->createTenantUser($gymA, DefaultRole::GYM_OWNER->value);
        $ownerB = $this->createTenantUser($gymB, DefaultRole::GYM_OWNER->value);

        $memberA = GymMember::factory()->create([
            'gym_id' => $gymA->id,
            'name' => 'Gym A Member',
            'phone' => '+15552000001',
        ]);
        $memberB = GymMember::factory()->create([
            'gym_id' => $gymB->id,
            'name' => 'Gym B Secret',
            'phone' => '+15552000002',
        ]);

        $templateA = WhatsAppTemplate::factory()->create(['gym_id' => $gymA->id]);
        $templateB = WhatsAppTemplate::factory()->create(['gym_id' => $gymB->id]);

        $broadcastA = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gymA->id,
            'whatsapp_template_id' => $templateA->id,
            'title' => 'Gym A Campaign',
        ]);
        $broadcastB = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gymB->id,
            'whatsapp_template_id' => $templateB->id,
            'title' => 'Gym B Campaign',
        ]);

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcastA->id,
            'member_id' => $memberA->id,
            'member_name' => $memberA->name,
            'phone_number' => $memberA->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => 'wamid.gym-a',
        ]);

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcastB->id,
            'member_id' => $memberB->id,
            'member_name' => $memberB->name,
            'phone_number' => $memberB->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => 'wamid.gym-b',
        ]);

        // A recipient row from gym B reusing gym A's provider id must never be
        // joined into gym A's ledger row.
        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcastB->id,
            'member_id' => $memberB->id,
            'member_name' => 'Cross Tenant Recipient',
            'phone_number' => '+15552000003',
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => 'wamid.cross-tenant',
        ]);

        $logA = WhatsAppUsageLog::query()->create([
            'gym_id' => $gymA->id,
            'twilio_message_sid' => 'wamid.gym-a',
            'recipient' => $memberA->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
        ]);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $gymA->id,
            'twilio_message_sid' => 'wamid.cross-tenant',
            'recipient' => '+15552000004',
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinutes(2),
        ]);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $gymB->id,
            'twilio_message_sid' => 'wamid.gym-b',
            'recipient' => $memberB->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
        ]);

        $url = MessageActivity::getUrl([], true, 'admin', $gymA);

        $this->actingAs($ownerA);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gymA, true);

        $response = $this->get($url);
        $response->assertOk()
            ->assertSee('Gym A Member')
            ->assertSee('Gym A Campaign')
            ->assertDontSee('Gym B Secret')
            ->assertDontSee('Gym B Campaign')
            ->assertDontSee('Cross Tenant Recipient');

        $this->authenticateInTenant($gymA, $ownerA);
        $page = Livewire::test(MessageActivity::class)->assertSuccessful();
        $records = $page->instance()->getTableRecords();

        $this->assertSame(2, $records->count());
        $this->assertContains($logA->id, $records->pluck('id')->all());
        $this->assertSame('Gym A Member', $records->firstWhere('id', $logA->id)?->member_name);
        $this->assertSame('Gym A Campaign', $records->firstWhere('id', $logA->id)?->broadcast_title);
        $this->assertNull($records->firstWhere('twilio_message_sid', 'wamid.cross-tenant')?->broadcast_title);
        $this->assertNull($records->firstWhere('twilio_message_sid', 'wamid.cross-tenant')?->member_name);

        $this->actingAs($ownerB);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gymB, true);

        $otherTenantResponse = $this->get($url);
        $this->assertContains($otherTenantResponse->status(), [403, 404]);
    }

    #[Test]
    public function filters_and_search_narrow_the_ledger_rows(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $alice = GymMember::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'Alice Filter',
            'phone' => '+15553000001',
        ]);
        $bob = GymMember::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'Bob Filter',
            'phone' => '+15553000002',
        ]);

        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $alpha = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Alpha Filter Run',
        ]);
        $beta = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Beta Filter Run',
        ]);

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $alpha->id,
            'member_id' => $alice->id,
            'member_name' => $alice->name,
            'phone_number' => $alice->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'twilio_message_sid' => 'wamid.filter.alpha',
        ]);
        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $beta->id,
            'member_id' => $bob->id,
            'member_name' => $bob->name,
            'phone_number' => $bob->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::FAILED,
            'twilio_message_sid' => 'wamid.filter.beta',
            'failure_reason' => 'Bounced',
        ]);

        $alphaLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.filter.alpha',
            'recipient' => $alice->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'sent_at' => '2026-12-01 10:00:00',
            'delivered_at' => '2026-12-01 10:01:00',
        ]);
        $betaLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.filter.beta',
            'recipient' => $bob->phone,
            'credits_used' => 0,
            'status' => WhatsAppUsageLogStatusEnum::FAILED,
            'error_message' => 'Bounced',
            'sent_at' => '2026-12-05 10:00:00',
        ]);
        $directLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.filter.direct',
            'recipient' => '+15553000003',
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => '2026-12-10 10:00:00',
        ]);

        Livewire::test(MessageActivity::class)
            ->filterTable('status', WhatsAppUsageLogStatusEnum::FAILED->value)
            ->assertCanSeeTableRecords([$betaLog])
            ->assertCanNotSeeTableRecords([$alphaLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->filterTable('sent_at', ['from' => '2026-12-04', 'until' => '2026-12-06'])
            ->assertCanSeeTableRecords([$betaLog])
            ->assertCanNotSeeTableRecords([$alphaLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->filterTable('member_id', $alice->id)
            ->assertCanSeeTableRecords([$alphaLog])
            ->assertCanNotSeeTableRecords([$betaLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->filterTable('broadcast_id', $beta->id)
            ->assertCanSeeTableRecords([$betaLog])
            ->assertCanNotSeeTableRecords([$alphaLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->searchTable('Alice Filter')
            ->assertCanSeeTableRecords([$alphaLog])
            ->assertCanNotSeeTableRecords([$betaLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->searchTable('+15553000002')
            ->assertCanSeeTableRecords([$betaLog])
            ->assertCanNotSeeTableRecords([$alphaLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->searchTable('wamid.filter.direct')
            ->assertCanSeeTableRecords([$directLog])
            ->assertCanNotSeeTableRecords([$alphaLog, $betaLog]);
    }

    #[Test]
    public function owners_managers_and_receptionists_can_access_the_page_while_trainers_cannot(): void
    {
        $gym = Gym::factory()->create();

        $users = [];
        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
            DefaultRole::TRAINER->value,
        ] as $roleName) {
            $users[$roleName] = $this->createTenantUser($gym, $roleName);
        }

        $migration = require database_path('migrations/2026_12_26_000000_create_message_activity_permissions.php');
        $migration->up();

        $url = MessageActivity::getUrl([], true, 'admin', $gym);

        $this->assertSame('WhatsApp', MessageActivity::getNavigationGroup());
        $this->assertSame('Message Activity', MessageActivity::getNavigationLabel());

        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
        ] as $roleName) {
            $user = $users[$roleName];
            $this->authenticateInTenant($gym, $user);
            $this->assertTrue(MessageActivity::canAccess(), "Role {$roleName} must be able to access Message Activity.");

            $this->get($url)->assertOk();
        }

        $trainer = $users[DefaultRole::TRAINER->value];
        $this->authenticateInTenant($gym, $trainer);
        $this->assertFalse(MessageActivity::canAccess());

        $response = $this->get($url);
        $this->assertContains($response->status(), [403, 404]);
    }

    #[Test]
    public function the_page_is_read_only_and_the_legacy_message_log_resource_stays_disabled(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $component = Livewire::test(MessageActivity::class)->assertSuccessful();
        $table = $component->instance()->getTable();

        $this->assertSame([], $table->getActions());
        $this->assertSame([], $table->getBulkActions());
        $this->assertSame([], $table->getHeaderActions());
        $component->assertDontSeeText('New message')
            ->assertDontSeeText('Resend')
            ->assertDontSeeText('Refresh delivery status');

        $this->assertFalse(WhatsAppUsageLogResource::canAccess());
    }

    #[Test]
    public function clicking_a_broadcast_on_message_activity_opens_its_recipient_drill_down(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $member = GymMember::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'Alice Recipient',
            'phone' => '+15554000001',
        ]);
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Alpha Drill Down',
        ]);

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'member_name' => $member->name,
            'phone_number' => $member->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'twilio_message_sid' => 'wamid.drilldown.1',
            'sent_at' => '2026-12-20 09:00:00',
            'delivered_at' => '2026-12-20 09:01:00',
        ]);

        WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => 'wamid.drilldown.1',
            'recipient' => $member->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'sent_at' => '2026-12-20 09:00:00',
            'delivered_at' => '2026-12-20 09:01:00',
        ]);

        $activityUrl = MessageActivity::getUrl([], true, 'admin', $gym);
        $drillDownUrl = MessageActivityBroadcast::getUrl(['broadcast' => $broadcast->id], true, 'admin', $gym);

        $this->get($activityUrl)
            ->assertOk()
            ->assertSee($drillDownUrl, false);

        $this->get($drillDownUrl)
            ->assertOk()
            ->assertSeeText('Alpha Drill Down')
            ->assertSeeText('Alice Recipient')
            ->assertSeeText('+15554000001')
            ->assertSeeText('Delivered')
            ->assertSeeText('wamid.drilldown.1')
            ->assertSee($activityUrl, false);
    }

    #[Test]
    public function the_drill_down_lists_every_recipient_status_with_delivery_details(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $broadcast = $this->createBroadcast($gym, 'All Statuses Run');

        $statuses = [
            WhatsAppBroadcastRecipientStatusEnum::PENDING,
            WhatsAppBroadcastRecipientStatusEnum::SENDING,
            WhatsAppBroadcastRecipientStatusEnum::SENT,
            WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            WhatsAppBroadcastRecipientStatusEnum::READ,
            WhatsAppBroadcastRecipientStatusEnum::FAILED,
        ];

        $recipients = [];
        foreach ($statuses as $index => $status) {
            $recipients[$status->value] = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $broadcast->id,
                'member_id' => GymMember::factory()->create(['gym_id' => $gym->id])->id,
                'member_name' => 'Recipient ' . $status->getLabel(),
                'phone_number' => '+1555500000' . $index,
                'status' => $status,
                'twilio_message_sid' => 'wamid.status.' . $status->value,
                'failure_reason' => $status === WhatsAppBroadcastRecipientStatusEnum::FAILED ? 'Template rejected by provider' : null,
                'sent_at' => in_array($status, [
                    WhatsAppBroadcastRecipientStatusEnum::SENT,
                    WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
                    WhatsAppBroadcastRecipientStatusEnum::READ,
                    WhatsAppBroadcastRecipientStatusEnum::FAILED,
                ], true) ? '2026-12-21 08:00:00' : null,
                'delivered_at' => in_array($status, [
                    WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
                    WhatsAppBroadcastRecipientStatusEnum::READ,
                ], true) ? '2026-12-21 08:01:00' : null,
            ]);
        }

        $url = MessageActivityBroadcast::getUrl(['broadcast' => $broadcast->id], true, 'admin', $gym);

        $response = $this->get($url)->assertOk()
            ->assertSeeText('All Statuses Run')
            ->assertSeeText('Back to Message Activity')
            ->assertSeeText('Template rejected by provider')
            ->assertSeeText('wamid.status.failed');

        foreach ($statuses as $index => $status) {
            $response
                ->assertSeeText($status->getLabel())
                ->assertSeeText('Recipient ' . $status->getLabel())
                ->assertSeeText('+1555500000' . $index);
        }

        $component = Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->assertSuccessful();

        $records = $component->instance()->getTableRecords();
        $this->assertCount(6, $records);
        $this->assertEqualsCanonicalizing(
            array_map(static fn (WhatsAppBroadcastRecipientStatusEnum $status): string => $status->value, $statuses),
            $records->pluck('status')->map(static fn (WhatsAppBroadcastRecipientStatusEnum $status): string => $status->value)->all(),
        );

        $delivered = $records->firstWhere('status', WhatsAppBroadcastRecipientStatusEnum::DELIVERED);
        $this->assertNotNull($delivered);
        $this->assertSame('Recipient Delivered', $delivered->member_name);
        $this->assertSame('+15555000003', $delivered->phone_number);
        $this->assertSame('wamid.status.delivered', $delivered->twilio_message_sid);
        $this->assertSame('2026-12-21 08:01:00', $delivered->delivered_at?->format('Y-m-d H:i:s'));

        $failed = $records->firstWhere('status', WhatsAppBroadcastRecipientStatusEnum::FAILED);
        $this->assertNotNull($failed);
        $this->assertSame('Template rejected by provider', $failed->failure_reason);
        $this->assertSame('wamid.status.failed', $failed->twilio_message_sid);
    }

    #[Test]
    public function the_drill_down_filters_search_and_paginates_within_the_broadcast_run(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $broadcast = $this->createBroadcast($gym, 'Filtered Drill Down Run');
        $otherBroadcast = $this->createBroadcast($gym, 'Other Broadcast Run');

        $alice = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_name' => 'Alice Drill Filter',
            'phone_number' => '+15556000001',
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'twilio_message_sid' => 'wamid.drill.alice',
        ]);
        $bob = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_name' => 'Bob Drill Filter',
            'phone_number' => '+15556000002',
            'status' => WhatsAppBroadcastRecipientStatusEnum::FAILED,
            'twilio_message_sid' => 'wamid.drill.bob',
            'failure_reason' => 'Member blocked business',
        ]);
        $carol = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_name' => 'Carol Drill Pending',
            'phone_number' => '+15556000003',
            'status' => WhatsAppBroadcastRecipientStatusEnum::PENDING,
        ]);
        $otherBroadcastRecipient = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $otherBroadcast->id,
            'member_name' => 'Other Run Recipient',
            'phone_number' => '+15556000004',
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'twilio_message_sid' => 'wamid.drill.other',
        ]);

        Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$alice, $bob, $carol])
            ->assertCanNotSeeTableRecords([$otherBroadcastRecipient]);

        Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->filterTable('status', WhatsAppBroadcastRecipientStatusEnum::FAILED->value)
            ->assertCanSeeTableRecords([$bob])
            ->assertCanNotSeeTableRecords([$alice, $carol, $otherBroadcastRecipient]);

        Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->searchTable('Alice Drill')
            ->assertCanSeeTableRecords([$alice])
            ->assertCanNotSeeTableRecords([$bob, $carol, $otherBroadcastRecipient]);

        Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->searchTable('+15556000002')
            ->assertCanSeeTableRecords([$bob])
            ->assertCanNotSeeTableRecords([$alice, $carol, $otherBroadcastRecipient]);

        Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->searchTable('wamid.drill.alice')
            ->assertCanSeeTableRecords([$alice])
            ->assertCanNotSeeTableRecords([$bob, $carol, $otherBroadcastRecipient]);

        $largeBroadcast = $this->createBroadcast($gym, 'Large Campaign Run');
        $largeRecipients = [];
        for ($index = 1; $index <= 15; $index++) {
            $largeRecipients[] = WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $largeBroadcast->id,
                'member_name' => sprintf('Large Member %02d', $index),
                'phone_number' => '+1555700' . sprintf('%04d', $index),
                'status' => WhatsAppBroadcastRecipientStatusEnum::PENDING,
            ]);
        }

        $component = Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $largeBroadcast->id])
            ->assertSuccessful();
        $pageName = $component->instance()->getTablePaginationPageName();
        $firstPage = array_slice($largeRecipients, 0, 10);
        $secondPage = array_slice($largeRecipients, 10);

        $this->assertCount(10, $component->instance()->getTableRecords());
        $component->assertCanSeeTableRecords($firstPage)
            ->assertCanNotSeeTableRecords($secondPage)
            ->call('gotoPage', 2, $pageName)
            ->assertCanSeeTableRecords($secondPage)
            ->assertCanNotSeeTableRecords($firstPage);
    }

    #[Test]
    public function a_broadcast_id_from_another_gym_is_rejected_without_exposing_recipient_data(): void
    {
        $gymA = Gym::factory()->create(['slug' => 'drill-down-a']);
        $gymB = Gym::factory()->create(['slug' => 'drill-down-b']);
        $ownerA = $this->createTenantUser($gymA, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gymA, $ownerA);

        $broadcastB = $this->createBroadcast($gymB, 'Gym B Private Campaign');
        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcastB->id,
            'member_name' => 'Gym B Secret Recipient',
            'phone_number' => '+15558000001',
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'twilio_message_sid' => 'wamid.gym-b-secret',
        ]);

        $crossTenantUrl = MessageActivityBroadcast::getUrl(['broadcast' => $broadcastB->id], true, 'admin', $gymA);

        $response = $this->get($crossTenantUrl);

        $this->assertContains($response->status(), [403, 404]);
        $response->assertDontSee('Gym B Secret Recipient')
            ->assertDontSee('+15558000001')
            ->assertDontSee('wamid.gym-b-secret')
            ->assertDontSee('Gym B Private Campaign');
    }

    #[Test]
    public function the_drill_down_shares_the_message_activity_permission_and_is_read_only(): void
    {
        $gym = Gym::factory()->create();
        $broadcast = $this->createBroadcast($gym, 'Read Only Drill Down Run');
        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_name' => 'Read Only Recipient',
            'phone_number' => '+15559000001',
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
        ]);

        $users = [];
        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
            DefaultRole::TRAINER->value,
        ] as $roleName) {
            $users[$roleName] = $this->createTenantUser($gym, $roleName);
        }

        $migration = require database_path('migrations/2026_12_26_000000_create_message_activity_permissions.php');
        $migration->up();

        $url = MessageActivityBroadcast::getUrl(['broadcast' => $broadcast->id], true, 'admin', $gym);

        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
        ] as $roleName) {
            $user = $users[$roleName];
            $this->authenticateInTenant($gym, $user);

            $this->assertTrue(MessageActivityBroadcast::canAccess(), "Role {$roleName} must be able to access the drill-down.");
            $this->get($url)->assertOk();
        }

        $trainer = $users[DefaultRole::TRAINER->value];
        $this->authenticateInTenant($gym, $trainer);
        $this->assertFalse(MessageActivityBroadcast::canAccess());
        $trainerResponse = $this->get($url);
        $this->assertContains($trainerResponse->status(), [403, 404]);

        $owner = $users[DefaultRole::GYM_OWNER->value];
        $this->authenticateInTenant($gym, $owner);

        $component = Livewire::test(MessageActivityBroadcast::class, ['broadcast' => $broadcast->id])
            ->assertSuccessful();
        $table = $component->instance()->getTable();

        $this->assertSame([], $table->getActions());
        $this->assertSame([], $table->getBulkActions());
        $this->assertSame([], $table->getHeaderActions());
        $this->assertFalse(MessageActivityBroadcast::shouldRegisterNavigation());
        $component->assertSeeText('Back to Message Activity')
            ->assertDontSeeText('Resend')
            ->assertDontSeeText('Send again')
            ->assertDontSeeText('Retry')
            ->assertDontSeeText('Delete')
            ->assertDontSeeText('Refresh delivery status');
    }

    #[Test]
    public function broadcast_activity_permission_migration_grants_view_abilities_to_tenant_staff_roles(): void
    {
        $gym = Gym::factory()->create();

        $globalSuperAdmin = Role::query()->firstOrCreate([
            'name' => DefaultRole::SUPER_ADMIN->value,
            'guard_name' => 'web',
        ]);

        $tenantRoles = [];
        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
            DefaultRole::TRAINER->value,
        ] as $name) {
            $tenantRoles[$name] = Role::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
                'gym_id' => $gym->id,
            ]);
        }

        $migrationPath = database_path('migrations/2026_12_27_000000_create_message_activity_resource_permissions.php');
        $this->assertFileExists($migrationPath);

        $migration = require $migrationPath;
        $migration->up();

        foreach ([
            'view_any_message_activity' => 'View Any Message Activity',
            'view_message_activity' => 'View Message Activity',
        ] as $name => $displayName) {
            $permission = Permission::query()
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->first();

            $this->assertNotNull($permission);
            $this->assertSame($displayName, $permission->display_name);
            $this->assertSame('communication', $permission->category?->value);

            foreach ([
                $globalSuperAdmin,
                $tenantRoles[DefaultRole::GYM_OWNER->value],
                $tenantRoles[DefaultRole::MANAGER->value],
                $tenantRoles[DefaultRole::RECEPTIONIST->value],
            ] as $role) {
                $this->assertDatabaseHas('role_has_permissions', [
                    'permission_id' => $permission->id,
                    'role_id' => $role->id,
                ]);
            }

            $this->assertDatabaseMissing('role_has_permissions', [
                'permission_id' => $permission->id,
                'role_id' => $tenantRoles[DefaultRole::TRAINER->value]->id,
            ]);
        }

        $this->assertSame('message_activity', (new WhatsAppBroadcastActivityResource())->getPermissionSlug());
        $this->assertSame('WhatsApp', WhatsAppBroadcastActivityResource::getNavigationGroup());
        $this->assertSame('Message Activity', WhatsAppBroadcastActivityResource::getNavigationLabel());

        $discovered = resolve(RolesAndPermissionsService::class)->discoverFilamentPermissions();
        $this->assertContains('view_any_message_activity', $discovered);
        $this->assertContains('view_message_activity', $discovered);

        $assignments = resolve(RolesAndPermissionsService::class)->getDiscoveredDefaultRoleAssignments();
        foreach ([DefaultRole::MANAGER->value, DefaultRole::RECEPTIONIST->value] as $roleName) {
            $this->assertContains('view_any_message_activity', $assignments[$roleName] ?? []);
            $this->assertContains('view_message_activity', $assignments[$roleName] ?? []);
        }
        $this->assertNotContains('view_any_message_activity', $assignments[DefaultRole::TRAINER->value] ?? []);
    }

    #[Test]
    public function broadcast_activity_resource_lists_one_row_per_broadcast_with_outcome_and_recipient_links(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        (require database_path('migrations/2026_12_27_000000_create_message_activity_resource_permissions.php'))->up();
        $this->authenticateInTenant($gym, $owner);

        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $completed = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Alpha Broadcast Run',
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'scheduled_at' => '2026-12-20 09:00:00',
            'started_at' => '2026-12-20 09:05:00',
            'completed_at' => '2026-12-20 09:10:00',
            'target_count' => 3,
            'sent_count' => 2,
            'failed_count' => 1,
            'credits_used' => 2,
            'skip_reason' => null,
        ]);
        $skipped = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Beta Skipped Run',
            'status' => WhatsAppBroadcastStatusEnum::SKIPPED,
            'scheduled_at' => '2026-12-21 10:00:00',
            'started_at' => '2026-12-21 10:01:00',
            'completed_at' => '2026-12-21 10:01:00',
            'target_count' => 4,
            'sent_count' => 0,
            'failed_count' => 0,
            'credits_used' => 0,
            'skip_reason' => BroadcastRunSkipReasonEnum::DAILY_LIMIT_REACHED->value,
        ]);

        foreach (range(1, 3) as $index) {
            WhatsAppBroadcastRecipient::factory()->create([
                'whatsapp_broadcast_id' => $completed->id,
                'member_name' => 'Broadcast Recipient ' . $index,
                'phone_number' => '+155560000' . $index,
                'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            ]);
        }

        $component = Livewire::test(ListWhatsAppBroadcastActivities::class)->assertSuccessful();
        $records = $component->instance()->getTableRecords();

        $this->assertSame(2, $records->count());
        $this->assertEqualsCanonicalizing([$completed->id, $skipped->id], $records->pluck('id')->all());

        $recordById = $records->keyBy('id');
        $this->assertSame('Alpha Broadcast Run', $recordById[$completed->id]->title);
        $this->assertSame(WhatsAppBroadcastStatusEnum::COMPLETED, $recordById[$completed->id]->status);
        $this->assertSame('2026-12-20 09:00:00', $recordById[$completed->id]->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 09:05:00', $recordById[$completed->id]->started_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 09:10:00', $recordById[$completed->id]->completed_at?->format('Y-m-d H:i:s'));
        $this->assertSame(3, $recordById[$completed->id]->target_count);
        $this->assertSame(2, $recordById[$completed->id]->sent_count);
        $this->assertSame(1, $recordById[$completed->id]->failed_count);
        $this->assertSame(2, $recordById[$completed->id]->credits_used);
        $this->assertNull($recordById[$completed->id]->skip_reason);

        $this->assertSame(BroadcastRunSkipReasonEnum::DAILY_LIMIT_REACHED->value, $recordById[$skipped->id]->skip_reason);
        $this->assertSame(WhatsAppBroadcastStatusEnum::SKIPPED, $recordById[$skipped->id]->status);

        $recipientUrl = MessageActivityBroadcast::getUrl(['broadcast' => $completed->id], true, 'admin', $gym);
        $viewUrl = WhatsAppBroadcastActivityResource::getUrl('view', ['record' => $completed->id], true, 'admin', $gym);

        $component->assertSeeText('Alpha Broadcast Run')
            ->assertSeeText('Beta Skipped Run')
            ->assertSeeText('Completed')
            ->assertSeeText('Skipped')
            ->assertSeeText(BroadcastRunSkipReasonEnum::DAILY_LIMIT_REACHED->value)
            ->assertSee($recipientUrl, false)
            ->assertSee($viewUrl, false);

        $this->get(WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gym))
            ->assertOk()
            ->assertSee($recipientUrl, false)
            ->assertSee($viewUrl, false);

        $this->get($viewUrl)
            ->assertOk()
            ->assertSeeText('Alpha Broadcast Run')
            ->assertSeeText('Completed')
            ->assertSee($recipientUrl, false);
    }

    #[Test]
    public function broadcast_activity_resource_is_tenant_scoped_for_list_and_view(): void
    {
        $gymA = Gym::factory()->create(['slug' => 'broadcast-activity-a']);
        $gymB = Gym::factory()->create(['slug' => 'broadcast-activity-b']);
        $ownerA = $this->createTenantUser($gymA, DefaultRole::GYM_OWNER->value);
        (require database_path('migrations/2026_12_27_000000_create_message_activity_resource_permissions.php'))->up();
        $this->authenticateInTenant($gymA, $ownerA);

        $broadcastA = $this->createBroadcast($gymA, 'Gym A Broadcast Activity');
        $broadcastB = $this->createBroadcast($gymB, 'Gym B Private Broadcast');

        $component = Livewire::test(ListWhatsAppBroadcastActivities::class)->assertSuccessful();
        $this->assertSame([$broadcastA->id], $component->instance()->getTableRecords()->pluck('id')->all());

        $listUrl = WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gymA);
        $this->get($listUrl)
            ->assertOk()
            ->assertSeeText('Gym A Broadcast Activity')
            ->assertDontSeeText('Gym B Private Broadcast');

        $crossTenantViewUrl = WhatsAppBroadcastActivityResource::getUrl('view', ['record' => $broadcastB->id], true, 'admin', $gymA);
        $response = $this->get($crossTenantViewUrl);

        $this->assertContains($response->status(), [403, 404]);
        $response->assertDontSeeText('Gym B Private Broadcast');
    }

    #[Test]
    public function broadcast_activity_resource_has_no_create_edit_or_delete_actions(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        (require database_path('migrations/2026_12_27_000000_create_message_activity_resource_permissions.php'))->up();
        $this->authenticateInTenant($gym, $owner);

        $broadcast = $this->createBroadcast($gym, 'Read Only Broadcast Activity');

        $this->assertFalse(WhatsAppBroadcastActivityResource::canCreate());
        $this->assertFalse(WhatsAppBroadcastActivityResource::canEdit($broadcast));
        $this->assertFalse(WhatsAppBroadcastActivityResource::canDelete($broadcast));
        $this->assertFalse(WhatsAppBroadcastActivityResource::canDeleteAny());

        $list = Livewire::test(ListWhatsAppBroadcastActivities::class)->assertSuccessful();
        $table = $list->instance()->getTable();

        $this->assertSame([], $table->getActions());
        $this->assertSame([], $table->getBulkActions());
        $this->assertSame([], $table->getHeaderActions());
        $list->assertDontSeeText('New message activity')
            ->assertDontSeeText('Resend')
            ->assertDontSeeText('Refresh delivery status');

        $view = Livewire::test(ViewWhatsAppBroadcastActivity::class, ['record' => $broadcast->id])
            ->assertSuccessful();

        $getHeaderActions = new ReflectionMethod($view->instance(), 'getHeaderActions');
        $getHeaderActions->setAccessible(true);
        $this->assertSame([], $getHeaderActions->invoke($view->instance()));
        $view->assertDontSeeText('Edit')
            ->assertDontSeeText('Delete')
            ->assertDontSeeText('Resend')
            ->assertDontSeeText('Refresh delivery status');
    }

    private function createBroadcast(Gym $gym, string $title): WhatsAppBroadcast
    {
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);

        return WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => $title,
        ]);
    }

    private function createTenantUser(Gym $gym, string $roleName): User
    {
        setPermissionsTeamId($gym->id);

        $role = Role::query()->firstOrCreate([
            'name' => $roleName,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->gyms()->attach($gym->id, [
            'role' => $roleName,
            'active' => true,
        ]);
        $user->load('gyms');
        $user->assignRole($role);

        resolve(PermissionRegistrar::class)->forgetAllCachedPermissions();

        return $user;
    }

    private function authenticateInTenant(Gym $gym, User $user): void
    {
        setPermissionsTeamId($gym->id);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym, true);
        resolve(PermissionRegistrar::class)->forgetAllCachedPermissions();
    }
}

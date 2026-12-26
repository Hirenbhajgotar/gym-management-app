<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\MessageActivity;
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
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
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

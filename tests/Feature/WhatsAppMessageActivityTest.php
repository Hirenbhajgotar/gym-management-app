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
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Support\Facades\DB;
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

        $this->migrateMessageActivityPagePermissions();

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
        $this->assertContains('view_message_activity', $discovered);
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
    public function other_sends_page_lists_only_unlinked_usage_logs_with_placeholder_attribution(): void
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
            [$failedLog->id, $directLog->id],
            $records->pluck('id')->all(),
            'Other Sends must show only usage-log rows with no matching tenant broadcast recipient, most recent first.',
        );
        $this->assertSame(2, $records->count());
        $this->assertNotContains($linkedLog->id, $records->pluck('id')->all());

        $recordById = $records->keyBy('id');

        $this->assertNull($recordById[$directLog->id]->member_name);
        $this->assertSame('+15551000002', $recordById[$directLog->id]->member_phone);
        $this->assertSame('wamid.direct.2', $recordById[$directLog->id]->twilio_message_sid);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $recordById[$directLog->id]->status);
        $this->assertSame(1, $recordById[$directLog->id]->credits_used);

        $this->assertNull($recordById[$failedLog->id]->member_name);
        $this->assertSame('+15551000003', $recordById[$failedLog->id]->member_phone);
        $this->assertSame('Invalid recipient', $recordById[$failedLog->id]->error_message);
        $this->assertSame(0, $recordById[$failedLog->id]->credits_used);

        $page->assertSeeText('+15551000002')
            ->assertSeeText('+15551000003')
            ->assertSeeText('wamid.direct.2')
            ->assertSeeText('Invalid recipient')
            ->assertSeeText('—')
            ->assertDontSeeText('Alice Member')
            ->assertDontSeeText('Alpha Launch')
            ->assertDontSeeText('wamid.linked.1');
    }

    #[Test]
    public function other_sends_resolves_member_name_from_gym_scoped_recipient_phone(): void
    {
        $gym = Gym::factory()->create(['slug' => 'other-sends-member-gym']);
        $otherGym = Gym::factory()->create(['slug' => 'other-sends-member-other']);
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $member = GymMember::factory()->create([
            'gym_id' => $gym->id,
            'name' => 'Resolved Member',
            'phone' => '+15551000101',
        ]);
        GymMember::factory()->create([
            'gym_id' => $otherGym->id,
            'name' => 'Foreign Member Same Phone',
            'phone' => '+15551000102',
        ]);

        $knownLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.other.known',
            'recipient' => $member->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
        ]);
        $foreignPhoneLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.other.foreign-phone',
            'recipient' => '+15551000102',
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinutes(2),
        ]);

        $page = Livewire::test(MessageActivity::class)->assertSuccessful();
        $records = $page->instance()->getTableRecords()->keyBy('id');

        $this->assertSame('Resolved Member', $records[$knownLog->id]->member_name);
        $this->assertNull($records[$foreignPhoneLog->id]->member_name);
        $page->assertSeeText('Resolved Member')
            ->assertDontSeeText('Foreign Member Same Phone');
    }

    #[Test]
    public function other_sends_page_is_tenant_scoped_for_rows_and_join_attribution(): void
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

        // A recipient row from gym B reusing gym A's provider id must never
        // hide gym A's unlinked ledger row.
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

        $crossTenantLogA = WhatsAppUsageLog::query()->create([
            'gym_id' => $gymA->id,
            'twilio_message_sid' => 'wamid.cross-tenant',
            'recipient' => '+15552000004',
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinutes(2),
        ]);

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcastA->id,
            'member_id' => $memberA->id,
            'member_name' => $memberA->name,
            'phone_number' => $memberA->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => 'wamid.gym-a-second',
        ]);

        $logB = WhatsAppUsageLog::query()->create([
            'gym_id' => $gymB->id,
            'twilio_message_sid' => 'wamid.gym-b',
            'recipient' => $memberB->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
        ]);

        $crossTenantLogB = WhatsAppUsageLog::query()->create([
            'gym_id' => $gymB->id,
            'twilio_message_sid' => 'wamid.gym-a-second',
            'recipient' => '+15552000005',
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinutes(2),
        ]);

        $url = MessageActivity::getUrl([], true, 'admin', $gymA);

        $this->actingAs($ownerA);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gymA, true);

        $response = $this->get($url);
        $response->assertOk()
            ->assertSee('+15552000004')
            ->assertDontSee('Gym A Member')
            ->assertDontSee('Gym A Campaign')
            ->assertDontSee('wamid.gym-a')
            ->assertDontSee('Gym B Secret')
            ->assertDontSee('Gym B Campaign')
            ->assertDontSee('Cross Tenant Recipient');

        $this->authenticateInTenant($gymA, $ownerA);
        $page = Livewire::test(MessageActivity::class)->assertSuccessful();
        $records = $page->instance()->getTableRecords();

        $this->assertSame([$crossTenantLogA->id], $records->pluck('id')->all());
        $this->assertNull($records->first()?->member_name);
        $this->assertSame('+15552000004', $records->first()?->member_phone);
        $this->assertNotContains($logA->id, $records->pluck('id')->all());

        $this->authenticateInTenant($gymB, $ownerB);
        $pageB = Livewire::test(MessageActivity::class)->assertSuccessful();
        $recordsB = $pageB->instance()->getTableRecords();

        $this->assertSame([$crossTenantLogB->id], $recordsB->pluck('id')->all());
        $this->assertNotContains($logB->id, $recordsB->pluck('id')->all());

        $this->actingAs($ownerB);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gymB, true);

        $otherTenantResponse = $this->get($url);
        $this->assertContains($otherTenantResponse->status(), [403, 404]);
    }

    #[Test]
    public function filters_and_search_narrow_the_other_sends_rows(): void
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

        WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $alpha->id,
            'member_id' => $alice->id,
            'member_name' => $alice->name,
            'phone_number' => $alice->phone,
            'status' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'twilio_message_sid' => 'wamid.filter.alpha',
        ]);

        $linkedLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.filter.alpha',
            'recipient' => $alice->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'sent_at' => '2026-12-01 10:00:00',
            'delivered_at' => '2026-12-01 10:01:00',
        ]);
        $aliceLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.filter.alice',
            'recipient' => $alice->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'sent_at' => '2026-12-01 10:00:00',
            'delivered_at' => '2026-12-01 10:01:00',
        ]);
        $bobLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.filter.bob',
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

        $component = Livewire::test(MessageActivity::class)->assertSuccessful();
        $filterNames = collect($component->instance()->getTable()->getFilters())
            ->map(static fn ($filter): string => $filter->getName())
            ->all();
        $this->assertNotContains('broadcast_id', $filterNames);

        Livewire::test(MessageActivity::class)
            ->filterTable('status', WhatsAppUsageLogStatusEnum::FAILED->value)
            ->assertCanSeeTableRecords([$bobLog])
            ->assertCanNotSeeTableRecords([$linkedLog, $aliceLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->filterTable('sent_at', ['from' => '2026-12-04', 'until' => '2026-12-06'])
            ->assertCanSeeTableRecords([$bobLog])
            ->assertCanNotSeeTableRecords([$linkedLog, $aliceLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->filterTable('member_id', $alice->id)
            ->assertCanSeeTableRecords([$aliceLog])
            ->assertCanNotSeeTableRecords([$linkedLog, $bobLog, $directLog]);

        $foreignMember = GymMember::factory()->create([
            'gym_id' => Gym::factory()->create()->id,
            'name' => 'Foreign Filter Member',
            'phone' => '+15553009999',
        ]);

        Livewire::test(MessageActivity::class)
            ->filterTable('member_id', $foreignMember->id)
            ->assertCountTableRecords(0);

        Livewire::test(MessageActivity::class)
            ->filterTable('member_id', 999999999)
            ->assertCountTableRecords(0);

        Livewire::test(MessageActivity::class)
            ->searchTable('Alice Filter')
            ->assertCanSeeTableRecords([$aliceLog])
            ->assertCanNotSeeTableRecords([$linkedLog, $bobLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->searchTable('+15553000002')
            ->assertCanSeeTableRecords([$bobLog])
            ->assertCanNotSeeTableRecords([$linkedLog, $aliceLog, $directLog]);

        Livewire::test(MessageActivity::class)
            ->searchTable('wamid.filter.direct')
            ->assertCanSeeTableRecords([$directLog])
            ->assertCanNotSeeTableRecords([$linkedLog, $aliceLog, $bobLog]);
    }

    #[Test]
    public function other_sends_filter_options_are_lazy_gym_scoped_and_bounded(): void
    {
        $gym = Gym::factory()->create();
        $otherGym = Gym::factory()->create(['slug' => 'lazy-filters-other-gym']);
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->authenticateInTenant($gym, $owner);

        $members = [];
        for ($index = 1; $index <= 30; $index++) {
            $members[] = GymMember::factory()->create([
                'gym_id' => $gym->id,
                'name' => sprintf('Lazy Member %02d', $index),
                'email' => sprintf('lazy%02d@example.test', $index),
                'phone' => '+1555800' . sprintf('%04d', $index),
            ]);
        }
        $foreignMember = GymMember::factory()->create([
            'gym_id' => $otherGym->id,
            'name' => 'Lazy Member Foreign',
            'phone' => '+15558009999',
        ]);

        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        for ($index = 1; $index <= 5; $index++) {
            WhatsAppBroadcast::factory()->create([
                'gym_id' => $gym->id,
                'whatsapp_template_id' => $template->id,
                'title' => 'Lazy Broadcast ' . $index,
            ]);
        }

        WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'twilio_message_sid' => 'wamid.lazy.1',
            'recipient' => $members[0]->phone,
            'credits_used' => 1,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $component = Livewire::test(MessageActivity::class)->assertSuccessful();
        $renderQueries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertFalse(
            $renderQueries->contains(
                static fn (string $sql): bool => str_contains($sql, 'gym_members')
                    && ! str_contains($sql, 'whatsapp_usage_logs'),
            ),
            'Rendering Other Sends must not eagerly load member filter options.',
        );
        $this->assertFalse(
            $renderQueries->contains(static fn (string $sql): bool => str_contains($sql, 'whatsapp_broadcasts') && ! str_contains($sql, 'whatsapp_usage_logs')),
            'Rendering Other Sends must not eagerly load broadcast filter options.',
        );

        $filters = collect($component->instance()->getTable()->getFilters())
            ->keyBy(static fn ($filter): string => $filter->getName());

        $this->assertArrayHasKey('member_id', $filters->all());
        $this->assertArrayNotHasKey('broadcast_id', $filters->all());

        $memberFilter = $filters['member_id'];
        $this->assertInstanceOf(SelectFilter::class, $memberFilter);
        $this->assertFalse($memberFilter->isPreloaded());
        $this->assertSame([], $memberFilter->getOptions());
        $this->assertLessThanOrEqual(25, $memberFilter->getOptionsLimit());

        $searchResultsUsing = $memberFilter->getSearchResultsUsingCallback();
        $this->assertNotNull($searchResultsUsing);

        $results = $searchResultsUsing('Lazy Member');
        $this->assertCount(25, $results);
        $this->assertArrayNotHasKey($foreignMember->id, $results);
        $this->assertArrayHasKey($members[0]->id, $results);
        $gymMemberIds = array_map(static fn (GymMember $member): int => $member->id, $members);
        $this->assertSame([], array_diff(array_keys($results), $gymMemberIds));

        $getOptionLabelUsing = $memberFilter->getOptionLabelUsingCallback();
        $this->assertNotNull($getOptionLabelUsing);
        $this->assertSame($members[0]->name, $getOptionLabelUsing($members[0]->id));
        $this->assertNull($getOptionLabelUsing($foreignMember->id));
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

        $this->migrateMessageActivityPagePermissions();

        $url = MessageActivity::getUrl([], true, 'admin', $gym);
        $resourceIndexUrl = WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gym);

        $this->assertSame('WhatsApp', MessageActivity::getNavigationGroup());
        $this->assertSame('Other Sends', MessageActivity::getNavigationLabel());
        $this->assertFalse(MessageActivity::shouldRegisterNavigation());

        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
        ] as $roleName) {
            $user = $users[$roleName];
            $this->authenticateInTenant($gym, $user);
            $this->assertTrue(MessageActivity::canAccess(), "Role {$roleName} must be able to access Other Sends.");

            $this->get($url)
                ->assertOk()
                ->assertSeeText('Other Sends')
                ->assertSeeText('Back to Message Activity')
                ->assertSee($resourceIndexUrl, false);
        }

        $trainer = $users[DefaultRole::TRAINER->value];
        $this->authenticateInTenant($gym, $trainer);
        $this->assertFalse(MessageActivity::canAccess());
        $this->assertSame(403, $this->get($url)->status());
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
    public function broadcast_activity_resource_links_to_recipient_drill_down_which_back_links_to_resource_list(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->migrateMessageActivityResourcePermissions();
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

        $resourceIndexUrl = WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gym);
        $drillDownUrl = MessageActivityBroadcast::getUrl(['broadcast' => $broadcast->id], true, 'admin', $gym);

        $this->get($resourceIndexUrl)
            ->assertOk()
            ->assertSee($drillDownUrl, false);

        $this->get($drillDownUrl)
            ->assertOk()
            ->assertSeeText('Alpha Drill Down')
            ->assertSeeText('Alice Recipient')
            ->assertSeeText('+15554000001')
            ->assertSeeText('Delivered')
            ->assertSeeText('wamid.drilldown.1')
            ->assertSeeText('Back to Message Activity')
            ->assertSee($resourceIndexUrl, false);

        $this->get(MessageActivity::getUrl([], true, 'admin', $gym))
            ->assertOk()
            ->assertDontSeeText('Alice Recipient')
            ->assertDontSeeText('wamid.drilldown.1');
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
        $resourceIndexUrl = WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gym);

        $response = $this->get($url)->assertOk()
            ->assertSeeText('All Statuses Run')
            ->assertSeeText('Back to Message Activity')
            ->assertSee($resourceIndexUrl, false)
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

        $this->assertSame(404, $response->status());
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

        $this->migrateMessageActivityResourcePermissions();

        $url = MessageActivityBroadcast::getUrl(['broadcast' => $broadcast->id], true, 'admin', $gym);
        $resourceIndexUrl = WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gym);
        $resourceViewUrl = WhatsAppBroadcastActivityResource::getUrl('view', ['record' => $broadcast->id], true, 'admin', $gym);

        foreach ([
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
        ] as $roleName) {
            $user = $users[$roleName];
            $this->authenticateInTenant($gym, $user);

            $this->assertTrue(MessageActivityBroadcast::canAccess(), "Role {$roleName} must be able to access the drill-down.");
            $this->get($url)
                ->assertOk()
                ->assertSee($resourceIndexUrl, false);
        }

        $trainer = $users[DefaultRole::TRAINER->value];
        $this->authenticateInTenant($gym, $trainer);
        $this->assertFalse(MessageActivityBroadcast::canAccess());
        $this->assertSame(403, $this->get($url)->status());
        $this->assertSame(403, $this->get($resourceIndexUrl)->status());
        $this->assertSame(403, $this->get($resourceViewUrl)->status());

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
            ->assertSee($resourceIndexUrl, false)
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

        $this->migrateMessageActivityResourcePermissions();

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
        $this->migrateMessageActivityResourcePermissions();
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
        $otherSendsUrl = MessageActivity::getUrl([], true, 'admin', $gym);

        $component->assertSeeText('Alpha Broadcast Run')
            ->assertSeeText('Beta Skipped Run')
            ->assertSeeText('Completed')
            ->assertSeeText('Skipped')
            ->assertSeeText(BroadcastRunSkipReasonEnum::DAILY_LIMIT_REACHED->value)
            ->assertSeeText('Other Sends')
            ->assertSee($recipientUrl, false)
            ->assertSee($viewUrl, false)
            ->assertSee($otherSendsUrl, false);

        $this->get(WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gym))
            ->assertOk()
            ->assertSeeText('Message Activity')
            ->assertSeeText('Other Sends')
            ->assertSee($otherSendsUrl, false)
            ->assertSee($recipientUrl, false)
            ->assertSee($viewUrl, false);

        $this->get($viewUrl)
            ->assertOk()
            ->assertSeeText('Alpha Broadcast Run')
            ->assertSeeText('Completed')
            ->assertSeeText('Other Sends')
            ->assertSee($otherSendsUrl, false)
            ->assertSee($recipientUrl, false);
    }

    #[Test]
    public function broadcast_activity_default_sort_uses_created_at_when_started_at_is_null(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->migrateMessageActivityResourcePermissions();
        $this->authenticateInTenant($gym, $owner);

        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);

        $started = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Started Run',
            'status' => WhatsAppBroadcastStatusEnum::COMPLETED,
            'started_at' => '2026-12-20 09:00:00',
        ]);
        $started->forceFill([
            'created_at' => '2026-12-19 09:00:00',
            'updated_at' => '2026-12-20 09:05:00',
        ])->saveQuietly();

        $skipped = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Skipped Later Run',
            'status' => WhatsAppBroadcastStatusEnum::SKIPPED,
            'started_at' => null,
        ]);
        $skipped->forceFill([
            'created_at' => '2026-12-21 09:00:00',
            'updated_at' => '2026-12-21 09:00:00',
        ])->saveQuietly();

        $scheduled = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'title' => 'Scheduled Newest Run',
            'status' => WhatsAppBroadcastStatusEnum::SCHEDULED,
            'started_at' => null,
        ]);
        $scheduled->forceFill([
            'created_at' => '2026-12-23 09:00:00',
            'updated_at' => '2026-12-23 09:00:00',
        ])->saveQuietly();

        $component = Livewire::test(ListWhatsAppBroadcastActivities::class)->assertSuccessful();

        $this->assertSame(
            [$scheduled->id, $skipped->id, $started->id],
            $component->instance()->getTableRecords()->pluck('id')->all(),
        );
    }

    #[Test]
    public function broadcast_activity_resource_is_tenant_scoped_for_list_and_view(): void
    {
        $gymA = Gym::factory()->create(['slug' => 'broadcast-activity-a']);
        $gymB = Gym::factory()->create(['slug' => 'broadcast-activity-b']);
        $ownerA = $this->createTenantUser($gymA, DefaultRole::GYM_OWNER->value);
        $this->migrateMessageActivityResourcePermissions();
        $this->authenticateInTenant($gymA, $ownerA);

        $broadcastA = $this->createBroadcast($gymA, 'Gym A Broadcast Activity');
        $broadcastB = $this->createBroadcast($gymB, 'Gym B Private Broadcast');

        $component = Livewire::test(ListWhatsAppBroadcastActivities::class)->assertSuccessful();
        $this->assertSame([$broadcastA->id], $component->instance()->getTableRecords()->pluck('id')->all());

        $listUrl = WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $gymA);
        $this->get($listUrl)
            ->assertOk()
            ->assertSeeText('Message Activity')
            ->assertSeeText('Gym A Broadcast Activity')
            ->assertDontSeeText('Gym B Private Broadcast');

        $crossTenantViewUrl = WhatsAppBroadcastActivityResource::getUrl('view', ['record' => $broadcastB->id], true, 'admin', $gymA);
        $response = $this->get($crossTenantViewUrl);

        $this->assertSame(404, $response->status());
        $response->assertDontSeeText('Gym B Private Broadcast');
    }

    #[Test]
    public function broadcast_activity_resource_has_no_create_edit_or_delete_actions(): void
    {
        $gym = Gym::factory()->create();
        $owner = $this->createTenantUser($gym, DefaultRole::GYM_OWNER->value);
        $this->migrateMessageActivityResourcePermissions();
        $this->authenticateInTenant($gym, $owner);

        $broadcast = $this->createBroadcast($gym, 'Read Only Broadcast Activity');

        $this->assertFalse(WhatsAppBroadcastActivityResource::canCreate());
        $this->assertFalse(WhatsAppBroadcastActivityResource::canEdit($broadcast));
        $this->assertFalse(WhatsAppBroadcastActivityResource::canDelete($broadcast));
        $this->assertFalse(WhatsAppBroadcastActivityResource::canDeleteAny());

        $otherSendsUrl = MessageActivity::getUrl([], true, 'admin', $gym);

        $list = Livewire::test(ListWhatsAppBroadcastActivities::class)->assertSuccessful();
        $table = $list->instance()->getTable();

        $this->assertSame([], $table->getActions());
        $this->assertSame([], $table->getBulkActions());

        $list->assertSeeText('Message Activity')
            ->assertSeeText('Other Sends')
            ->assertSee($otherSendsUrl, false)
            ->assertDontSeeText('New message activity')
            ->assertDontSeeText('Resend')
            ->assertDontSeeText('Refresh delivery status');

        $view = Livewire::test(ViewWhatsAppBroadcastActivity::class, ['record' => $broadcast->id])
            ->assertSuccessful();

        $view->assertSeeText('Other Sends')
            ->assertSee($otherSendsUrl, false)
            ->assertDontSeeText('Edit')
            ->assertDontSeeText('Delete')
            ->assertDontSeeText('Resend')
            ->assertDontSeeText('Refresh delivery status');
    }

    private function migrateMessageActivityPagePermissions(): void
    {
        (require database_path('migrations/2026_12_26_000000_create_message_activity_permissions.php'))->up();
    }

    private function migrateMessageActivityResourcePermissions(): void
    {
        (require database_path('migrations/2026_12_27_000000_create_message_activity_resource_permissions.php'))->up();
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

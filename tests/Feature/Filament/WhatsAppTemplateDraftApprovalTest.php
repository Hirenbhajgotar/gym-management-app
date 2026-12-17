<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\DTOs\WhatsAppTemplates\TemplateSubmissionResult;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppTemplateDraftApprovalTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private User $owner;

    private int $templateSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $this->owner = User::factory()->create();
        $this->gym->users()->attach($this->owner->id, ['role' => DefaultRole::GYM_OWNER->value]);

        setPermissionsTeamId($this->gym->id);
        $role = Role::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $this->owner->assignRole($role);

        $permissions = [];
        foreach ([
            'view_any_whatsapp_template',
            'view_whatsapp_template',
            'create_whatsapp_template',
            'update_whatsapp_template',
        ] as $name) {
            $permissions[] = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }
        $role->permissions()->syncWithoutDetaching($permissions);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        config(['services.twilio.use_sandbox' => false]);
        $this->actingAs($this->owner);
        Filament::setTenant($this->gym);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        WhatsAppProviderFactory::clearTestProviders();
        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function templates_page_banner_counts_only_non_deleted_draft_gym_templates(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'draft_one', 'display_name' => 'Draft One']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'draft_two', 'display_name' => 'Draft Two']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, ['name' => 'rejected_one']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['name' => 'approved_one']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, ['name' => 'pending_one']);

        $deletedDraft = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'deleted_draft']);
        $deletedDraft->delete();

        $this->createBlueprint('blueprint_draft', WhatsAppTemplateStatusEnum::DRAFT);

        $otherGym = Gym::factory()->create();
        $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'gym_id' => $otherGym->id,
            'name' => 'other_gym_draft',
        ]);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSee('2 draft templates need Meta approval')
            ->assertSee('Submit your draft templates to Meta for approval')
            ->assertSee('only approved templates can be used in broadcasts and automated notifications');
    }

    #[Test]
    public function templates_page_banner_uses_singular_wording_for_one_draft(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'only_draft']);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSee('1 draft template needs Meta approval');
    }

    #[Test]
    public function templates_page_header_actions_live_inside_the_single_livewire_root(): void
    {
        $html = Livewire::test(ListWhatsAppTemplates::class)->html();

        $this->assertMatchesRegularExpression(
            '/^\s*<div\b(?=[^>]*\bwire:id=")[^>]*>/',
            $html,
            'The page must have a single root element so the header actions are bound to the Livewire component.',
        );
        $this->assertDoesNotMatchRegularExpression('/<style\b[^>]*\bwire:id=/', $html);
    }

    #[Test]
    public function templates_page_banner_and_submit_all_action_are_hidden_without_eligible_drafts(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['name' => 'approved_one']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, ['name' => 'rejected_one']);

        $deletedDraft = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'deleted_draft']);
        $deletedDraft->delete();

        $this->createBlueprint('blueprint_draft', WhatsAppTemplateStatusEnum::DRAFT);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertDontSee('draft templates need Meta approval')
            ->assertDontSee('draft template needs Meta approval')
            ->assertActionHidden('submitAllDrafts');
    }

    #[Test]
    public function draft_row_shows_inline_approval_hint(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'name' => 'draft_hint',
            'display_name' => 'Draft Hint',
        ]);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSee('Not submitted — submit it for approval.');
    }

    #[Test]
    public function non_draft_rows_do_not_show_the_draft_approval_hint(): void
    {
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['name' => 'approved_hint']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, ['name' => 'rejected_hint']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, ['name' => 'pending_hint']);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertDontSee('Not submitted — submit it for approval.')
            ->assertSee('Waiting for Meta review — usually a few hours.')
            ->assertSee('Meta rejected it — fix the content, then resubmit.');
    }

    #[Test]
    public function status_hints_follow_each_rows_provider_in_a_twilio_gym(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);
        WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);

        $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, [
            'name' => 'twilio_pending',
            'meta_template_id' => null,
            'twilio_template_sid' => 'HXpending',
        ]);
        $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, [
            'name' => 'legacy_twilio_pending',
            'meta_template_id' => null,
            'twilio_template_sid' => null,
        ]);
        $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, [
            'name' => 'twilio_rejected',
            'meta_template_id' => null,
            'twilio_template_sid' => null,
            'rejection_reason' => 'Promotional language is not allowed in utility templates.',
        ]);
        $this->createTemplate(WhatsAppTemplateStatusEnum::DISABLED, [
            'name' => 'twilio_disabled',
            'meta_template_id' => null,
            'twilio_template_sid' => null,
        ]);
        $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, [
            'name' => 'meta_rejected',
            'rejection_reason' => 'Promotional language is not allowed in utility templates.',
        ]);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSee('Waiting for Twilio approval — usually a few hours.')
            ->assertSee('Twilio rejected it — fix the content, then resubmit.')
            ->assertSee('Paused or disabled by Twilio — not usable.')
            ->assertSee('Meta rejected it — fix the content, then resubmit.');
    }

    #[Test]
    public function status_hints_resolve_the_gym_provider_once_per_render_not_once_per_row(): void
    {
        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);
        WhatsAppProviderFactory::invalidateProviderCache($this->gym->id);

        foreach (range(1, 5) as $index) {
            $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, [
                'name' => 'legacy_twilio_pending_' . $index,
                'meta_template_id' => null,
                'twilio_template_sid' => null,
            ]);
        }

        $accountQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$accountQueries): void {
            if (str_contains($query->sql, 'whatsapp_accounts')) {
                $accountQueries++;
            }
        });

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertSee('Waiting for Twilio approval — usually a few hours.');

        $this->assertSame(1, $accountQueries, 'The tenant provider should be fetched once for all rows, not once per row.');
    }

    #[Test]
    public function submit_all_drafts_action_confirms_and_submits_every_eligible_draft(): void
    {
        $draftOne = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'draft_one']);
        $draftTwo = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'draft_two']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, ['name' => 'rejected_one']);
        $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['name' => 'approved_one']);

        $deletedDraft = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'deleted_draft']);
        $deletedDraft->delete();

        $this->createBlueprint('blueprint_draft', WhatsAppTemplateStatusEnum::DRAFT);

        $otherGym = Gym::factory()->create();
        $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'gym_id' => $otherGym->id,
            'name' => 'other_gym_draft',
        ]);

        $submittedIds = [];
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('submitTemplate')
            ->twice()
            ->andReturnUsing(function (WhatsAppTemplate $template) use (&$submittedIds): TemplateSubmissionResult {
                $submittedIds[] = $template->id;

                return TemplateSubmissionResult::fromMetaResponse('meta-' . $template->id, 'PENDING');
            });
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertActionVisible('submitAllDrafts')
            ->mountAction('submitAllDrafts')
            ->assertSee('Submit All Drafts for Meta Approval');

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('submitAllDrafts')
            ->assertNotified('Templates Submitted!');

        $this->assertEqualsCanonicalizing([$draftOne->id, $draftTwo->id], $submittedIds);
    }

    #[Test]
    public function bulk_submit_drafts_action_confirms_and_submits_only_eligible_selected_drafts(): void
    {
        $draftOne = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'draft_one']);
        $draftTwo = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, ['name' => 'draft_two']);
        $approved = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['name' => 'approved_one']);
        $rejected = $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, ['name' => 'rejected_one']);
        $pending = $this->createTemplate(WhatsAppTemplateStatusEnum::PENDING, ['name' => 'pending_one']);

        $submittedIds = [];
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('submitTemplate')
            ->twice()
            ->andReturnUsing(function (WhatsAppTemplate $template) use (&$submittedIds): TemplateSubmissionResult {
                $submittedIds[] = $template->id;

                return TemplateSubmissionResult::fromMetaResponse('meta-' . $template->id, 'PENDING');
            });
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertTableBulkActionVisible('submitDrafts')
            ->mountTableBulkAction('submitDrafts', [$draftOne, $draftTwo, $approved])
            ->assertSee('Submit Drafts for Meta Approval');

        Livewire::test(ListWhatsAppTemplates::class)
            ->callTableBulkAction('submitDrafts', [$draftOne, $draftTwo, $approved, $rejected, $pending])
            ->assertNotified('Templates Submitted!');

        $this->assertEqualsCanonicalizing([$draftOne->id, $draftTwo->id], $submittedIds);
    }

    #[Test]
    public function bulk_submit_drafts_action_warns_when_no_selected_rows_are_eligible_drafts(): void
    {
        $approved = $this->createTemplate(WhatsAppTemplateStatusEnum::APPROVED, ['name' => 'approved_one']);
        $rejected = $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, ['name' => 'rejected_one']);

        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldNotReceive('submitTemplate');
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Livewire::test(ListWhatsAppTemplates::class)
            ->callTableBulkAction('submitDrafts', [$approved, $rejected])
            ->assertNotified('No Draft Templates Selected');
    }

    #[Test]
    public function bulk_submit_drafts_action_continues_after_a_provider_failure_and_notifies_per_failed_template(): void
    {
        $failing = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'name' => 'failing_draft',
            'display_name' => 'Failing Draft',
        ]);
        $succeeding = $this->createTemplate(WhatsAppTemplateStatusEnum::DRAFT, [
            'name' => 'succeeding_draft',
            'display_name' => 'Succeeding Draft',
        ]);

        $failing->forceFill(['created_at' => now()->addMinute()])->saveQuietly();
        $succeeding->forceFill(['created_at' => now()->subMinute()])->saveQuietly();

        $submittedIds = [];
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('submitTemplate')
            ->twice()
            ->andReturnUsing(function (WhatsAppTemplate $template) use (&$submittedIds, $failing): TemplateSubmissionResult {
                $submittedIds[] = $template->id;

                if ($template->id === $failing->id) {
                    return TemplateSubmissionResult::fromError('Meta rejected the template.');
                }

                return TemplateSubmissionResult::fromMetaResponse('meta-' . $template->id, 'PENDING');
            });
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Livewire::test(ListWhatsAppTemplates::class)
            ->callTableBulkAction('submitDrafts', [$failing, $succeeding]);

        $this->assertSame([$failing->id, $succeeding->id], $submittedIds);

        /** @var array<int, array<string, mixed>> $notifications */
        $notifications = session('filament.notifications', []);
        $failureNotification = collect($notifications)->firstWhere('title', 'Submission Failed');

        $this->assertIsArray($failureNotification);
        $this->assertSame('danger', $failureNotification['status'] ?? null);
        $this->assertStringContainsString('Failing Draft (failing_draft)', (string) ($failureNotification['body'] ?? ''));
        $this->assertStringContainsString('Meta rejected the template.', (string) ($failureNotification['body'] ?? ''));
        $this->assertNotNull(collect($notifications)->firstWhere('title', 'Templates Submitted!'));
    }

    #[Test]
    public function rejected_template_row_resubmit_flow_stays_unchanged(): void
    {
        $rejected = $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, [
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'rejection_reason' => 'Promotional language is not allowed in utility templates.',
        ]);

        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('submitTemplate')
            ->once()
            ->with(Mockery::on(fn (WhatsAppTemplate $template): bool => $template->id === $rejected->id))
            ->andReturn(TemplateSubmissionResult::fromMetaResponse('meta-resubmit', 'PENDING'));
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertTableActionVisible('resubmit', $rejected)
            ->callTableAction('resubmit', $rejected)
            ->assertNotified('Template Resubmitted!');

        $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $rejected->fresh()->status);
    }

    #[Test]
    public function rejected_template_edit_page_resubmit_flow_stays_unchanged(): void
    {
        $rejected = $this->createTemplate(WhatsAppTemplateStatusEnum::REJECTED, [
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'rejection_reason' => 'Promotional language is not allowed in utility templates.',
        ]);

        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('submitTemplate')
            ->once()
            ->with(Mockery::on(fn (WhatsAppTemplate $template): bool => $template->id === $rejected->id))
            ->andReturn(TemplateSubmissionResult::fromMetaResponse('meta-resubmit', 'PENDING'));
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        Livewire::test(EditWhatsAppTemplate::class, ['record' => $rejected->getRouteKey()])
            ->assertActionVisible('resubmit')
            ->callAction('resubmit')
            ->assertNotified('Template Resubmitted!');

        $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $rejected->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTemplate(WhatsAppTemplateStatusEnum $status, array $attributes = []): WhatsAppTemplate
    {
        $this->templateSequence++;

        return WhatsAppTemplate::factory()->create(array_merge([
            'gym_id' => $this->gym->id,
            'name' => 'template_' . $this->templateSequence,
            'display_name' => 'Template ' . $this->templateSequence,
            'body' => 'Hi {{1}}, this is a test message.',
            'category' => 'utility',
            'status' => $status,
            'is_active' => true,
        ], $attributes));
    }

    private function createBlueprint(string $name, WhatsAppTemplateStatusEnum $status): WhatsAppTemplate
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => $name,
            'display_name' => ucwords(str_replace('_', ' ', $name)),
            'body' => 'Body for ' . $name,
            'category' => 'utility',
            'status' => $status,
            'is_active' => true,
        ]);

        $blueprint->is_default = true;
        $blueprint->save();

        return $blueprint;
    }
}

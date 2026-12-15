<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\ImportDefaultWhatsAppTemplatesJob;
use App\Jobs\ImportWhatsAppTemplatesJob;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsAppTemplateService;
use Database\Seeders\WhatsAppDefaultTemplatesSeeder;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppDefaultTemplatesActivationTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(WhatsAppDefaultTemplatesSeeder::class);
    }

    #[Test]
    public function activating_an_account_imports_defaults_once_as_gym_owned_drafts(): void
    {
        $gym = Gym::factory()->create();
        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);

        $account->update(['status' => WhatsAppAccountStatusEnum::ACTIVE]);

        $templates = WhatsAppTemplate::query()->where('gym_id', $gym->id)->get();

        $this->assertCount(10, $templates);

        foreach ($templates as $template) {
            $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $template->status);
            $this->assertSame($gym->id, $template->gym_id);
            $this->assertTrue($template->is_active);
            $this->assertFalse($template->is_default);
        }

        $account->refresh();
        $this->assertNotNull($account->default_templates_imported_at);

        $welcome = $templates->firstWhere('name', NotificationType::WELCOME->value);
        $this->assertNotNull($welcome);
        $welcome->delete();

        $account->update(['waba_name' => 'Renamed WABA']);

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
        $this->assertTrue(WhatsAppTemplate::withTrashed()->whereKey($welcome->id)->exists());
    }

    #[Test]
    public function creating_an_active_and_verified_account_dispatches_the_default_import_job(): void
    {
        Queue::fake();

        $gym = Gym::factory()->create();
        $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        Queue::assertPushed(ImportDefaultWhatsAppTemplatesJob::class, function (ImportDefaultWhatsAppTemplatesJob $job) use ($gym): bool {
            return $job->gymId === $gym->id;
        });
        Queue::assertNotPushed(ImportWhatsAppTemplatesJob::class);
    }

    #[Test]
    public function transitioning_to_active_and_verified_dispatches_the_default_import_job(): void
    {
        $gym = Gym::factory()->create();
        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        Queue::fake();

        $account->update([
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        Queue::assertPushed(ImportDefaultWhatsAppTemplatesJob::class, function (ImportDefaultWhatsAppTemplatesJob $job) use ($gym): bool {
            return $job->gymId === $gym->id;
        });
    }

    #[Test]
    public function pending_or_unverified_accounts_do_not_dispatch_the_default_import_job(): void
    {
        Queue::fake();

        $pendingGym = Gym::factory()->create();
        $this->createAccount($pendingGym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        $unverifiedGym = Gym::factory()->create();
        $this->createAccount($unverifiedGym, [
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        Queue::assertNotPushed(ImportDefaultWhatsAppTemplatesJob::class);
    }

    #[Test]
    public function the_import_job_respects_the_marker_and_does_not_resurrect_deleted_copies(): void
    {
        Queue::fake();

        $gym = Gym::factory()->create();
        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);
        $account->update(['status' => WhatsAppAccountStatusEnum::ACTIVE]);

        $job = new ImportDefaultWhatsAppTemplatesJob($gym->id);
        $job->handle();

        $account->refresh();
        $marker = $account->default_templates_imported_at;
        $this->assertNotNull($marker);

        $welcome = WhatsAppTemplate::query()
            ->where('gym_id', $gym->id)
            ->where('name', NotificationType::WELCOME->value)
            ->firstOrFail();
        $welcome->delete();

        $job->handle();

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
        $this->assertTrue(WhatsAppTemplate::withTrashed()->whereKey($welcome->id)->exists());
        $account->refresh();
        $this->assertEquals($marker, $account->default_templates_imported_at);
    }

    #[Test]
    public function the_import_job_skips_soft_deleted_gym_template_names(): void
    {
        Queue::fake();

        $gym = Gym::factory()->create();
        $deleted = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => NotificationType::WELCOME->value,
            'display_name' => 'Deleted Custom Welcome',
            'body' => 'Deleted custom body',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $deleted->delete();

        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);
        $account->update(['status' => WhatsAppAccountStatusEnum::ACTIVE]);

        (new ImportDefaultWhatsAppTemplatesJob($gym->id))->handle();

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $gym->id,
            'name' => NotificationType::WELCOME->value,
            'deleted_at' => null,
        ]);

        $deletedRow = WhatsAppTemplate::withTrashed()->findOrFail($deleted->id);
        $this->assertTrue($deletedRow->trashed());
        $this->assertSame('Deleted custom body', $deletedRow->body);
        $this->assertNotNull($account->refresh()->default_templates_imported_at);
    }

    #[Test]
    public function the_import_job_never_overwrites_an_existing_gym_template(): void
    {
        Queue::fake();

        $gym = Gym::factory()->create();
        $existing = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => NotificationType::WELCOME->value,
            'display_name' => 'Custom Welcome',
            'body' => 'Custom body',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);

        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);
        $account->update(['status' => WhatsAppAccountStatusEnum::ACTIVE]);

        (new ImportDefaultWhatsAppTemplatesJob($gym->id))->handle();

        $existing->refresh();
        $this->assertSame('Custom Welcome', $existing->display_name);
        $this->assertSame('Custom body', $existing->body);
        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $existing->status);
        $this->assertSame(1, WhatsAppTemplate::withTrashed()->where('gym_id', $gym->id)->where('name', NotificationType::WELCOME->value)->count());
        $this->assertSame(10, WhatsAppTemplate::withTrashed()->where('gym_id', $gym->id)->count());
        $this->assertSame(10, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
    }

    #[Test]
    public function the_import_job_copies_only_active_default_templates(): void
    {
        Queue::fake();

        WhatsAppTemplate::query()
            ->withoutGlobalScopes()
            ->whereNull('gym_id')
            ->where('name', NotificationType::WELCOME->value)
            ->update(['is_active' => false]);

        $gym = Gym::factory()->create();
        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);
        $account->update(['status' => WhatsAppAccountStatusEnum::ACTIVE]);

        (new ImportDefaultWhatsAppTemplatesJob($gym->id))->handle();

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $gym->id,
            'name' => NotificationType::WELCOME->value,
        ]);
    }

    #[Test]
    public function the_import_job_does_not_mark_a_gym_when_the_import_fails(): void
    {
        Queue::fake();

        $gym = Gym::factory()->create();
        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);
        $account->update(['status' => WhatsAppAccountStatusEnum::ACTIVE]);

        $service = Mockery::mock(WhatsAppTemplateService::class);
        $service->shouldReceive('createDefaultTemplates')
            ->once()
            ->with($gym->id)
            ->andThrow(new RuntimeException('Template copy failed'));
        $this->app->instance(WhatsAppTemplateService::class, $service);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Template copy failed');

        try {
            (new ImportDefaultWhatsAppTemplatesJob($gym->id))->handle();
        } finally {
            $this->assertNull($account->refresh()->default_templates_imported_at);
        }
    }

    #[Test]
    public function the_import_job_skips_non_active_or_unverified_accounts(): void
    {
        $gym = Gym::factory()->create();
        $account = $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        (new ImportDefaultWhatsAppTemplatesJob($gym->id))->handle();

        $this->assertSame(0, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
        $this->assertNull($account->refresh()->default_templates_imported_at);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createAccount(Gym $gym, array $overrides = []): WhatsAppAccount
    {
        return WhatsAppAccount::query()->create(array_merge([
            'gym_id' => $gym->id,
            'waba_id' => 'waba_' . $gym->id,
            'meta_access_token' => 'token_' . $gym->id,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ], $overrides));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Enums\NotificationType;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use Database\Seeders\WhatsAppDefaultTemplatesSeeder;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class BackfillWhatsAppDefaultTemplatesCommandTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->seed(WhatsAppDefaultTemplatesSeeder::class);
    }

    #[Test]
    public function it_reports_eligible_gyms_without_writing_by_default(): void
    {
        $gym = Gym::factory()->create();
        $account = $this->createActiveAccount($gym);

        $this->artisan('whatsapp:backfill-default-templates')
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Inserted: 0')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $this->assertSame(0, WhatsAppTemplate::withTrashed()->where('gym_id', $gym->id)->count());
        $this->assertNull($account->refresh()->default_templates_imported_at);
    }

    #[Test]
    public function it_imports_defaults_for_active_verified_gyms_when_executed(): void
    {
        $gym = Gym::factory()->create();
        $account = $this->createActiveAccount($gym);

        $this->artisan('whatsapp:backfill-default-templates', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Inserted: 1')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();

        $templates = WhatsAppTemplate::query()->where('gym_id', $gym->id)->get();
        $this->assertCount(10, $templates);

        foreach ($templates as $template) {
            $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $template->status);
            $this->assertTrue($template->is_active);
            $this->assertFalse($template->is_default);
        }

        $this->assertNotNull($account->refresh()->default_templates_imported_at);
    }

    #[Test]
    public function it_skips_gyms_that_already_have_the_import_marker_on_a_second_run(): void
    {
        $gym = Gym::factory()->create();
        $account = $this->createActiveAccount($gym);

        $this->artisan('whatsapp:backfill-default-templates', ['--execute' => true])
            ->assertSuccessful();

        $welcome = WhatsAppTemplate::query()
            ->where('gym_id', $gym->id)
            ->where('name', NotificationType::WELCOME->value)
            ->firstOrFail();
        $welcome->delete();

        $marker = $account->refresh()->default_templates_imported_at;
        $this->assertNotNull($marker);

        $this->artisan('whatsapp:backfill-default-templates', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 0')
            ->expectsOutputToContain('Inserted: 0')
            ->expectsOutputToContain('Skipped: 1')
            ->assertSuccessful();

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
        $this->assertTrue(WhatsAppTemplate::withTrashed()->whereKey($welcome->id)->exists());
        $this->assertEquals($marker, $account->refresh()->default_templates_imported_at);
    }

    #[Test]
    public function it_ignores_accounts_that_are_not_active_and_verified(): void
    {
        $eligibleGym = Gym::factory()->create();
        $this->createActiveAccount($eligibleGym);

        $pendingGym = Gym::factory()->create();
        $pendingAccount = $this->createAccount($pendingGym, [
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        $unverifiedGym = Gym::factory()->create();
        $unverifiedAccount = $this->createAccount($unverifiedGym, [
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ]);

        $this->artisan('whatsapp:backfill-default-templates', ['--execute' => true])
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Inserted: 1')
            ->assertSuccessful();

        $this->assertSame(10, WhatsAppTemplate::query()->where('gym_id', $eligibleGym->id)->count());
        $this->assertSame(0, WhatsAppTemplate::query()->where('gym_id', $pendingGym->id)->count());
        $this->assertSame(0, WhatsAppTemplate::query()->where('gym_id', $unverifiedGym->id)->count());
        $this->assertNull($pendingAccount->refresh()->default_templates_imported_at);
        $this->assertNull($unverifiedAccount->refresh()->default_templates_imported_at);
    }

    #[Test]
    public function it_respects_existing_and_soft_deleted_gym_template_names(): void
    {
        $gym = Gym::factory()->create();
        $existing = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => NotificationType::WELCOME->value,
            'display_name' => 'Custom Welcome',
            'body' => 'Custom body',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
        ]);
        $deleted = WhatsAppTemplate::factory()->create([
            'gym_id' => $gym->id,
            'name' => NotificationType::BIRTHDAY->value,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
        ]);
        $deleted->delete();

        $account = $this->createActiveAccount($gym);

        $this->artisan('whatsapp:backfill-default-templates', ['--execute' => true])
            ->expectsOutputToContain('Inserted: 1')
            ->assertSuccessful();

        $existingRow = WhatsAppTemplate::query()->findOrFail($existing->id);
        $this->assertSame('Custom body', $existingRow->body);
        $this->assertSame(WhatsAppTemplateStatusEnum::APPROVED, $existingRow->status);

        $this->assertSame(9, WhatsAppTemplate::query()->where('gym_id', $gym->id)->count());
        $this->assertSame(10, WhatsAppTemplate::withTrashed()->where('gym_id', $gym->id)->count());
        $this->assertTrue(WhatsAppTemplate::withTrashed()->whereKey($deleted->id)->exists());
        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $gym->id,
            'name' => NotificationType::BIRTHDAY->value,
            'deleted_at' => null,
        ]);
        $this->assertNotNull($account->refresh()->default_templates_imported_at);
    }

    private function createActiveAccount(Gym $gym): WhatsAppAccount
    {
        return $this->createAccount($gym, [
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);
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
            'verification_status' => WhatsAppAccountVerificationStatusEnum::PENDING,
        ], $overrides));
    }
}

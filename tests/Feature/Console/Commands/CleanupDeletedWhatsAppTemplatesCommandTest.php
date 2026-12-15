<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\DTOs\WhatsAppTemplates\TemplateDeletionResult;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\TwilioWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class CleanupDeletedWhatsAppTemplatesCommandTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use ReusesMigratedTestDatabase;

    protected function tearDown(): void
    {
        WhatsAppProviderFactory::clearTestProviders();

        parent::tearDown();
    }

    #[Test]
    public function it_uses_a_30_day_threshold_and_force_deletes_only_after_provider_deletion_succeeds(): void
    {
        $gym = Gym::factory()->create();
        $provider = $this->registerMetaProvider($gym->id);

        $expired = $this->createDeletedTemplate($gym->id, 'expired_template', now()->subDays(31));
        $withinWindow = $this->createDeletedTemplate($gym->id, 'recent_template', now()->subDays(29));

        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->once()
            ->with(Mockery::on(fn (WhatsAppTemplate $record): bool => $record->id === $expired->id))
            ->andReturn(TemplateDeletionResult::success());

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $expired->id]);
        $this->assertSoftDeleted('whatsapp_templates', ['id' => $withinWindow->id]);
    }

    #[Test]
    public function it_cleans_legacy_meta_and_twilio_templates_with_the_same_command(): void
    {
        $metaGym = Gym::factory()->create();
        $twilioGym = Gym::factory()->create();

        $metaProvider = $this->registerMetaProvider($metaGym->id);
        $twilioProvider = Mockery::mock(TwilioWhatsAppProvider::class);
        WhatsAppProviderFactory::setTestProvider($twilioGym->id, $twilioProvider);

        $metaTemplate = $this->createDeletedTemplate($metaGym->id, 'legacy_meta_template', now()->subDays(45));
        $twilioTemplate = $this->createDeletedTemplate($twilioGym->id, 'legacy_twilio_template', now()->subDays(45), twilioSid: 'HXlegacy_444');

        /** @var Mockery\Expectation $metaExpectation */
        $metaExpectation = $metaProvider->shouldReceive('deleteTemplate');
        $metaExpectation->once()
            ->with(Mockery::on(fn (WhatsAppTemplate $record): bool => $record->id === $metaTemplate->id))
            ->andReturn(TemplateDeletionResult::success());

        /** @var Mockery\Expectation $twilioExpectation */
        $twilioExpectation = $twilioProvider->shouldReceive('deleteTemplate');
        $twilioExpectation->once()
            ->with(Mockery::on(fn (WhatsAppTemplate $record): bool => $record->id === $twilioTemplate->id))
            ->andReturn(TemplateDeletionResult::success());

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $metaTemplate->id]);
        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $twilioTemplate->id]);
    }

    #[Test]
    public function it_keeps_the_soft_deleted_row_when_provider_deletion_fails(): void
    {
        $gym = Gym::factory()->create();
        $provider = $this->registerMetaProvider($gym->id);

        $failed = $this->createDeletedTemplate($gym->id, 'failed_transient_template', now()->subDays(31));
        $succeeded = $this->createDeletedTemplate($gym->id, 'succeeded_template', now()->subDays(31));

        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->twice()
            ->andReturnUsing(function (WhatsAppTemplate $template) use ($failed): TemplateDeletionResult {
                if ($template->id === $failed->id) {
                    return TemplateDeletionResult::transientFailure('Provider returned 503');
                }

                return TemplateDeletionResult::success();
            });

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $failed->id]);
        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $succeeded->id]);
    }

    #[Test]
    public function disabled_meta_templates_fail_permanently_without_looping_or_force_deleting(): void
    {
        $gym = Gym::factory()->create();
        $superAdmin = User::factory()->create();
        $role = Role::findOrCreate(DefaultRole::SUPER_ADMIN->value, 'web');
        $superAdmin->assignRole($role);

        $provider = $this->registerMetaProvider($gym->id);
        $template = $this->createDeletedTemplate(
            $gym->id,
            'disabled_meta_template',
            now()->subDays(31),
            status: WhatsAppTemplateStatusEnum::DISABLED,
        );

        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->once()
            ->with(Mockery::on(fn (WhatsAppTemplate $record): bool => $record->id === $template->id))
            ->andReturn(TemplateDeletionResult::permanentFailure('Template is disabled in Meta and cannot be deleted.'));

        Log::spy();
        Notification::fake();

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        Log::shouldHaveReceived('error')->once();
        Notification::assertSentTo(
            $superAdmin,
            DatabaseNotification::class,
            function (DatabaseNotification $notification): bool {
                $data = $notification->toArray();

                return str_contains((string) ($data['title'] ?? ''), 'deletion failed permanently')
                    && str_contains((string) ($data['body'] ?? ''), 'soft-deleted');
            }
        );
    }

    #[Test]
    public function default_blueprints_never_trigger_provider_deletion(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'legacy_blueprint_444',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
            'is_active' => true,
        ]);
        $blueprint->delete();
        WhatsAppTemplate::withTrashed()->whereKey($blueprint->id)->update(['deleted_at' => now()->subDays(45)]);

        $provider = $this->registerMetaProvider(999999);
        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->never();

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $blueprint->id]);
    }

    private function registerMetaProvider(int $gymId): object
    {
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        WhatsAppProviderFactory::setTestProvider($gymId, $provider);

        return $provider;
    }

    private function createDeletedTemplate(
        int $gymId,
        string $name,
        \Illuminate\Support\Carbon $deletedAt,
        ?string $twilioSid = null,
        WhatsAppTemplateStatusEnum $status = WhatsAppTemplateStatusEnum::APPROVED,
    ): WhatsAppTemplate {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gymId,
            'name' => $name,
            'status' => $status,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->meta_template_id = 'meta_' . $name;
        $template->twilio_template_sid = $twilioSid;
        $template->save();
        $template->delete();
        WhatsAppTemplate::withTrashed()->whereKey($template->id)->update(['deleted_at' => $deletedAt]);

        return WhatsAppTemplate::withTrashed()->findOrFail($template->id);
    }
}

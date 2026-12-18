<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\DTOs\WhatsAppTemplates\TemplateDeletionResult;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppTemplate;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\TwilioWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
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
        $twilioTemplate = $this->createDeletedTemplate($twilioGym->id, 'legacy_twilio_template', now()->subDays(45), twilioSid: 'HXlegacy_444', withMetaId: false);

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
        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertDatabaseHas('whatsapp_templates', [
            'id' => $template->id,
            'provider_deletion_failure_reason' => 'Template is disabled in Meta and cannot be deleted.',
        ]);
        $this->assertNotNull(
            WhatsAppTemplate::withTrashed()->findOrFail($template->id)->provider_deletion_permanent_failure_at
        );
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
        Notification::assertSentToTimes($superAdmin, DatabaseNotification::class, 1);
    }

    #[Test]
    public function cleanup_routes_a_legacy_meta_row_to_meta_in_a_twilio_configured_gym(): void
    {
        $gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'twilio_account_sid' => 'ACtwilio_gym_legacy_meta',
            'twilio_auth_token' => 'twilio_token_legacy_meta',
            'waba_id' => 'waba_legacy_meta_row',
            'meta_access_token' => 'meta_token_legacy_row',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        $template = $this->createDeletedTemplate(
            $gym->id,
            'legacy_meta_in_twilio_gym',
            now()->subDays(45),
        );

        Http::fake(['*' => Http::response([], 200)]);

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        Http::assertSent(static function (Request $request) use ($template): bool {
            if ($request->method() !== 'DELETE'
                || ! str_contains($request->url(), 'graph.facebook.com')
                || ! str_contains($request->url(), '/waba_legacy_meta_row/message_templates')) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['name'] ?? null) === $template->name
                && ($query['hsm_id'] ?? null) === $template->meta_template_id;
        });
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'content.twilio.com'));
        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $template->id]);
    }

    #[Test]
    public function cleanup_routes_a_legacy_twilio_row_to_twilio_in_a_meta_configured_gym(): void
    {
        Config::set('services.twilio.use_sandbox', false);
        Config::set('services.twilio.master_sid', 'ACmaster_cleanup_contract');
        Config::set('services.twilio.master_token', 'master_token_cleanup_contract');

        $gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba_current_meta_gym',
            'meta_access_token' => 'meta_token_current_gym',
            'twilio_account_sid' => 'ACtwilio_sub_legacy_row',
            'twilio_auth_token' => 'twilio_sub_token_legacy_row',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        $template = $this->createDeletedTemplate(
            $gym->id,
            'legacy_twilio_in_meta_gym',
            now()->subDays(45),
            twilioSid: 'HXlegacy_twilio_in_meta',
            withMetaId: false,
        );

        Http::fake(['*' => Http::response('', 204)]);

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'DELETE'
            && $request->url() === 'https://content.twilio.com/v1/Content/HXlegacy_twilio_in_meta');
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com'));
        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $template->id]);
    }

    #[Test]
    public function unresolvable_other_provider_identifier_is_permanent_failure_and_notifies_once(): void
    {
        $gym = Gym::factory()->create();
        $superAdmin = User::factory()->create();
        $role = Role::findOrCreate(DefaultRole::SUPER_ADMIN->value, 'web');
        $superAdmin->assignRole($role);

        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::TWILIO,
            'twilio_account_sid' => 'ACtwilio_only_gym',
            'twilio_auth_token' => 'twilio_only_token',
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::VERIFIED,
        ]);

        $template = $this->createDeletedTemplate(
            $gym->id,
            'unresolvable_meta_identifier',
            now()->subDays(45),
        );

        Log::spy();
        Notification::fake();

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();
        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $stored = WhatsAppTemplate::withTrashed()->findOrFail($template->id);
        $this->assertTrue($stored->trashed());
        $this->assertNotNull($stored->provider_deletion_permanent_failure_at);
        $this->assertStringContainsString('WABA not configured', (string) $stored->provider_deletion_failure_reason);
        Log::shouldHaveReceived('error')->once();
        Notification::assertSentToTimes($superAdmin, DatabaseNotification::class, 1);
    }

    #[Test]
    public function rows_without_provider_identifiers_are_force_deleted_locally_without_a_provider_call(): void
    {
        $gym = Gym::factory()->create();
        $provider = $this->registerMetaProvider($gym->id);

        $template = $this->createDeletedTemplate(
            $gym->id,
            'local_only_deleted_row',
            now()->subDays(45),
            withMetaId: false,
        );

        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->never();

        $this->artisan('app:cleanup-whatsapp-templates')->assertSuccessful();

        $this->assertDatabaseMissing('whatsapp_templates', ['id' => $template->id]);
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
        bool $withMetaId = true,
    ): WhatsAppTemplate {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $gymId,
            'name' => $name,
            'status' => $status,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->meta_template_id = $withMetaId ? 'meta_' . $name : null;
        $template->twilio_template_sid = $twilioSid;
        $template->save();
        $template->delete();
        WhatsAppTemplate::withTrashed()->whereKey($template->id)->update(['deleted_at' => $deletedAt]);

        return WhatsAppTemplate::withTrashed()->findOrFail($template->id);
    }
}

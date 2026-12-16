<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\DTOs\WhatsAppTemplates\TemplateDeletionResult;
use App\Enums\DefaultRole;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\DeleteProviderTemplateJob;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class DeleteProviderTemplateJobTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $this->superAdmin = User::factory()->create();

        $role = Role::findOrCreate(DefaultRole::SUPER_ADMIN->value, 'web');
        $this->superAdmin->assignRole($role);
    }

    protected function tearDown(): void
    {
        WhatsAppProviderFactory::clearTestProviders();

        parent::tearDown();
    }

    #[Test]
    public function provider_deletion_success_keeps_the_soft_deleted_row_for_cooldown(): void
    {
        $template = $this->createTemplate();
        $template->delete();

        $provider = $this->registerProvider();
        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->once()
            ->with(Mockery::on(fn (WhatsAppTemplate $record): bool => $record->id === $template->id))
            ->andReturn(TemplateDeletionResult::success());

        (new DeleteProviderTemplateJob($template->id))->handle();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $this->assertNotNull(WhatsAppTemplate::withTrashed()->find($template->id));
    }

    #[Test]
    public function permanent_failures_stop_retrying_log_and_notify_admins_without_force_deleting(): void
    {
        $template = $this->createTemplate(['status' => WhatsAppTemplateStatusEnum::DISABLED]);
        $template->delete();

        $provider = $this->registerProvider();
        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->once()
            ->andReturn(TemplateDeletionResult::permanentFailure('Template is disabled and cannot be deleted.'));

        Log::spy();
        Notification::fake();

        (new DeleteProviderTemplateJob($template->id))->handle();
        (new DeleteProviderTemplateJob($template->id))->handle();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
        $stored = WhatsAppTemplate::withTrashed()->find($template->id);
        $this->assertNotNull($stored);
        $this->assertNotNull($stored->provider_deletion_permanent_failure_at);
        $this->assertSame('Template is disabled and cannot be deleted.', $stored->provider_deletion_failure_reason);
        Log::shouldHaveReceived('error')->once();
        Notification::assertSentTo(
            $this->superAdmin,
            DatabaseNotification::class,
            function (DatabaseNotification $notification): bool {
                $data = $notification->toArray();

                return str_contains((string) ($data['title'] ?? ''), 'deletion')
                    && str_contains((string) ($data['body'] ?? ''), 'permanently');
            }
        );
        Notification::assertSentToTimes($this->superAdmin, DatabaseNotification::class, 1);
    }

    #[Test]
    public function transient_failures_throw_for_bounded_queue_retries(): void
    {
        $template = $this->createTemplate();
        $template->delete();

        $provider = $this->registerProvider();
        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->once()
            ->andReturn(TemplateDeletionResult::transientFailure('Provider returned 503'));

        $job = new DeleteProviderTemplateJob($template->id);

        $this->assertSame(3, $job->tries);
        $this->assertGreaterThan(0, $job->backoff);

        try {
            $job->handle();
            $this->fail('Transient provider deletion failure should be thrown so the queue retries.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('503', $e->getMessage());
        }

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
    }

    #[Test]
    public function exhausted_transient_retries_log_and_notify_admins(): void
    {
        $template = $this->createTemplate();
        $template->delete();

        Log::spy();
        Notification::fake();

        $job = new DeleteProviderTemplateJob($template->id);
        $job->failed(new RuntimeException('Provider returned 503'));

        Log::shouldHaveReceived('error')->once();
        Notification::assertSentTo($this->superAdmin, DatabaseNotification::class);
        $this->assertSoftDeleted('whatsapp_templates', ['id' => $template->id]);
    }

    #[Test]
    public function default_blueprints_never_trigger_provider_deletion(): void
    {
        $blueprint = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => 'blueprint_job_443',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
            'is_active' => true,
        ]);
        $blueprint->delete();

        $provider = $this->registerProvider();
        /** @var Mockery\Expectation $expectation */
        $expectation = $provider->shouldReceive('deleteTemplate');
        $expectation->never();

        (new DeleteProviderTemplateJob($blueprint->id))->handle();

        $this->assertSoftDeleted('whatsapp_templates', ['id' => $blueprint->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTemplate(array $attributes = []): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create(array_merge([
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ], $attributes));
        $template->meta_template_id = 'meta_job_' . $template->id;
        $template->save();

        return $template;
    }

    private function registerProvider(): object
    {
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        return $provider;
    }
}

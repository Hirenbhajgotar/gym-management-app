<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Jobs\PushWhatsAppTemplateToGymJob;
use App\Models\Gym;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class PushWhatsAppTemplateToGymJobTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-16 10:00:00'));

        $this->gym = Gym::factory()->create();
        $owner = User::factory()->create(['is_active' => true]);
        $this->gym->users()->attach($owner->id, ['role' => 'gym_owner', 'active' => true]);
    }

    #[Test]
    public function pushing_a_blueprint_within_the_deletion_cooldown_is_blocked_with_the_available_after_date(): void
    {
        $blueprint = $this->createBlueprint('payment_reminders');
        $availableAfter = $this->createDeletedGymTemplate('payment_reminders', now()->subDays(5));

        Log::spy();

        (new PushWhatsAppTemplateToGymJob($blueprint->id))->handle();

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'payment_reminders',
            'deleted_at' => null,
        ]);
        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'PushWhatsAppTemplateToGymJob: Template name is within the 30-day deletion cooldown, skipping'
                && ($context['gym_id'] ?? null) === $this->gym->id
                && ($context['template_name'] ?? null) === 'payment_reminders'
                && ($context['available_after'] ?? null) === $availableAfter);
    }

    #[Test]
    public function pushing_a_blueprint_is_allowed_after_the_deletion_cooldown_expires(): void
    {
        $blueprint = $this->createBlueprint('payment_reminders');
        $this->createDeletedGymTemplate('payment_reminders', now()->subDays(31));

        (new PushWhatsAppTemplateToGymJob($blueprint->id))->handle();

        $live = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'payment_reminders')
            ->first();

        $this->assertNotNull($live);
        $this->assertSame(WhatsAppTemplateStatusEnum::DRAFT, $live->status);
        $this->assertTrue((bool) $live->is_active);
        $this->assertFalse((bool) $live->is_default);
    }

    #[Test]
    public function pushing_a_blueprint_copies_the_shared_media_reference(): void
    {
        Storage::fake('public', [
            'url' => 'https://cdn.example.test/storage',
            'visibility' => 'public',
        ]);

        $file = UploadedFile::fake()->image('pushed-header.jpg', 20, 20);
        Storage::disk('public')->put(
            'whatsapp-templates/pushed-header.jpg',
            (string) file_get_contents($file->getRealPath()),
        );

        $blueprint = $this->createBlueprint('media_blueprint');
        $blueprint->header_type = WhatsAppTemplateHeaderTypeEnum::IMAGE;
        $blueprint->media_path = 'whatsapp-templates/pushed-header.jpg';
        $blueprint->media_filename = 'pushed-header.jpg';
        $blueprint->media_mime = 'image/jpeg';
        $blueprint->media_size = Storage::disk('public')->size('whatsapp-templates/pushed-header.jpg');
        $blueprint->save();

        (new PushWhatsAppTemplateToGymJob($blueprint->id))->handle();

        $copy = WhatsAppTemplate::query()
            ->where('gym_id', $this->gym->id)
            ->where('name', 'media_blueprint')
            ->firstOrFail();

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $copy->header_type);
        $this->assertSame('whatsapp-templates/pushed-header.jpg', $copy->media_path);
        $this->assertSame('pushed-header.jpg', $copy->media_filename);
        $this->assertSame('image/jpeg', $copy->media_mime);
        $this->assertSame($blueprint->media_size, $copy->media_size);
        Storage::disk('public')->assertExists('whatsapp-templates/pushed-header.jpg');
    }

    private function createBlueprint(string $name): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => null,
            'name' => $name,
            'display_name' => ucwords(str_replace('_', ' ', $name)),
            'body' => 'Body for ' . $name,
            'category' => 'utility',
            'language' => 'en_US',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);
        $template->is_default = true;
        $template->save();

        return $template;
    }

    private function createDeletedGymTemplate(string $name, Carbon $deletedAt): string
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'name' => $name,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => false,
            'is_active' => true,
        ]);
        $template->delete();
        WhatsAppTemplate::withTrashed()->whereKey($template->id)->update(['deleted_at' => $deletedAt]);

        return $deletedAt->copy()->addDays(30)->toDateString();
    }
}

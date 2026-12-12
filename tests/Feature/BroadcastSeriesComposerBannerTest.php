<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\Broadcast;
use App\Filament\Admin\Resources\BroadcastSeriesResource;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Models\User;
use App\Models\WhatsAppMessageCredit;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;

#[CoversClass(Broadcast::class)]
final class BroadcastSeriesComposerBannerTest extends WhatsAppSetupTestCase
{
    private User $user;

    private Gym $gym;

    private WhatsAppTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();

        /** @var Gym $gym */
        $gym = Filament::getTenant();
        $this->gym = $gym;

        config(['services.twilio.use_sandbox' => false]);
        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        WhatsAppMessageCredit::query()->create([
            'gym_id' => $this->gym->id,
            'total_credits' => 100,
            'used_credits' => 0,
            'remaining_credits' => 100,
        ]);

        $this->template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'display_name' => 'Daily Reminder',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ]);
    }

    private function createTestPage(): Testable
    {
        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        return Livewire::test(Broadcast::class);
    }

    #[Test]
    public function it_shows_active_series_details_and_links_to_the_resource_in_a_new_tab(): void
    {
        BroadcastSeries::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'template_display_name' => 'Daily Reminder',
            'cadence' => BroadcastSeriesCadenceEnum::DAILY,
            'clock_times' => ['09:00'],
            'next_run_at' => now()->addDay(),
            'status' => BroadcastSeriesStatusEnum::ACTIVE,
        ]);

        $seriesUrl = BroadcastSeriesResource::getUrl('index', [], true, 'admin', $this->gym);

        $this->createTestPage()
            ->assertSee('Daily Reminder')
            ->assertSee('Daily')
            ->assertSeeText('9:00 AM')
            ->assertSeeHtml('href="' . $seriesUrl . '"')
            ->assertSeeHtml('target="_blank"');
    }

    #[Test]
    public function it_keeps_the_composer_draft_when_the_series_link_is_rendered(): void
    {
        BroadcastSeries::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => BroadcastSeriesStatusEnum::ACTIVE,
        ]);

        $page = $this->createTestPage();

        $page->fillForm([
            'template_id' => $this->template->id,
            'variables' => ['name' => '[member_name]'],
            'schedule_type' => 'later',
            'recurring_enabled' => true,
            'recurring_cadence' => BroadcastSeriesCadenceEnum::DAILY->value,
        ]);

        $page->assertSeeHtml('target="_blank"')
            ->assertSet('data.template_id', (string) $this->template->id)
            ->assertSet('data.variables.name', '[member_name]')
            ->assertSet('data.schedule_type', 'later')
            ->assertSet('data.recurring_enabled', true);
    }

    #[Test]
    public function it_hides_the_banner_when_the_tenant_has_no_active_series(): void
    {
        BroadcastSeries::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $this->template->id,
            'status' => BroadcastSeriesStatusEnum::PAUSED,
        ]);

        $this->createTestPage()
            ->assertDontSee('Manage broadcast series');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\Broadcast;
use App\Models\Gym;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\WhatsAppSetupTestCase;

#[CoversClass(Broadcast::class)]
final class WhatsAppBroadcastTemplatePreviewTest extends WhatsAppSetupTestCase
{
    protected User $user;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsGymOwner();

        $gym = Filament::getTenant();
        assert($gym instanceof Gym);
        $this->gym = $gym;

        Role::query()->firstOrCreate([
            'name' => DefaultRole::SUPER_ADMIN->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);
        $this->user->assignRole(DefaultRole::SUPER_ADMIN->value);

        config(['services.twilio.use_sandbox' => false]);

        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);
    }

    private function createTestPage(): Testable
    {
        $this->actingAs($this->user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        return Livewire::test(Broadcast::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createTemplate(array $attributes = []): WhatsAppTemplate
    {
        return WhatsAppTemplate::query()->create(array_merge([
            'gym_id' => $this->gym->id,
            'name' => 'summer_promo_' . fake()->unique()->numerify('###'),
            'display_name' => 'Summer Promo',
            'body' => 'Grab your summer offer today!',
            'category' => TemplateCategoryEnum::MARKETING,
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_active' => true,
        ], $attributes));
    }

    #[Test]
    public function it_renders_a_searchable_grid_of_approved_active_templates(): void
    {
        $this->createTemplate([
            'display_name' => 'Summer Promo',
            'body' => 'Grab your summer offer today!',
            'category' => TemplateCategoryEnum::MARKETING,
            'variable_placeholder' => [
                1 => ['source' => 'custom', 'placeholder' => 'Member Name', 'example' => 'Example Name'],
                2 => ['source' => 'custom', 'placeholder' => 'Promo Code', 'example' => 'EXAMPLE CODE'],
            ],
            'variable_count' => 2,
        ]);
        $this->createTemplate([
            'display_name' => 'Welcome Note',
            'body' => 'Welcome aboard!',
            'category' => TemplateCategoryEnum::UTILITY,
        ]);
        $this->createTemplate([
            'display_name' => 'Hidden Draft Offer',
            'body' => 'This template must not be selectable.',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        $this->createTestPage()
            ->assertSee('Search templates')
            ->assertSee('Summer Promo')
            ->assertSee('Grab your summer offer today!')
            ->assertSee('Marketing')
            ->assertSee('2 variables')
            ->assertSee('Welcome Note')
            ->assertSee('Utility')
            ->assertSee('No templates match your search')
            ->assertDontSee('Hidden Draft Offer');
    }

    #[Test]
    public function it_marks_the_selected_template_and_keeps_manage_templates_available(): void
    {
        $template = $this->createTemplate(['display_name' => 'Summer Promo']);

        $this->createTestPage()
            ->assertSee('Manage Templates')
            ->assertDontSeeHtml('>Selected</span>')
            ->fillForm(['template_id' => $template->id])
            ->assertSet('data.template_id', $template->id)
            ->assertSee('Selected')
            ->assertSee('Manage Templates');
    }

    #[Test]
    public function it_shows_a_helpful_preview_empty_state_before_selection(): void
    {
        $this->createTestPage()
            ->assertSee('Select a template to preview how it will look to your members.');
    }

    #[Test]
    public function selecting_a_template_card_updates_the_preview(): void
    {
        $template = $this->createTemplate([
            'display_name' => 'Renewal Reminder',
            'body' => 'Hello {{1}}, your code is {{2}}.',
            'variable_placeholder' => [
                1 => ['source' => 'custom', 'placeholder' => 'Member Name', 'example' => 'Example Name'],
                2 => ['source' => 'custom', 'placeholder' => 'Access Code', 'example' => 'EXAMPLE CODE'],
            ],
            'variable_count' => 2,
        ]);

        $this->createTestPage()
            ->call('selectTemplate', $template->id)
            ->assertSet('data.template_id', (string) $template->id)
            ->assertSee('Member Name')
            ->assertSee('Access Code')
            ->call('selectTemplate', 999999)
            ->assertSet('data.template_id', (string) $template->id);
    }

    #[Test]
    public function send_another_returns_to_a_clean_composer(): void
    {
        $template = $this->createTemplate([
            'display_name' => 'Summer Promo',
            'variable_placeholder' => [
                1 => ['source' => 'custom', 'placeholder' => 'Member Name', 'example' => 'Example Name'],
            ],
            'variable_count' => 1,
        ]);

        $this->createTestPage()
            ->fillForm([
                'template_id' => $template->id,
                'variables' => ['1' => 'Riya Kapoor'],
                'filters' => ['payment_status' => ['pending']],
            ])
            ->set('lastBroadcastId', 999999)
            ->set('targetCount', 4)
            ->set('filtersApplied', true)
            ->set('selectedMemberIds', [1, 2, 3, 4])
            ->set('excludedMemberIds', [2])
            ->call('sendAnother')
            ->assertSet('lastBroadcastId', null)
            ->assertSet('data.template_id', '')
            ->assertSet('data.variables', [])
            ->assertSet('data.filters.payment_status', [])
            ->assertSet('targetCount', 0)
            ->assertSet('filtersApplied', false)
            ->assertSet('selectedMemberIds', [])
            ->assertSet('excludedMemberIds', [])
            ->assertSet('selectedTemplate', [])
            ->assertSee('Select a template to preview how it will look to your members.');
    }

    #[Test]
    public function it_resolves_typed_variables_in_the_preview_with_a_validation_signal(): void
    {
        $template = $this->createTemplate([
            'display_name' => 'Renewal Reminder',
            'body' => 'Hello {{1}}, your code is {{2}}.',
            'variable_placeholder' => [
                1 => ['source' => 'custom', 'placeholder' => 'Member Name', 'example' => 'Example Name'],
                2 => ['source' => 'custom', 'placeholder' => 'Access Code', 'example' => 'EXAMPLE CODE'],
            ],
            'variable_count' => 2,
        ]);

        $page = $this->createTestPage()
            ->fillForm(['template_id' => $template->id])
            ->assertSee('Member Name')
            ->assertSee('Access Code')
            ->assertSee('Needs attention');

        $page->fillForm([
            'variables' => [
                '1' => 'Riya Kapoor',
                '2' => '4821',
            ],
        ])
            ->assertSet('data.variables.1', 'Riya Kapoor')
            ->assertSee('Hello Riya Kapoor, your code is 4821.')
            ->assertSee('Variables ready')
            ->assertDontSee('Needs attention');
    }
}

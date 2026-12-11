<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class FilamentScopedStyleTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private function partials(): array
    {
        return [
            'template-preview.blade.php' => (string) file_get_contents(resource_path('views/forms/components/template-preview.blade.php')),
            'template-picker.blade.php' => (string) file_get_contents(resource_path('views/forms/components/template-picker.blade.php')),
        ];
    }

    public function test_broadcast_preview_and_picker_keep_their_dark_palette_locally(): void
    {
        foreach ($this->partials() as $name => $source) {
            $this->assertStringContainsString('<style>', $source, "{$name} must declare scoped styles");
            $this->assertStringContainsString('.dark', $source, "{$name} must declare dark rules");
        }

        $preview = $this->partials()['template-preview.blade.php'];
        $this->assertStringContainsString('.wa-preview-surface', $preview);
        $this->assertStringContainsString('.wa-preview-bubble', $preview);

        $picker = $this->partials()['template-picker.blade.php'];
        $this->assertStringContainsString('.tpl-card-selected', $picker);
        $this->assertStringContainsString('.tpl-search:focus', $picker);
    }

    public function test_broadcast_template_picker_shows_a_scoped_loading_state(): void
    {
        $picker = (string) file_get_contents(resource_path('views/forms/components/template-picker.blade.php'));

        $this->assertStringContainsString('wire:loading', $picker);
        $this->assertStringContainsString('wire:target="selectTemplate(', $picker);
        $this->assertStringContainsString('tpl-card-busy', $picker);
        $this->assertStringContainsString('Applying template', $picker);
    }

    public function test_broadcast_rail_never_gets_an_inner_scrollbar(): void
    {
        $view = (string) file_get_contents(resource_path('views/filament/tenant/pages/whatsapp-broadcast.blade.php'));

        $this->assertStringNotContainsString('overflow-y', $view);
        $this->assertStringNotContainsString('::-webkit-scrollbar', $view);
        $this->assertStringContainsString('wa-broadcast-rail-sticky', $view);
        $this->assertStringContainsString('--wa-rail-top', $view);
        $this->assertStringContainsString('Math.min(80', $view);
        $this->assertStringContainsString('Livewire.hook', $view);
    }

    public function test_admin_panel_does_not_enable_the_global_app_theme(): void
    {
        $provider = (string) file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));

        $this->assertDoesNotMatchRegularExpression('/^\s*->viteTheme\(/m', $provider);
    }

    public function test_broadcast_partials_do_not_rely_on_css_that_filament_never_loads(): void
    {
        $banned = [
            'space-y-',
            'p-8',
            'bg-[#',
            'dark:bg-[#',
            'min-h-96',
            'backdrop-blur-xs',
            'sm:p-4.5',
        ];

        foreach ($this->partials() as $name => $source) {
            foreach ($banned as $token) {
                $this->assertStringNotContainsString($token, $source, "{$name} uses {$token}, which Filament does not load");
            }
        }
    }
}

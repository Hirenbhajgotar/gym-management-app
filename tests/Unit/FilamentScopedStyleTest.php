<?php

declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class FilamentScopedStyleTest extends TestCase
{
    /**
     * Every partial the scoped-style guardrails inspect: the two form
     * components with a local palette plus every Broadcast page partial.
     *
     * @return array<string, string>
     */
    private function partials(): array
    {
        return $this->sourceFiles([
            resource_path('views/forms/components/template-preview.blade.php'),
            resource_path('views/forms/components/template-picker.blade.php'),
            resource_path('views/filament/admin/resources/whatsapp-template-resource/message-preview.blade.php'),
            ...glob(resource_path('views/filament/tenant/pages/broadcast-*.blade.php')) ?: [],
        ]);
    }

    /**
     * Partials that ship their own scoped palette and must keep dark rules.
     *
     * @return array<string, string>
     */
    private function scopedPartials(): array
    {
        return $this->sourceFiles([
            resource_path('views/forms/components/template-preview.blade.php'),
            resource_path('views/forms/components/template-picker.blade.php'),
            resource_path('views/filament/admin/resources/whatsapp-template-resource/message-preview.blade.php'),
        ]);
    }

    /**
     * The Broadcast series partials, discovered by filename so a new series
     * partial joins the palette guardrail without editing the test.
     *
     * @return array<string, string>
     */
    private function seriesPartials(): array
    {
        return $this->sourceFiles(
            glob(resource_path('views/filament/tenant/pages/broadcast-series-*.blade.php')) ?: [],
        );
    }

    /**
     * Series partials that declare their own scoped palette.
     *
     * @return array<string, string>
     */
    private function scopedSeriesPartials(): array
    {
        return array_filter(
            $this->seriesPartials(),
            static fn (string $source): bool => str_contains($source, '<style>'),
        );
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<string, string>
     */
    private function sourceFiles(array $paths): array
    {
        $sources = [];

        foreach ($paths as $path) {
            $sources[basename($path)] = (string) file_get_contents($path);
        }

        return $sources;
    }

    public function test_every_broadcast_partial_is_inspected_by_the_guardrail(): void
    {
        $files = glob(resource_path('views/filament/tenant/pages/broadcast-*.blade.php')) ?: [];
        $partials = $this->partials();

        $this->assertNotEmpty($files);

        foreach ($files as $path) {
            $this->assertArrayHasKey(basename($path), $partials);
        }
    }

    public function test_every_filament_page_view_has_a_single_livewire_root(): void
    {
        $directory = resource_path('views/filament');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );
        $pages = [];

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (preg_match('/<x-filament-panels::page(?:\.[a-z-]+)?\b/', $source) !== 1) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
            $pages[$relative] = $source;
        }

        $this->assertNotEmpty($pages, 'The page-root guardrail must inspect at least one Filament page view.');

        foreach ($pages as $name => $source) {
            $normalized = trim((string) preg_replace('/\{\{--.*?--\}\}/s', '', $source));

            $this->assertMatchesRegularExpression(
                '/^<x-filament-panels::page(?:\.[a-z-]+)?(?:\s[^>]*)?>/s',
                $normalized,
                "{$name} must open with <x-filament-panels::page> as its single Livewire root; a top-level <style> before it renders header actions outside Livewire.",
            );
            $this->assertSame(
                1,
                preg_match_all('/<x-filament-panels::page(?:\.[a-z-]+)?(?:\s[^>]*)?>/', $normalized),
                "{$name} must declare exactly one Filament page root element.",
            );
            $this->assertMatchesRegularExpression(
                '/<\/x-filament-panels::page(?:\.[a-z-]+)?>\z/',
                $normalized,
                "{$name} must keep scoped <style> blocks and content inside the Filament page root and close it last.",
            );
        }
    }

    public function test_broadcast_preview_and_picker_keep_their_dark_palette_locally(): void
    {
        foreach ($this->scopedPartials() as $name => $source) {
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

    public function test_whatsapp_template_form_preview_uses_scoped_styles_and_shared_rendering(): void
    {
        $preview = $this->partials()['message-preview.blade.php'];

        foreach ([
            '.wa-tpl-preview-surface',
            '.wa-tpl-preview-bubble',
            '.wa-tpl-preview-header-text',
            '.wa-tpl-preview-media-badge',
            '.wa-tpl-preview-media-img',
            '.wa-tpl-preview-footer',
        ] as $selector) {
            $this->assertStringContainsString($selector, $preview, "message-preview must style {$selector}");
        }

        foreach ([
            '.dark .wa-tpl-preview-surface',
            '.dark .wa-tpl-preview-header-text',
            '.dark .wa-tpl-preview-media-badge',
            '.dark .wa-tpl-preview-footer',
        ] as $darkSelector) {
            $this->assertStringContainsString($darkSelector, $preview, "message-preview must keep {$darkSelector}");
        }

        $this->assertStringContainsString('@once', $preview);
        $this->assertStringNotContainsString('nl2br', $preview);
        $this->assertStringNotContainsString('e($', $preview);
        $this->assertStringContainsString('wa-tpl-preview-media-img', $preview);
        $this->assertStringContainsString('wa-tpl-preview-footer', $preview);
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

    public function test_broadcast_series_partials_use_the_panel_primary_palette(): void
    {
        $partials = $this->scopedSeriesPartials();

        $this->assertNotEmpty($partials, 'The series palette guardrail must inspect at least one scoped partial.');

        foreach ($partials as $name => $source) {
            $this->assertStringContainsString(
                'var(--primary-',
                $source,
                "{$name} must draw its accent from the panel primary palette.",
            );

            $this->assertMatchesRegularExpression(
                '/\.dark\s+\.wa-series-/',
                $source,
                "{$name} must scope its dark-mode rules to its own classes.",
            );

            foreach (['#0f766e', '#0d9488', '#115e59', '#2dd4bf', '#5eead4'] as $teal) {
                $this->assertStringNotContainsString(
                    $teal,
                    $source,
                    "{$name} still hardcodes the teal accent {$teal}; use a panel token instead.",
                );
            }
        }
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

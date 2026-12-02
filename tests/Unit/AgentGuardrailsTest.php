<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AgentGuardrailsTest extends TestCase
{
    #[Test]
    public function livewire_action_download_guardrail_passes_on_current_surfaces(): void
    {
        $script = base_path('scripts/check-livewire-action-downloads.php');

        $result = Process::run(
            PHP_BINARY . ' ' . escapeshellarg($script)
            . ' ' . escapeshellarg(base_path('app/Filament'))
            . ' ' . escapeshellarg(base_path('app/Traits'))
            . ' ' . escapeshellarg(base_path('app/Livewire'))
            . ' ' . escapeshellarg(base_path('resources/views/livewire'))
        );

        $this->assertSame(0, $result->exitCode(), $result->output());
    }

    #[Test]
    public function deploy_script_refreshes_the_route_cache(): void
    {
        $deploy = (string) file_get_contents(base_path('.scripts/deploy.sh'));

        $this->assertStringContainsString('php artisan route:clear', $deploy);
        $this->assertStringContainsString('php artisan route:cache', $deploy);
    }

    #[Test]
    public function route_cache_uses_fully_qualified_export_controller_actions(): void
    {
        \Illuminate\Support\Facades\Artisan::call('route:cache');

        try {
            $cacheFiles = glob(base_path('bootstrap/cache/routes-*.php')) ?: [];
            $this->assertNotSame([], $cacheFiles);

            $cached = (string) file_get_contents($cacheFiles[0]);
            $this->assertStringContainsString(
                'App\\\\Http\\\\Controllers\\\\ReportExportDownloadController@__invoke',
                $cached
            );
            $this->assertStringNotContainsString("'uses' => 'ReportExportDownloadController@", $cached);
        } finally {
            \Illuminate\Support\Facades\Artisan::call('route:clear');
        }
    }

    #[Test]
    public function agents_guide_points_to_permissions_navigation_doc(): void
    {
        $agents = (string) file_get_contents(base_path('AGENTS.md'));

        $this->assertStringContainsString('docs/agents/permissions.md', $agents);
        $this->assertFileExists(base_path('docs/agents/permissions.md'));
    }

    #[Test]
    public function livewire_action_download_guardrail_fails_on_binary_response_inside_an_action(): void
    {
        $fixture = tempnam(sys_get_temp_dir(), 'guardrail') . '.php';
        file_put_contents($fixture, <<<'PHP'
<?php
return Action::make('export')
    ->action(fn () => response()->streamDownload(fn () => 'binary', 'report.pdf'));
PHP);

        try {
            $script = base_path('scripts/check-livewire-action-downloads.php');
            $result = Process::run(PHP_BINARY . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($fixture));

            $this->assertSame(1, $result->exitCode(), $result->output());
        } finally {
            @unlink($fixture);
        }
    }
}

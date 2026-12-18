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
    public function agents_guide_points_to_the_laravel_boost_rules_instead_of_duplicating_them(): void
    {
        $agents = (string) file_get_contents(base_path('AGENTS.md'));
        $rulePath = base_path('.cursor/rules/laravel-boost.mdc');

        $this->assertStringContainsString('.cursor/rules/laravel-boost.mdc', $agents);
        $this->assertFileExists($rulePath);

        $rule = (string) file_get_contents($rulePath);

        $this->assertStringStartsWith("---\nalwaysApply: true\n---\n", str_replace("\r\n", "\n", $rule));
        $this->assertStringContainsString('<laravel-boost-guidelines>', $rule);
        $this->assertStringContainsString('</laravel-boost-guidelines>', $rule);
        $this->assertStringNotContainsString(
            '<laravel-boost-guidelines>',
            $agents,
            'AGENTS.md must point at the Laravel Boost rules instead of embedding a duplicate block.',
        );
    }

    #[Test]
    public function phpstan_import_guardrail_covers_enums_in_composer_and_ci(): void
    {
        $composer = json_decode(
            (string) file_get_contents(base_path('composer.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $workflow = (string) file_get_contents(base_path('.github/workflows/lint.yml'));

        $importsCommand = (string) ($composer['scripts']['phpstan:imports'][0] ?? '');

        $this->assertStringContainsString('app/Enums', $importsCommand);
        $this->assertMatchesRegularExpression(
            '/Run PHPStan \(import\/class guardrail\).*?app\/Enums/s',
            $workflow
        );
    }

    #[Test]
    public function graphify_query_and_update_are_wired_into_the_agent_workflow(): void
    {
        $agents = (string) file_get_contents(base_path('AGENTS.md'));
        $hook = (string) file_get_contents(base_path('scripts/pre-commit'));

        $this->assertStringContainsString('graphify query', $agents);
        $this->assertStringContainsString('graphify update .', $agents);
        $this->assertStringContainsString('graphify update .', $hook);
        $this->assertStringContainsString('--git-common-dir', $hook);
    }

    #[Test]
    public function source_inspection_guardrail_passes_on_the_current_tests(): void
    {
        $script = base_path('scripts/check-source-inspection-tests.php');

        $result = Process::run(PHP_BINARY . ' ' . escapeshellarg($script));

        $this->assertSame(0, $result->exitCode(), $result->output() . $result->errorOutput());
    }

    #[Test]
    public function source_inspection_guardrail_fails_on_a_test_that_reads_source_files(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'source-inspection-' . uniqid();
        mkdir($directory);

        $fixture = $directory . DIRECTORY_SEPARATOR . 'ReadsSourceTest.php';

        // Built from fragments so this test file does not itself trip the scan
        // for the two markers it asserts on.
        $reflectionMarker = 'new Reflection' . 'Class(App\Example::class))->getFile' . 'Name();';
        file_put_contents(
            $fixture,
            "<?php\n\$path = ({$reflectionMarker}\n\$source = file_get_contents(\$path);\n"
        );

        try {
            $script = base_path('scripts/check-source-inspection-tests.php');
            $result = Process::run(PHP_BINARY . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($directory));

            $this->assertSame(1, $result->exitCode(), $result->output());
            $this->assertStringContainsString('ReadsSourceTest.php', $result->errorOutput());
        } finally {
            @unlink($fixture);
            @rmdir($directory);
        }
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

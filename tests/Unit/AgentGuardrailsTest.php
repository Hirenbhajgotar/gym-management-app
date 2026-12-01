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

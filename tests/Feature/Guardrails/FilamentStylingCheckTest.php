<?php

declare(strict_types=1);

namespace Tests\Feature\Guardrails;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FilamentStylingCheckTest extends TestCase
{
    private const LEGACY_SOURCE = <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Filament\Fixtures;

final class Fixture
{
    public function html(): string
    {
        return '<div class="space-y-1">legacy</div>';
    }
}
PHP;

    /**
     * @param  array<int, string>  $arguments
     * @return array{0: string, 1: int}
     */
    private function runChecker(array $arguments): array
    {
        $result = Process::run(array_merge(
            [PHP_BINARY, base_path('scripts/check-filament-styling.php')],
            $arguments,
        ));

        return [trim($result->output() . "\n" . $result->errorOutput()), $result->exitCode()];
    }

    /**
     * @param  array<int, string>  $arguments
     */
    private function runGit(string $directory, array $arguments): string
    {
        $result = Process::run(array_merge(['git', '-C', $directory], $arguments));

        $this->assertSame(0, $result->exitCode(), $result->errorOutput());

        return trim($result->output());
    }

    private function makeRepository(): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'filament-styling-repo-' . uniqid();
        $this->assertTrue(mkdir($directory, 0777, true));

        $this->runGit($directory, ['init', '--quiet']);

        return $directory;
    }

    private function writeFixture(string $directory, string $contents, string $relative = 'app/Filament/Fixtures/Fixture.php'): void
    {
        $path = $directory . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $contents);
    }

    private function commitAll(string $directory, string $message): void
    {
        $this->runGit($directory, ['add', '-A']);
        $this->runGit($directory, [
            '-c', 'user.name=Filament Styling Test',
            '-c', 'user.email=filament-styling-test@example.test',
            '-c', 'commit.gpgsign=false',
            'commit', '--quiet', '--message', $message,
        ]);
    }

    #[Test]
    public function it_rejects_a_banned_utility_in_an_explicit_path(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'filament-styling-check-' . uniqid();

        try {
            $this->writeFixture($directory, self::LEGACY_SOURCE);

            [$output, $exitCode] = $this->runChecker([$directory]);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('Filament styling violation', $output);
            $this->assertStringContainsString('Fixture.php', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_accepts_a_utility_present_in_the_panel_stylesheet(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'filament-styling-check-' . uniqid();

        try {
            $this->writeFixture($directory, str_replace('space-y-1', 'gap-2', self::LEGACY_SOURCE));

            [$output, $exitCode] = $this->runChecker([$directory]);

            $this->assertSame(0, $exitCode, $output);
            $this->assertStringContainsString('No banned Filament utilities found', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_tolerates_a_legacy_banned_utility_on_an_unchanged_line(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeFixture($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $this->writeFixture($directory, self::LEGACY_SOURCE . "\n// a clean change\n");

            [$output, $exitCode] = $this->runChecker(['--root=' . $directory]);

            $this->assertSame(0, $exitCode, $output);
            $this->assertStringContainsString('No banned Filament utilities found', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_rejects_a_banned_utility_on_an_added_line(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeFixture($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $this->writeFixture($directory, self::LEGACY_SOURCE . "\n" . '        // <div class="p-8">new</div>' . "\n");

            [$output, $exitCode] = $this->runChecker(['--root=' . $directory]);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('p-8', $output);
            $this->assertStringContainsString('Fixture.php', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_rejects_a_non_numeric_space_y_suffix(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'filament-styling-check-' . uniqid();

        try {
            $this->writeFixture($directory, str_replace('space-y-1', 'space-y-px', self::LEGACY_SOURCE));

            [$output, $exitCode] = $this->runChecker([$directory]);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('space-y-px', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_checks_the_staged_snapshot_in_staged_mode(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeFixture($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $this->writeFixture($directory, self::LEGACY_SOURCE . "\n" . '        // <div class="p-8">staged</div>' . "\n");
            $this->runGit($directory, ['add', 'app/Filament/Fixtures/Fixture.php']);
            $this->writeFixture($directory, self::LEGACY_SOURCE);

            [$stagedOutput, $stagedExitCode] = $this->runChecker(['--root=' . $directory, '--staged']);
            $this->assertSame(1, $stagedExitCode, $stagedOutput);
            $this->assertStringContainsString('p-8', $stagedOutput);

            [$workingTreeOutput, $workingTreeExitCode] = $this->runChecker(['--root=' . $directory]);
            $this->assertSame(0, $workingTreeExitCode, $workingTreeOutput);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_checks_commits_changed_since_a_base_ref(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeFixture($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $base = $this->runGit($directory, ['rev-parse', 'HEAD']);

            $this->writeFixture($directory, self::LEGACY_SOURCE . "\n" . '        // <div class="p-8">later</div>' . "\n");
            $this->commitAll($directory, 'banned utility');

            [$output, $exitCode] = $this->runChecker(['--root=' . $directory, '--base=' . $base]);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('p-8', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}

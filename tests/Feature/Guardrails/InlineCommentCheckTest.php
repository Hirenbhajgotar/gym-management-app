<?php

declare(strict_types=1);

namespace Tests\Feature\Guardrails;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InlineCommentCheckTest extends TestCase
{
    private const LEGACY_SOURCE = "<?php\n\ndeclare(strict_types=1);\n\n// legacy inline comment\nfunction legacy(): int\n{\n    return 1;\n}\n";

    private const CLEAN_ADDITION = "function added(): int\n{\n    return 2;\n}\n";

    /**
     * @param  array<int, string>  $arguments
     * @return array{0: string, 1: int}
     */
    private function runChecker(array $arguments): array
    {
        $result = Process::run(array_merge(
            [PHP_BINARY, base_path('scripts/check-inline-comments.php')],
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
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inline-comment-repo-' . uniqid();
        $this->assertTrue(mkdir($directory, 0777, true));

        $this->runGit($directory, ['init', '--quiet']);

        return $directory;
    }

    private function writeSource(string $directory, string $contents, string $relative = 'app/Legacy.php'): void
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
            '-c', 'user.name=Inline Comment Test',
            '-c', 'user.email=inline-comment-test@example.test',
            '-c', 'commit.gpgsign=false',
            'commit', '--quiet', '--message', $message,
        ]);
    }

    private function makeFixture(string $directory, string $contents): string
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = $directory . DIRECTORY_SEPARATOR . 'Fixture.php';
        file_put_contents($path, "<?php\n\ndeclare(strict_types=1);\n\n" . $contents);

        return $path;
    }

    #[Test]
    public function it_rejects_an_inline_comment_inside_php_code(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inline-comment-check-' . uniqid();
        $path = $this->makeFixture($directory, "// explanation\na();\n");

        try {
            [$output, $exitCode] = $this->runChecker([$directory]);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('Inline comment found', $output);
            $this->assertStringContainsString(basename($path), $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_accepts_a_phpdoc_block_and_a_url_string(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inline-comment-check-' . uniqid();
        $this->makeFixture($directory, "/** Documented. */\n\$url = 'https://example.test';\n");

        try {
            [$output, $exitCode] = $this->runChecker([$directory]);

            $this->assertSame(0, $exitCode, $output);
            $this->assertStringContainsString('No inline comments found', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_tolerates_a_legacy_inline_comment_on_an_unchanged_line(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeSource($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $this->writeSource($directory, self::LEGACY_SOURCE . self::CLEAN_ADDITION);

            [$output, $exitCode] = $this->runChecker(['--root=' . $directory]);

            $this->assertSame(0, $exitCode, $output);
            $this->assertStringContainsString('No inline comments found', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_rejects_a_new_inline_comment_on_an_added_line(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeSource($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $this->writeSource($directory, self::LEGACY_SOURCE . "// new inline comment\n");

            [$output, $exitCode] = $this->runChecker(['--root=' . $directory]);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('Inline comment found', $output);
            $this->assertStringContainsString('app/Legacy.php:10', $output);
            $this->assertStringNotContainsString('app/Legacy.php:5', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_checks_the_staged_snapshot_in_staged_mode(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeSource($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $this->writeSource($directory, self::LEGACY_SOURCE . "// staged inline comment\n");
            $this->runGit($directory, ['add', 'app/Legacy.php']);
            $this->writeSource($directory, self::LEGACY_SOURCE);

            [$stagedOutput, $stagedExitCode] = $this->runChecker(['--root=' . $directory, '--staged']);
            $this->assertSame(1, $stagedExitCode, $stagedOutput);
            $this->assertStringContainsString('app/Legacy.php:10', $stagedOutput);

            [$workingTreeOutput, $workingTreeExitCode] = $this->runChecker(['--root=' . $directory]);
            $this->assertSame(0, $workingTreeExitCode, $workingTreeOutput);
            $this->assertStringContainsString('No changed app PHP files', $workingTreeOutput);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function it_checks_commits_changed_since_a_base_ref(): void
    {
        $directory = $this->makeRepository();

        try {
            $this->writeSource($directory, self::LEGACY_SOURCE);
            $this->commitAll($directory, 'base');
            $base = $this->runGit($directory, ['rev-parse', 'HEAD']);

            $this->writeSource($directory, self::LEGACY_SOURCE . self::CLEAN_ADDITION);
            $this->commitAll($directory, 'clean change');

            [$cleanOutput, $cleanExitCode] = $this->runChecker(['--root=' . $directory, '--base=' . $base]);
            $this->assertSame(0, $cleanExitCode, $cleanOutput);

            $this->writeSource($directory, self::LEGACY_SOURCE . self::CLEAN_ADDITION . "// later inline comment\n");
            $this->commitAll($directory, 'inline comment');

            [$output, $exitCode] = $this->runChecker(['--root=' . $directory, '--base=' . $base]);
            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('app/Legacy.php:14', $output);
            $this->assertStringNotContainsString('app/Legacy.php:5', $output);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}

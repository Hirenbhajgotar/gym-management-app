<?php

declare(strict_types=1);

namespace Tests\Feature\Guardrails;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InlineCommentCheckTest extends TestCase
{
    private function runChecker(string $fixtureDirectory): array
    {
        $command = sprintf(
            '%s %s %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(base_path('scripts/check-inline-comments.php')),
            escapeshellarg($fixtureDirectory),
        );

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        return [implode("\n", $output), $exitCode];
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
            [$output, $exitCode] = $this->runChecker($directory);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('Inline comment found', $output);
            $this->assertStringContainsString(basename($path), $output);
        } finally {
            @unlink($path);
            @rmdir($directory);
        }
    }

    #[Test]
    public function it_accepts_a_phpdoc_block_and_a_url_string(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inline-comment-check-' . uniqid();
        $path = $this->makeFixture($directory, "/** Documented. */\n\$url = 'https://example.test';\n");

        try {
            [$output, $exitCode] = $this->runChecker($directory);

            $this->assertSame(0, $exitCode, $output);
            $this->assertStringContainsString('No inline comments found', $output);
        } finally {
            @unlink($path);
            @rmdir($directory);
        }
    }
}

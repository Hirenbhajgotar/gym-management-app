<?php

declare(strict_types=1);

namespace Tests\Feature\Guardrails;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SoftDeleteScopeCheckTest extends TestCase
{
    /**
     * @return array{0: string, 1: int}
     */
    private function runChecker(string ...$arguments): array
    {
        $result = Process::run(array_merge(
            [PHP_BINARY, base_path('scripts/check-soft-delete-scope.php')],
            $arguments,
        ));

        return [trim($result->output() . "\n" . $result->errorOutput()), $result->exitCode()];
    }

    private function makeFixture(string $contents): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'soft-delete-scope-' . uniqid();
        mkdir($directory, 0777, true);

        $path = $directory . DIRECTORY_SEPARATOR . 'Fixture.php';
        file_put_contents($path, "<?php\n\ndeclare(strict_types=1);\n\n" . $contents);

        return $path;
    }

    #[Test]
    public function it_passes_on_the_current_app(): void
    {
        [$output, $exitCode] = $this->runChecker(base_path('app'));

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('No unqualified withoutGlobalScopes() calls found', $output);
    }

    #[Test]
    public function it_rejects_without_global_scopes_without_arguments(): void
    {
        $path = $this->makeFixture("\$query->withoutGlobalScopes()->get();\n");

        try {
            [$output, $exitCode] = $this->runChecker($path);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('Unqualified withoutGlobalScopes() call found', $output);
            $this->assertStringContainsString('Fixture.php:5', $output);
        } finally {
            File::deleteDirectory(dirname($path));
        }
    }

    #[Test]
    public function it_rejects_without_global_scopes_with_a_null_or_comment_only_argument(): void
    {
        $path = $this->makeFixture(
            "\$query->withoutGlobalScopes(null);\n"
            . "\$query->withoutGlobalScopes(/* every scope */);\n"
        );

        try {
            [$output, $exitCode] = $this->runChecker($path);

            $this->assertSame(1, $exitCode, $output);
            $this->assertStringContainsString('Fixture.php:5', $output);
            $this->assertStringContainsString('Fixture.php:6', $output);
        } finally {
            File::deleteDirectory(dirname($path));
        }
    }

    #[Test]
    public function it_accepts_retaining_soft_deletes_or_naming_explicit_scopes(): void
    {
        $path = $this->makeFixture(
            "use Illuminate\\Database\\Eloquent\\SoftDeletingScope;\n"
            . "\$query->withoutGlobalScopesExcept([SoftDeletingScope::class])->get();\n"
            . "\$query->withoutGlobalScopes([TenantScope::class])->get();\n"
        );

        try {
            [$output, $exitCode] = $this->runChecker($path);

            $this->assertSame(0, $exitCode, $output);
            $this->assertStringContainsString('No unqualified withoutGlobalScopes() calls found', $output);
        } finally {
            File::deleteDirectory(dirname($path));
        }
    }
}

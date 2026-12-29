<?php

declare(strict_types=1);

namespace Tests\Feature\Guardrails;

use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class StrictModelAttributesTest extends TestCase
{
    private const BAD_FIXTURE = <<<'PHP'
<?php

$template = WhatsAppTemplate::query()->create([
    'gym_id' => 1,
    'name' => 'payment_reminder',
    'meta_template_id' => '1234567890',
]);
PHP;

    private const CLEAN_FIXTURE = <<<'PHP'
<?php

$template = WhatsAppTemplate::query()->create([
    'gym_id' => 1,
    'name' => 'payment_reminder',
]);
$template->meta_template_id = '1234567890';
$template->save();
PHP;

    #[Test]
    public function it_rejects_non_fillable_attributes_in_create_fixtures(): void
    {
        $path = $this->writeTempFixture(self::BAD_FIXTURE);

        try {
            $result = $this->runChecker([$path]);

            $this->assertSame(1, $result[1]);
            $this->assertStringContainsString('non-fillable attribute "meta_template_id"', $result[0]);
            $this->assertStringContainsString('App\\Models\\WhatsAppTemplate::create()', $result[0]);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_accepts_explicit_assignment_for_non_fillable_attributes(): void
    {
        $path = $this->writeTempFixture(self::CLEAN_FIXTURE);

        try {
            $result = $this->runChecker([$path]);

            $this->assertSame(0, $result[1]);
            $this->assertStringContainsString('No non-fillable test fixtures found.', $result[0]);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_checks_only_added_lines_in_diff_scoped_mode(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fillable-guard-' . uniqid();
        mkdir($directory . DIRECTORY_SEPARATOR . 'tests', 0777, true);

        try {
            $file = $directory . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'ExampleTest.php';
            file_put_contents($file, self::BAD_FIXTURE);
            $this->runGit($directory, ['init', '--quiet']);
            $this->runGit($directory, ['add', '-A']);
            $this->runGit($directory, [
                '-c', 'user.name=Fillable Guard Test',
                '-c', 'user.email=fillable-guard@example.test',
                '-c', 'commit.gpgsign=false',
                'commit', '--quiet', '--message', 'legacy fixture',
            ]);

            $this->assertSame(0, $this->runChecker(['--base=HEAD', '--root=' . $directory])[1]);

            file_put_contents($file, self::BAD_FIXTURE . "\n" . self::BAD_FIXTURE);
            $result = $this->runChecker(['--base=HEAD', '--root=' . $directory]);

            $this->assertSame(1, $result[1]);
            $this->assertStringContainsString('non-fillable attribute "meta_template_id"', $result[0]);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /**
     * @param  array<int, string>  $arguments
     * @return array{0: string, 1: int}
     */
    private function runChecker(array $arguments): array
    {
        $result = Process::run(array_merge(
            [PHP_BINARY, base_path('scripts/check-test-fillable.php')],
            $arguments,
        ));

        return [trim($result->output() . "\n" . $result->errorOutput()), $result->exitCode()];
    }

    /**
     * @param  array<int, string>  $arguments
     */
    private function runGit(string $directory, array $arguments): void
    {
        $result = Process::run(array_merge(['git', '-C', $directory], $arguments));
        $this->assertSame(0, $result->exitCode(), $result->errorOutput());
    }

    private function writeTempFixture(string $contents): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fillable-fixture-' . uniqid() . '.php';
        file_put_contents($path, $contents);

        return $path;
    }

    private function removeDirectory(string $directory): void
    {
        $items = scandir($directory);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}

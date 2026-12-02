<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Behaviour of the production deploy script when a later step fails.
 *
 * The deploy script is bash, so the seam is the command sequence it executes.
 * Stub binaries record every call and simulate `npm run build` being OOM-killed
 * (exit 137) on the server.
 */
final class DeployScriptTest extends TestCase
{
    private string $workspace;

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->bashIsAvailable()) {
            $this->markTestSkipped('bash is required to exercise the deploy script.');
        }

        $this->workspace = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gym-deploy-' . bin2hex(random_bytes(6));
        $this->logFile = $this->workspace . DIRECTORY_SEPARATOR . 'commands.log';

        mkdir($this->workspace . DIRECTORY_SEPARATOR . 'bin', 0777, true);
        mkdir($this->workspace . DIRECTORY_SEPARATOR . 'app', 0777, true);
        file_put_contents($this->logFile, '');

        $this->installStub('php', 'echo "php $*" >> "$DEPLOY_TEST_LOG"');
        $this->installStub('composer', 'echo "composer $*" >> "$DEPLOY_TEST_LOG"');
        $this->installStub('git', 'echo "git $*" >> "$DEPLOY_TEST_LOG"');
        $this->installStub('sudo', 'echo "sudo $*" >> "$DEPLOY_TEST_LOG"');
        $this->installStub('npm', <<<'BASH'
            echo "npm $*" >> "$DEPLOY_TEST_LOG"

            if [ "$1" = "run" ] && [ "$2" = "build" ]; then
                exit 137
            fi
            BASH);
    }

    protected function tearDown(): void
    {
        if (isset($this->workspace)) {
            $this->deleteDirectory($this->workspace);
        }

        parent::tearDown();
    }

    #[Test]
    public function a_failed_build_clears_the_filament_component_cache_first_and_brings_the_app_back_up(): void
    {
        $projectRoot = dirname(__DIR__, 3);
        $deployScript = $projectRoot . DIRECTORY_SEPARATOR . '.scripts' . DIRECTORY_SEPARATOR . 'deploy.sh';
        $runner = $this->workspace . DIRECTORY_SEPARATOR . 'run-deploy.sh';

        file_put_contents($runner, <<<'BASH'
            #!/usr/bin/env bash
            export DEPLOY_TEST_LOG="$1"
            export PATH="$2:$PATH"
            cd "$3" || exit 1
            bash "$4"
            BASH);

        $process = proc_open(
            ['bash', $runner, $this->logFile, $this->workspace . DIRECTORY_SEPARATOR . 'bin', $this->workspace . DIRECTORY_SEPARATOR . 'app', $deployScript],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->workspace,
        );

        $this->assertIsResource($process, 'Unable to start the deploy script.');

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        $commands = array_values(array_filter(array_map('trim', explode("\n", (string) file_get_contents($this->logFile)))));
        $log = implode("\n", $commands);

        $clearCacheAt = $this->firstIndex($commands, static fn (string $command): bool => str_contains($command, 'filament:optimize-clear')
            || str_contains($command, 'filament:clear-cached-components'));
        $buildAt = $this->firstIndex($commands, static fn (string $command): bool => $command === 'npm run build');
        $upAt = $this->lastIndex($commands, static fn (string $command): bool => $command === 'php artisan up');

        $this->assertNotSame(0, $exitCode, "Deploy must fail when the build fails.\nOutput:\n{$output}\nLog:\n{$log}");
        $this->assertNotNull($clearCacheAt, "Deploy must clear the Filament component cache.\nLog:\n{$log}");
        $this->assertNotNull($buildAt, "Deploy must run the asset build.\nLog:\n{$log}");
        $this->assertLessThan(
            $buildAt,
            $clearCacheAt,
            "The Filament component cache must be cleared before any step that can fail.\nLog:\n{$log}",
        );
        $this->assertNotNull(
            $upAt,
            "Deploy must bring the application out of maintenance mode after a failed step.\nLog:\n{$log}",
        );
        $this->assertGreaterThan($buildAt, $upAt, "The application must be brought back up after the failed build.\nLog:\n{$log}");
    }

    /**
     * @param  array<int, string>  $commands
     * @param  callable(string): bool  $matches
     */
    private function firstIndex(array $commands, callable $matches): ?int
    {
        foreach ($commands as $index => $command) {
            if ($matches($command)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $commands
     * @param  callable(string): bool  $matches
     */
    private function lastIndex(array $commands, callable $matches): ?int
    {
        $found = null;

        foreach ($commands as $index => $command) {
            if ($matches($command)) {
                $found = $index;
            }
        }

        return $found;
    }

    private function installStub(string $name, string $body): void
    {
        $path = $this->workspace . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $name;

        file_put_contents($path, "#!/usr/bin/env bash\n{$body}\nexit 0\n");
        @chmod($path, 0777);
    }

    private function bashIsAvailable(): bool
    {
        $process = @proc_open(
            ['bash', '-c', 'exit 0'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        if (! is_resource($process)) {
            return false;
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process) === 0;
    }

    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            $item->isDir() && ! $item->isLink()
                ? @rmdir($item->getPathname())
                : @unlink($item->getPathname());
        }

        @rmdir($directory);
    }
}

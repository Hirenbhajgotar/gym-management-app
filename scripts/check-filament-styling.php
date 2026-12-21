<?php

declare(strict_types=1);

/**
 * Reject Tailwind utilities that Filament's compiled stylesheet does not ship.
 *
 * `docs/codebase/FILAMENT_STYLING.md` lists utilities such as `space-y-*`,
 * `p-8`, `min-h-96`, `backdrop-blur-xs` and arbitrary colour values as absent
 * from the panel CSS: they render silently without spacing or colour. This is
 * mechanical, so a deterministic check owns it instead of a reviewer.
 *
 * With no path arguments the check is diff-scoped: it inspects only added
 * lines under `app/Filament` and `resources/views/filament`, so legacy debt in
 * a touched file does not block unrelated work. Pass `--staged` to check the
 * index (pre-commit hook) or `--base=<ref>` for a branch comparison (CI).
 * Explicit file or directory arguments inspect whole files.
 *
 * Usage:
 *   php scripts/check-filament-styling.php [--staged] [--base=<ref>] [--root=<dir>]
 *   php scripts/check-filament-styling.php <path>...
 */

require_once __DIR__ . '/support/cli-runner.php';

/**
 * @return array<int, string>
 */
function bannedUtilities(string $line): array
{
    $pattern = '/(?<![\w-])(?:space-y-[a-z0-9.-]+|p-8|min-h-96|backdrop-blur-xs|(?:bg|text|border|from|via|to)-\[[^\]\s]+\])(?![\w-])/';

    if (preg_match_all($pattern, $line, $matches) < 1) {
        return [];
    }

    return array_values(array_unique($matches[0]));
}

/**
 * @return array<string, array<int, array<int, string>>>
 */
function parseAddedLines(string $diff): array
{
    $added = [];
    $currentFile = null;
    $lineNumber = 0;

    foreach (preg_split('/\R/', $diff) ?: [] as $line) {
        if (str_starts_with($line, '+++ ')) {
            $path = trim(substr($line, 4));

            if (str_starts_with($path, '"')) {
                $path = trim($path, '"');
            }

            if ($path === '/dev/null' || ! str_starts_with($path, 'b/')) {
                $currentFile = null;

                continue;
            }

            $relative = str_replace('\\', '/', substr($path, 2));

            if (! str_ends_with($relative, '.php') && ! str_ends_with($relative, '.blade.php')) {
                $currentFile = null;

                continue;
            }

            $currentFile = $relative;
            $lineNumber = 0;

            continue;
        }

        if ($currentFile === null) {
            continue;
        }

        if (preg_match('/^@@ -\d+(?:,\d+)? \+(\d+)(?:,\d+)? @@/', $line, $matches) === 1) {
            $lineNumber = (int) $matches[1];

            continue;
        }

        if (str_starts_with($line, '+') && ! str_starts_with($line, '+++')) {
            $utilities = bannedUtilities(substr($line, 1));

            if ($utilities !== []) {
                $added[$currentFile][$lineNumber] = $utilities;
            }

            $lineNumber++;

            continue;
        }

        if (str_starts_with($line, ' ')) {
            $lineNumber++;
        }
    }

    return $added;
}

/**
 * @param  array<int, string>  $paths
 * @return array<int, string>
 */
function scanPaths(array $paths): array
{
    $files = [];

    foreach ($paths as $path) {
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            ? $path
            : getcwd() . DIRECTORY_SEPARATOR . $path;

        if (is_file($absolute)) {
            $files[] = $absolute;

            continue;
        }

        if (! is_dir($absolute)) {
            fwrite(STDERR, "Path does not exist: {$path}\n");
            exit(1);
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && in_array($file->getExtension(), ['php', 'blade.php'], true)) {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);
    $violations = [];

    foreach ($files as $file) {
        $contents = file_get_contents($file);

        if ($contents === false) {
            fwrite(STDERR, "Could not read file: {$file}\n");
            exit(1);
        }

        foreach (preg_split('/\R/', $contents) ?: [] as $lineNumber => $line) {
            foreach (bannedUtilities($line) as $utility) {
                $violations[] = sprintf('%s:%d  %s', str_replace('\\', '/', $file), $lineNumber + 1, $utility);
            }
        }
    }

    return $violations;
}

$arguments = array_slice($argv, 1);
$root = dirname(__DIR__);
$staged = false;
$base = null;
$paths = [];

foreach ($arguments as $argument) {
    if ($argument === '--staged') {
        $staged = true;

        continue;
    }

    if (str_starts_with($argument, '--base=')) {
        $base = substr($argument, strlen('--base='));

        continue;
    }

    if (str_starts_with($argument, '--root=')) {
        $root = substr($argument, strlen('--root='));

        continue;
    }

    $paths[] = $argument;
}

if ($staged && $base !== null) {
    fwrite(STDERR, "--staged and --base cannot be combined.\n");
    exit(1);
}

if ($base === '') {
    fwrite(STDERR, "--base requires a git ref.\n");
    exit(1);
}

$violations = [];

if ($paths !== []) {
    $violations = scanPaths($paths);
} else {
    $targets = ['app/Filament', 'resources/views/filament'];
    $command = ['git', '-C', $root, '-c', 'core.quotepath=false', 'diff', '--unified=0', '--no-color', '--no-ext-diff', '--diff-filter=ACMR'];

    if ($staged) {
        $command[] = '--cached';
    } elseif ($base !== null) {
        $command[] = $base . '...HEAD';
    } else {
        $command[] = 'HEAD';
    }

    $command[] = '--';

    foreach ($targets as $target) {
        $command[] = $target;
    }

    $diff = runCliCommand($command);

    if ($diff['exit'] !== 0) {
        fwrite(STDERR, trim($diff['error']) . PHP_EOL);
        exit(1);
    }

    foreach (parseAddedLines($diff['output']) as $relative => $lineUtilities) {
        foreach ($lineUtilities as $lineNumber => $utilities) {
            foreach ($utilities as $utility) {
                $violations[] = sprintf('%s:%d  %s', $relative, $lineNumber, $utility);
            }
        }
    }

    if (! $staged && $base === null) {
        $untracked = runCliCommand(array_merge(
            ['git', '-C', $root, 'ls-files', '--others', '--exclude-standard', '--'],
            $targets,
        ));

        if ($untracked['exit'] === 0) {
            foreach (preg_split('/\R/', trim($untracked['output'])) ?: [] as $relative) {
                if ($relative === '' || (! str_ends_with($relative, '.php') && ! str_ends_with($relative, '.blade.php'))) {
                    continue;
                }

                $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

                if (! is_file($path)) {
                    continue;
                }

                foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $lineNumber => $line) {
                    foreach (bannedUtilities($line) as $utility) {
                        $violations[] = sprintf('%s:%d  %s', $relative, $lineNumber + 1, $utility);
                    }
                }
            }
        }
    }
}

if ($violations !== []) {
    $violations = array_values(array_unique($violations));
    sort($violations);

    fwrite(STDERR, "Filament styling violation (use utilities in the panel stylesheet):\n");
    fwrite(STDERR, implode("\n", $violations) . "\n");
    exit(1);
}

echo "No banned Filament utilities found.\n";
exit(0);

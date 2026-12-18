<?php

declare(strict_types=1);

/**
 * Reject inline `//` comments in application PHP files.
 *
 * `.cursor/rules/laravel-boost.mdc` prefers PHPDoc and keeps inline comments
 * only for exceptionally complex logic. This is a mechanical rule, so a
 * deterministic check owns it instead of a reviewer. PHP's tokenizer keeps
 * strings and docblocks out of T_COMMENT, so URLs and PHPDoc are safe.
 *
 * With no path arguments the check is diff-scoped: it inspects only added or
 * changed lines under `app/`, so a pre-existing comment in a touched legacy
 * file does not block unrelated work. Pass `--staged` to check the index
 * (pre-commit hook) or `--base=<ref>` to check a branch comparison (CI).
 * Explicit file or directory arguments inspect whole files, which is useful
 * for fixtures and audits.
 *
 * Usage:
 *   php scripts/check-inline-comments.php [--staged] [--base=<ref>] [--root=<dir>]
 *   php scripts/check-inline-comments.php <path>...
 */

/**
 * @param  array<int, string>  $command
 * @return array{output: string, error: string, exit: int}
 */
function runCommand(array $command): array
{
    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
    );

    if (! is_resource($process)) {
        return [
            'output' => '',
            'error' => 'Could not start command: ' . implode(' ', $command),
            'exit' => 1,
        ];
    }

    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    $error = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    return ['output' => $output, 'error' => $error, 'exit' => $exitCode];
}

/**
 * @return array<int, int>
 */
function inlineCommentLines(string $contents): array
{
    $lines = [];

    foreach (token_get_all($contents) as $token) {
        if (! is_array($token) || $token[0] !== T_COMMENT) {
            continue;
        }

        if (! str_starts_with((string) $token[1], '//')) {
            continue;
        }

        $lines[] = (int) $token[2];
    }

    return $lines;
}

/**
 * @return array<string, array<int, true>>|null
 */
function parseAddedLines(string $diff): ?array
{
    $added = [];
    $currentFile = null;

    foreach (preg_split('/\R/', $diff) ?: [] as $line) {
        if (str_starts_with($line, '+++ ')) {
            $path = trim(substr($line, 4));

            if ($path === '/dev/null') {
                $currentFile = null;

                continue;
            }

            if (str_starts_with($path, '"')) {
                $path = trim($path, '"');
            }

            if (str_starts_with($path, 'b/')) {
                $path = substr($path, 2);
            }

            $currentFile = str_replace('\\', '/', $path);

            continue;
        }

        if ($currentFile === null
            || ! str_ends_with($currentFile, '.php')
            || ! str_starts_with($currentFile, 'app/')
            || preg_match('/^@@ -\d+(?:,\d+)? \+(\d+)(?:,(\d+))? @@/', $line, $matches) !== 1) {
            continue;
        }

        $start = (int) $matches[1];
        $count = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : 1;

        for ($offset = 0; $offset < $count; $offset++) {
            $added[$currentFile][$start + $offset] = true;
        }
    }

    return $added;
}

/**
 * @return array{output: string, error: string, exit: int}
 */
function gitDiff(string $root, bool $staged, ?string $base): array
{
    $command = [
        'git',
        '-C',
        $root,
        '-c',
        'core.quotepath=false',
        'diff',
        '--unified=0',
        '--no-color',
        '--no-ext-diff',
        '--diff-filter=ACMR',
    ];

    if ($staged) {
        $command[] = '--cached';
    } elseif ($base !== null) {
        $command[] = $base . '...HEAD';
    } else {
        $command[] = 'HEAD';
    }

    $command[] = '--';
    $command[] = 'app';

    return runCommand($command);
}

function readTargetContents(string $root, string $relative, bool $staged): ?string
{
    if ($staged) {
        $result = runCommand(['git', '-C', $root, 'show', ':' . $relative]);

        return $result['exit'] === 0 ? $result['output'] : null;
    }

    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

    if (! is_file($path)) {
        return null;
    }

    $contents = file_get_contents($path);

    return $contents === false ? null : $contents;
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
    $files = [];

    foreach ($paths as $path) {
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            ? $path
            : $root . DIRECTORY_SEPARATOR . $path;

        if (is_file($absolute)) {
            if (str_ends_with($absolute, '.php')) {
                $files[] = $absolute;
            }

            continue;
        }

        if (! is_dir($absolute)) {
            fwrite(STDERR, "Path does not exist: {$path}\n");
            exit(1);
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);

    foreach ($files as $file) {
        $contents = file_get_contents($file);

        if ($contents === false) {
            fwrite(STDERR, "Could not read file: {$file}\n");
            exit(1);
        }

        $relative = str_starts_with($file, $root . DIRECTORY_SEPARATOR)
            ? substr($file, strlen($root) + 1)
            : $file;

        foreach (inlineCommentLines($contents) as $line) {
            $violations[] = sprintf('%s:%d', str_replace('\\', '/', $relative), $line);
        }
    }
} else {
    $diff = gitDiff($root, $staged, $base);

    if ($diff['exit'] !== 0) {
        fwrite(STDERR, trim($diff['error']) . PHP_EOL);
        exit(1);
    }

    $addedLines = parseAddedLines($diff['output']);

    if ($addedLines === null || $addedLines === []) {
        echo "No changed app PHP files.\n";
        exit(0);
    }

    foreach ($addedLines as $relative => $added) {
        $contents = readTargetContents($root, $relative, $staged);

        if ($contents === null) {
            continue;
        }

        foreach (inlineCommentLines($contents) as $line) {
            if (! isset($added[$line])) {
                continue;
            }

            $violations[] = sprintf('%s:%d', $relative, $line);
        }
    }
}

if ($violations !== []) {
    $violations = array_values(array_unique($violations));
    sort($violations);

    fwrite(STDERR, "Inline comment found (use PHPDoc or explain in code):\n");
    fwrite(STDERR, implode("\n", $violations) . "\n");
    exit(1);
}

echo "No inline comments found.\n";
exit(0);

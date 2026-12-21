<?php

declare(strict_types=1);

/**
 * Fast quality gate over changed PHP files only.
 *
 * `composer check` runs repository-wide Pint and PHPStan and can take many
 * minutes on the host; this script runs Pint and the import guardrail against
 * the files in the current change so agents get a quick, focused signal. The
 * full `composer check` remains the authoritative gate before review.
 *
 * Usage:
 *   php scripts/check-changed.php [--staged] [--base=<ref>] [--root=<dir>]
 */

require_once __DIR__ . '/support/cli-runner.php';

/**
 * IDE/LSP cache files and framework-generated PHP are not source.
 */
function isGeneratedArtifact(string $relative): bool
{
    return str_starts_with($relative, 'storage/')
        || str_starts_with($relative, 'vendor/')
        || str_starts_with($relative, 'bootstrap/cache/');
}

$arguments = array_slice($argv, 1);
$root = dirname(__DIR__);
$staged = false;
$base = null;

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

    fwrite(STDERR, "Unknown argument: {$argument}\n");
    exit(1);
}

if ($staged && $base !== null) {
    fwrite(STDERR, "--staged and --base cannot be combined.\n");
    exit(1);
}

if ($base === '') {
    fwrite(STDERR, "--base requires a git ref.\n");
    exit(1);
}

$diffCommand = ['git', '-C', $root, '-c', 'core.quotepath=false', 'diff', '--name-only', '--diff-filter=ACMR'];

if ($staged) {
    $diffCommand[] = '--cached';
} elseif ($base !== null) {
    $diffCommand[] = $base . '...HEAD';
} else {
    $diffCommand[] = 'HEAD';
}

$diff = runCliCommand($diffCommand, $root);

if ($diff['exit'] !== 0) {
    fwrite(STDERR, trim($diff['error']) . PHP_EOL);
    exit(1);
}

$files = [];

foreach (preg_split('/\R/', trim($diff['output'])) ?: [] as $relative) {
    if ($relative !== '' && str_ends_with($relative, '.php') && ! isGeneratedArtifact($relative)) {
        $files[$relative] = true;
    }
}

if (! $staged && $base === null) {
    $untracked = runCliCommand(['git', '-C', $root, 'ls-files', '--others', '--exclude-standard'], $root);

    if ($untracked['exit'] !== 0) {
        fwrite(STDERR, trim($untracked['error']) . PHP_EOL);
        exit(1);
    }

    foreach (preg_split('/\R/', trim($untracked['output'])) ?: [] as $relative) {
        if ($relative !== '' && str_ends_with($relative, '.php') && ! isGeneratedArtifact($relative)) {
            $files[$relative] = true;
        }
    }
}

$relativeFiles = array_keys($files);
sort($relativeFiles);

if ($relativeFiles === []) {
    echo "No changed PHP files; nothing to check.\n";
    exit(0);
}

$absoluteFiles = array_map(
    fn (string $relative): string => $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative),
    $relativeFiles,
);

$failed = false;
$pint = runCliCommand(array_merge([PHP_BINARY, $root . '/vendor/bin/pint', '--test'], $absoluteFiles), $root);

echo trim($pint['output'] . "\n" . $pint['error']) . "\n";

if ($pint['exit'] !== 0) {
    $failed = true;
}

$appFiles = array_values(array_filter(
    $absoluteFiles,
    fn (string $file): bool => str_contains(str_replace('\\', '/', $file), '/app/'),
));

if ($appFiles !== []) {
    $phpstan = runCliCommand(array_merge(
        [PHP_BINARY, $root . '/vendor/bin/phpstan', 'analyse', '-c', 'phpstan-imports.neon', '--no-progress', '--memory-limit=1024M'],
        $appFiles,
    ), $root);

    echo trim($phpstan['output'] . "\n" . $phpstan['error']) . "\n";

    if ($phpstan['exit'] !== 0) {
        $failed = true;
    }
}

if ($failed) {
    fwrite(STDERR, "Focused check failed; run `composer check` for the full gate.\n");
    exit(1);
}

echo 'Focused check passed for ' . count($relativeFiles) . " changed PHP file(s).\n";
exit(0);

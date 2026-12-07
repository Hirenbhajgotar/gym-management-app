<?php

declare(strict_types=1);

/**
 * Rejects test files that inspect application source code instead of behaviour.
 *
 * A test that reads a production file with `file_get_contents()` and locates it
 * through `ReflectionClass` or `getFileName()` asserts on implementation text,
 * not on behaviour. Those tests break on harmless refactors and pass on broken
 * behaviour, so CI rejects them. This script mirrors that CI check so
 * `composer check` catches the same failure locally.
 *
 * Usage:
 *   php scripts/check-source-inspection-tests.php [tests-directory]
 */
$root = dirname(__DIR__);
$path = $argv[1] ?? ($root . '/tests');

if (! is_dir($path)) {
    fwrite(STDERR, "Directory not found: {$path}\n");
    exit(1);
}

$violations = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (! $file->isFile() || ! str_ends_with($file->getFilename(), 'Test.php')) {
        continue;
    }

    $contents = (string) file_get_contents($file->getPathname());

    if (! str_contains($contents, 'file_get_contents')) {
        continue;
    }

    if (preg_match('/ReflectionClass|getFileName\(\)/', $contents) !== 1) {
        continue;
    }

    $violations[] = str_replace($root . DIRECTORY_SEPARATOR, '', $file->getPathname());
}

sort($violations);

if ($violations !== []) {
    fwrite(STDERR, "Source-inspection tests detected (read behaviour, not source text):\n");

    foreach ($violations as $violation) {
        fwrite(STDERR, "  {$violation}\n");
    }

    exit(1);
}

echo "No source-inspection tests found.\n";
exit(0);

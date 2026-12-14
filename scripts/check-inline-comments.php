<?php

declare(strict_types=1);

/**
 * Reject inline `//` comments in application PHP files.
 *
 * `.cursor/rules/laravel-boost.mdc` prefers PHPDoc and keeps inline comments
 * only for exceptionally complex logic. This is a mechanical rule, so a
 * deterministic check owns it instead of a reviewer. PHP's tokenizer keeps
 * strings and docblocks out of T_COMMENT, so URLs and PHPDoc are safe.
 */
$paths = array_slice($argv, 1);
$root = dirname(__DIR__);

if ($paths === []) {
    $command = sprintf(
        'git -C %s diff --cached --name-only --diff-filter=ACM -- "*.php"; git -C %s diff --name-only --diff-filter=ACM -- "*.php"',
        escapeshellarg($root),
        escapeshellarg($root),
    );
    $changed = trim((string) shell_exec($command));
    $paths = $changed === '' ? [] : array_values(array_unique(array_filter(preg_split('/\R/', $changed) ?: [])));

    if ($paths === []) {
        echo "No changed PHP files.\n";
        exit(0);
    }
}
$files = [];
$violations = [];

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

    foreach (token_get_all($contents) as $token) {
        if (! is_array($token) || $token[0] !== T_COMMENT) {
            continue;
        }

        if (! str_contains((string) $token[1], '//')) {
            continue;
        }

        $relative = str_starts_with($file, $root . DIRECTORY_SEPARATOR)
            ? substr($file, strlen($root) + 1)
            : $file;

        $violations[] = sprintf('%s:%d', str_replace('\\', '/', $relative), $token[2]);
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Inline comment found (use PHPDoc or explain in code):\n");
    fwrite(STDERR, implode("\n", $violations) . "\n");
    exit(1);
}

echo "No inline comments found.\n";
exit(0);

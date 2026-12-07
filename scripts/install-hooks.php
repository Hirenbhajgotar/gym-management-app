<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$hooksDir = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --git-path hooks 2>/dev/null'));

if ($hooksDir === '') {
    fwrite(STDERR, "Could not resolve the git hooks directory.\n");
    exit(1);
}

if (! is_dir($hooksDir)) {
    fwrite(STDERR, "Git hooks directory does not exist: {$hooksDir}\n");
    exit(1);
}

$source = $root . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'pre-commit';
$target = $hooksDir . DIRECTORY_SEPARATOR . 'pre-commit';

copy($source, $target);
chmod($target, 0755);

echo "Installed pre-commit hook: {$target}\n";

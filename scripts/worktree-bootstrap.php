<?php

declare(strict_types=1);

/**
 * Bootstrap an isolated worktree without copying the 450MB vendor tree.
 *
 * Usage:
 *   php scripts/worktree-bootstrap.php ../ticket-123
 *   php scripts/worktree-bootstrap.php ../ticket-123 ticket/123 integration/main
 *
 * Creates the worktree, copies .env/.env.testing, and links vendor to the
 * primary checkout. Run Composer only from the primary checkout: the vendor
 * directory is shared, so a worktree composer command would modify it.
 */
$root = dirname(__DIR__);

if ($argc < 2) {
    fwrite(STDERR, "Usage: php scripts/worktree-bootstrap.php <worktree-path> [branch] [base]\n");
    exit(1);
}

$worktreePath = $argv[1];
$branch = $argv[2] ?? ('ticket/' . basename($worktreePath));
$base = $argv[3] ?? 'HEAD';

if (file_exists($worktreePath) && (is_dir($worktreePath) ? count(scandir($worktreePath)) > 2 : true)) {
    fwrite(STDERR, "Refusing to bootstrap a non-empty path: {$worktreePath}\n");
    exit(1);
}

$addCommand = sprintf(
    'git -C %s worktree add -b %s %s %s',
    escapeshellarg($root),
    escapeshellarg($branch),
    escapeshellarg($worktreePath),
    escapeshellarg($base),
);

passthru($addCommand, $exit);

if ($exit !== 0) {
    fwrite(STDERR, "git worktree add failed.\n");
    exit($exit);
}

// Resolve to an absolute path before copying or invoking robocopy: a relative
// path with mixed separators makes robocopy reject the destination.
$worktreePath = realpath($worktreePath) ?: $worktreePath;

foreach (['.env', '.env.testing'] as $file) {
    $source = $root . DIRECTORY_SEPARATOR . $file;

    if (is_file($source)) {
        copy($source, $worktreePath . DIRECTORY_SEPARATOR . $file);
    }
}

$sourceVendor = $root . DIRECTORY_SEPARATOR . 'vendor';
$targetVendor = $worktreePath . DIRECTORY_SEPARATOR . 'vendor';

if (is_dir($sourceVendor) && ! file_exists($targetVendor)) {
    if (PHP_OS_FAMILY === 'Windows') {
        // Do not use a directory junction here. Git's worktree removal follows
        // the junction and deletes the primary checkout's vendor directory.
        // robocopy with multiple threads is the safe Windows path.
        $copyCommand = sprintf(
            'robocopy %s %s /E /NFL /NDL /NJH /NJS /NP /R:1 /W:1 /MT:16',
            escapeshellarg($sourceVendor),
            escapeshellarg($targetVendor),
        );

        exec($copyCommand, $output, $copyExit);

        if ($copyExit > 7) {
            fwrite(STDERR, "Could not copy vendor. Run manually:\n  {$copyCommand}\n");
            exit($copyExit);
        }
    } else {
        // A symlink is safe on Unix: removing the worktree removes the link,
        // not the primary vendor directory.
        symlink($sourceVendor, $targetVendor);
    }
}

echo "Worktree ready: {$worktreePath}\n";
echo "Next: cd {$worktreePath} && composer test:isolated -- <paths>\n";
echo "Note: on Windows vendor is copied; run Composer only in the primary checkout.\n";

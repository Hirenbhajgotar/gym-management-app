<?php

declare(strict_types=1);

/**
 * Bootstrap an isolated worktree and prepare its vendor directory.
 *
 * Usage:
 *   php scripts/worktree-bootstrap.php ../ticket-123
 *   php scripts/worktree-bootstrap.php ../ticket-123 ticket/123 integration/main
 *
 * Creates the worktree and copies .env/.env.testing. On Windows it copies vendor
 * with multi-threaded robocopy because a directory junction is followed by
 * `git worktree remove`, which can delete the primary checkout's vendor tree.
 * On Unix it symlinks vendor, and `git worktree remove` safely unlinks the link.
 * It also warms `bootstrap/cache/blade-icons.php` so the first test boot does
 * not rescan every SVG icon set (~100s per test on Windows without the cache).
 *
 * Consequence for Composer: a Windows worktree owns its copied vendor, so run
 * `composer dump-autoload` there. A Unix worktree shares the primary vendor, so
 * run Composer in the primary checkout (and only when the class exists there).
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

passthru(
    sprintf('%s %s icons:cache --env=testing', escapeshellarg(PHP_BINARY), escapeshellarg($worktreePath . DIRECTORY_SEPARATOR . 'artisan')),
    $iconsExit,
);

if ($iconsExit !== 0) {
    fwrite(STDERR, "Could not warm the blade-icons cache; the first test boot will be slower.\n");
}

echo "Worktree ready: {$worktreePath}\n";
echo "Next: cd {$worktreePath} && composer test:isolated -- <paths>\n";
echo "Note: Windows worktrees own a copied vendor, so run composer dump-autoload in the worktree.\n";
echo "Note: Unix worktrees share the primary vendor symlink; run composer dump-autoload in the primary checkout (only when the class exists there).\n";

<?php

declare(strict_types=1);

/**
 * Run the focused test suite against an isolated per-worktree database.
 *
 * Usage:
 *   composer test:isolated -- tests/Feature/ExampleTest.php
 *   TEST_DB_SUFFIX=403 composer test:isolated -- tests/Feature/ExampleTest.php
 *
 * The database name is derived from TEST_DB_SUFFIX, or from the current branch
 * name when the variable is absent. The app:test-db-fresh command creates and
 * migrates it; tests/TestCase.php then honours DB_TEST_DATABASE for the run.
 */
$root = dirname(__DIR__);
$php = PHP_BINARY;

$envSuffix = getenv('TEST_DB_SUFFIX');
$branch = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --abbrev-ref HEAD 2>/dev/null'));

$suffixSource = is_string($envSuffix) && $envSuffix !== '' ? $envSuffix : $branch;
$suffix = strtolower((string) preg_replace('/[^a-z0-9]+/', '_', $suffixSource));
$suffix = trim($suffix, '_');

if ($suffix === '') {
    $suffix = 'isolated';
}

$suffix = substr($suffix, 0, 40);
$database = 'gym_app_test_' . $suffix;

$args = array_values(array_filter(
    array_slice($argv, 1),
    static fn (string $arg): bool => $arg !== '--',
));

echo "Isolated test database: {$database}\n";

$resetCommand = sprintf(
    '%s %s app:test-db-fresh --env=testing --database=%s --no-interaction',
    escapeshellarg($php),
    escapeshellarg($root . '/artisan'),
    escapeshellarg($database),
);

passthru($resetCommand, $resetExit);

if ($resetExit !== 0) {
    fwrite(STDERR, "Isolated test database reset failed.\n");
    exit($resetExit);
}

putenv('DB_TEST_DATABASE=' . $database);
putenv('DB_DATABASE_TEST=' . $database);
$_ENV['DB_TEST_DATABASE'] = $database;
$_SERVER['DB_TEST_DATABASE'] = $database;
$_ENV['DB_DATABASE_TEST'] = $database;
$_SERVER['DB_DATABASE_TEST'] = $database;

$testCommand = sprintf(
    '%s %s test --env=testing --compact%s',
    escapeshellarg($php),
    escapeshellarg($root . '/artisan'),
    $args === [] ? '' : ' ' . implode(' ', array_map('escapeshellarg', $args)),
);

passthru($testCommand, $testExit);

exit($testExit);

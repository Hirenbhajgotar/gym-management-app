<?php

declare(strict_types=1);

/**
 * Run the focused test suite against an isolated per-worktree database.
 *
 * Usage:
 *   composer test:isolated -- tests/Feature/ExampleTest.php
 *   TEST_DB_SUFFIX=403 composer test:isolated -- tests/Feature/ExampleTest.php
 *   TEST_DB_NO_RESET=1 composer test:isolated -- tests/Feature/ExampleTest.php
 *   composer test:isolated -- --no-reset tests/Feature/ExampleTest.php
 *
 * The database name is derived from TEST_DB_SUFFIX, or from the current branch
 * name when the variable is absent. A detached HEAD falls back to the short
 * commit SHA. `App\Support\TestDatabaseName::normaliseSuffix()` makes the
 * suffix safe.
 *
 * By default the script creates and migrates `gym_app_test_<suffix>` through
 * `app:test-db-fresh` when the schema is missing, and reuses an already
 * migrated schema on reruns. Pass `--no-reset` (or set `TEST_DB_NO_RESET=1`)
 * to skip detection and force reuse.
 *
 * `tests/TestCase.php` then honours `DB_TEST_DATABASE` for the run.
 */
$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

$php = PHP_BINARY;

$envSuffix = getenv('TEST_DB_SUFFIX');
$branch = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --abbrev-ref HEAD 2>/dev/null'));

if ($branch === '' || $branch === 'HEAD') {
    // Detached HEAD: a branch name is unavailable, so key the database on the
    // commit instead of producing a shared, collision-prone "head" suffix.
    $branch = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --short HEAD 2>/dev/null'));
}

$suffixSource = is_string($envSuffix) && $envSuffix !== '' ? $envSuffix : $branch;
$suffix = \App\Support\TestDatabaseName::normaliseSuffix($suffixSource);
$database = 'gym_app_test_' . $suffix;

$args = array_values(array_filter(
    array_slice($argv, 1),
    static fn (string $arg): bool => $arg !== '--',
));

$forcedReuse = getenv('TEST_DB_NO_RESET') === '1' || in_array('--no-reset', $args, true);
$reuseSchema = $forcedReuse;
$args = array_values(array_filter(
    $args,
    static fn (string $arg): bool => $arg !== '--no-reset',
));

if (! $reuseSchema) {
    $host = (string) (getenv('DB_HOST') ?: 'db');
    $port = (string) (getenv('DB_PORT') ?: '3306');
    $username = (string) (getenv('DB_USERNAME') ?: 'root');
    $password = (string) (getenv('DB_PASSWORD') ?: '');

    try {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
        $connection = new PDO($dsn, $username, $password, [
            PDO::ATTR_TIMEOUT => 2,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $table = $connection->query("SHOW TABLES LIKE 'migrations'");
        $migrationFiles = glob($root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '*.php');

        if ($table !== false && $table->fetchColumn() !== false && is_array($migrationFiles)) {
            $applied = (int) $connection->query('SELECT COUNT(*) FROM migrations')->fetchColumn();

            if ($applied >= count($migrationFiles)) {
                $reuseSchema = true;
            }
        }
    } catch (Throwable) {
        // No reachable, fully migrated schema: fall through to app:test-db-fresh.
    }
}

echo "Isolated test database: {$database}\n";

if ($reuseSchema) {
    $reason = $forcedReuse ? 'explicit --no-reset' : 'an existing migrated schema';

    echo "Reusing the existing schema ({$reason}).\n";
} else {
    $resetCommand = sprintf(
        '%s %s app:test-db-fresh --env=testing --test-database=%s --no-interaction',
        escapeshellarg($php),
        escapeshellarg($root . '/artisan'),
        escapeshellarg($database),
    );

    passthru($resetCommand, $resetExit);

    if ($resetExit !== 0) {
        fwrite(STDERR, "Isolated test database reset failed.\n");
        exit($resetExit);
    }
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

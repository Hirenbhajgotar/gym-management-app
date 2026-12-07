<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

use function Laravel\Prompts\confirm;

final class TestDbFresh extends Command
{
    protected $signature = 'app:test-db-fresh
        {--database= : Target isolated test database (defaults to DB_TEST_DATABASE or gym_app_test)}
        {--seed : Run seeders after migrating}
        {--seeder= : Specific seeder class to run}
        {--drop-views : Drop all database views}
        {--drop-types : Drop all database types (Postgres only)}';

    protected $description = 'Safely reset an isolated TEST database (gym_app_test or gym_app_test_<suffix>) and re-run migrations. Refuses to run against the main database.';

    private const EXPECTED_TEST_DATABASE_NAME = 'gym_app_test';

    /**
     * Only these names may be reset. The suffix form is used by worktree and
     * concurrent-agent test runs; the main database is never accepted.
     */
    public static function isAllowedTestDatabaseName(string $database): bool
    {
        return preg_match('/^gym_app_test(_[a-z0-9]+)*$/', $database) === 1;
    }

    public function handle(): int
    {
        $database = $this->resolveTargetDatabase();

        if (! self::isAllowedTestDatabaseName($database)) {
            $this->error('  ABORTED: Refusing to reset a database that is not an isolated test database.');
            $this->error("  Resolved database: '{$database}'");
            $this->line('  Allowed names: gym_app_test or gym_app_test_<suffix>.');
            $this->newLine();

            return self::FAILURE;
        }

        if (! $this->ensureDatabaseExists($database)) {
            return self::FAILURE;
        }

        DB::purge('mysql');
        putenv('DB_DATABASE=' . $database);
        $_ENV['DB_DATABASE'] = $database;
        $_SERVER['DB_DATABASE'] = $database;

        $this->laravel->make('config')->set('database.connections.mysql.database', $database);
        DB::reconnect('mysql');

        $environment = (string) $this->laravel->environment();

        $this->newLine();
        $this->line('  <bg=blue;fg=white> TEST DATABASE RESET </>');
        $this->newLine();

        $this->line("  Environment : <info>{$environment}</info>");
        $this->line("  Database    : <info>{$database}</info>");
        $this->line('  Host        : <info>' . config('database.connections.mysql.host') . '</info>');
        $this->newLine();

        if ($environment !== 'testing') {
            $this->warn("  WARNING: Application environment is '{$environment}', not 'testing'.");
            $this->warn('  It is strongly recommended to pass --env=testing so .env.testing is loaded.');
            $this->newLine();

            if (! $this->option('no-interaction') && ! confirm('  Continue anyway?', default: false)) {
                $this->info('  Aborted by user.');

                return self::FAILURE;
            }
        }

        $this->info('  Proceeding to drop all tables and re-run migrations on the test database...');
        $this->newLine();

        try {
            // DB::disconnect('mysql');
            DB::purge('mysql');
            DB::reconnect('mysql');
            DB::getPdo();
        } catch (Throwable $e) {
            $this->error('  ABORTED: Cannot connect to the test database.');
            $this->error('  ' . $e->getMessage());
            $this->newLine();
            $this->line('  Tip: Run <comment>docker-compose up -d db</comment> and wait for MySQL to be ready.');

            return self::FAILURE;
        }

        $arguments = [
            '--database' => 'mysql',
            '--drop-views' => true,
        ];

        if ($this->option('seed')) {
            $arguments['--seed'] = true;
        }

        if ($this->option('seeder')) {
            $arguments['--seeder'] = (string) $this->option('seeder');
        }

        if ($this->option('drop-types')) {
            $arguments['--drop-types'] = true;
        }

        DB::purge('mysql');
        DB::reconnect('mysql');
        DB::statement('SET FOREIGN_KEY_CHECKS = 0;');

        $exitCode = $this->call('migrate:fresh', $arguments);
        DB::statement('SET FOREIGN_KEY_CHECKS = 1;');

        if ($exitCode === 0) {
            $this->newLine();
            $this->info("  DONE: Test database '{$database}' has been reset and migrations re-run.");
        } else {
            $this->newLine();
            $this->error("  FAILED: migrate:fresh exited with code {$exitCode}.");
        }

        return $exitCode;
    }

    private function resolveTargetDatabase(): string
    {
        $requested = $this->option('database');

        if (is_string($requested) && $requested !== '') {
            return $requested;
        }

        $configured = Env::get('DB_TEST_DATABASE');

        return is_string($configured) && $configured !== ''
            ? $configured
            : self::EXPECTED_TEST_DATABASE_NAME;
    }

    private function ensureDatabaseExists(string $database): bool
    {
        $connection = config('database.connections.mysql');

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;charset=utf8mb4',
                (string) ($connection['host'] ?? '127.0.0.1'),
                (string) ($connection['port'] ?? '3306'),
            );

            $pdo = new PDO(
                $dsn,
                (string) ($connection['username'] ?? ''),
                (string) ($connection['password'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );

            $pdo->exec(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                str_replace('`', '``', $database),
            ));
        } catch (Throwable $e) {
            $this->error('  ABORTED: Cannot create or connect to the test database.');
            $this->error('  ' . $e->getMessage());
            $this->newLine();
            $this->line('  Tip: Run <comment>docker-compose up -d db</comment> and wait for MySQL to be ready.');

            return false;
        }

        return true;
    }
}

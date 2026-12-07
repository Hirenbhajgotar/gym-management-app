<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The single rule for recognising and deriving isolated test database names.
 *
 * `Tests\TestCase` (pre-boot safety guards) and `app:test-db-fresh` (destructive
 * reset) must agree on which databases are safe, so the rule lives here rather
 * than being duplicated in each caller.
 */
final class TestDatabaseName
{
    /**
     * The shared default test database name.
     */
    public const DEFAULT = 'gym_app_test';

    /**
     * Whether the given name is a database a test run may migrate and reset.
     *
     * A safe name is non-empty, is not the main `gym_app` database, and contains
     * `test` as a whole underscore-delimited segment. A plain substring check is
     * too loose: `contest` and `latest_gym` contain `test` but are not test
     * databases. Names such as `gym_app_test`, `gym_app_test_r3`, and `test_gym`
     * are accepted.
     */
    public static function isSafe(?string $name): bool
    {
        if ($name === null || $name === '' || $name === 'gym_app') {
            return false;
        }

        return preg_match('/(^|_)test($|_)/', $name) === 1;
    }

    /**
     * Turn arbitrary text (a branch name, an environment value) into a safe
     * database-name suffix.
     *
     * Lowercases, replaces every run of non-alphanumeric characters with `_`,
     * truncates to `$maxLength`, then trims leading/trailing `_`. The trim runs
     * after truncation so a cut that lands just after a separator does not leave
     * a trailing underscore. Empty results fall back to `isolated`.
     */
    public static function normaliseSuffix(string $value, int $maxLength = 40): string
    {
        $suffix = strtolower($value);
        $suffix = (string) preg_replace('/[^a-z0-9]+/', '_', $suffix);
        $suffix = substr($suffix, 0, max(0, $maxLength));
        $suffix = trim($suffix, '_');

        return $suffix === '' ? 'isolated' : $suffix;
    }
}

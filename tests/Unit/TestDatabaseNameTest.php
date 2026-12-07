<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\TestDatabaseName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Pins the shared test-database rule used by `Tests\TestCase` and `app:test-db-fresh`.
 *
 * Safety must be identical in both call sites, so the acceptance rule and the
 * branch-name-to-suffix normalisation are pinned here rather than in each caller.
 */
final class TestDatabaseNameTest extends BaseTestCase
{
    #[Test]
    #[DataProvider('safeNames')]
    public function it_recognises_only_safe_test_database_names(?string $name, bool $expected): void
    {
        $this->assertSame($expected, TestDatabaseName::isSafe($name));
    }

    #[Test]
    #[DataProvider('suffixes')]
    public function it_normalises_suffixes(string $value, int $maxLength, string $expected): void
    {
        $this->assertSame($expected, TestDatabaseName::normaliseSuffix($value, $maxLength));
    }

    /**
     * @return array<string, array{?string, bool}>
     */
    public static function safeNames(): array
    {
        return [
            'null' => [null, false],
            'empty string' => ['', false],
            'main database' => ['gym_app', false],
            'default test database' => ['gym_app_test', true],
            'suffixed test database' => ['gym_app_test_r3', true],
            'prefixed test database' => ['test_gym', true],
            'test segment alone' => ['test', true],
            'substring only: contest' => ['contest', false],
            'substring only: latest_gym' => ['latest_gym', false],
            'test segment swallowed by a longer word' => ['gym_app_testdata', false],
        ];
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function suffixes(): array
    {
        return [
            'slashes become underscores' => ['feature/staff-panel', 40, 'feature_staff_panel'],
            'mixed case and spaces' => ['Feature / Staff Panel', 40, 'feature_staff_panel'],
            'branch name' => ['chore/agent-guardrails', 40, 'chore_agent_guardrails'],
            'numeric suffix' => ['403', 40, '403'],
            'leading and trailing separators trimmed' => ['__gym_app_test__', 40, 'gym_app_test'],
            'empty value falls back' => ['', 40, 'isolated'],
            'only separators falls back' => ['!!!', 40, 'isolated'],
            'truncation that would end in an underscore is trimmed' => ['feature/staff-panel', 8, 'feature'],
            'truncation mid-word keeps the fragment' => ['ticket-123', 8, 'ticket_1'],
            'zero length falls back' => ['anything', 0, 'isolated'],
        ];
    }
}

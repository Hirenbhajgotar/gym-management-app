<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Console\Commands\TestDbFresh;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TestDbFreshCommandTest extends TestCase
{
    #[Test]
    public function it_refuses_to_reset_the_main_database(): void
    {
        $this->artisan('app:test-db-fresh', [
            '--database' => 'gym_app',
            '--no-interaction' => true,
        ])
            ->assertFailed()
            ->expectsOutputToContain('Refusing to reset');
    }

    #[Test]
    public function it_refuses_an_unrecognised_database_name(): void
    {
        $this->artisan('app:test-db-fresh', [
            '--database' => 'gym_app_production',
            '--no-interaction' => true,
        ])
            ->assertFailed()
            ->expectsOutputToContain('Refusing to reset');
    }

    #[Test]
    public function it_accepts_isolated_test_database_names(): void
    {
        $this->assertTrue(TestDbFresh::isAllowedTestDatabaseName('gym_app_test'));
        $this->assertTrue(TestDbFresh::isAllowedTestDatabaseName('gym_app_test_403'));
        $this->assertTrue(TestDbFresh::isAllowedTestDatabaseName('gym_app_test_feature_staff_panel'));
        $this->assertFalse(TestDbFresh::isAllowedTestDatabaseName('gym_app'));
        $this->assertFalse(TestDbFresh::isAllowedTestDatabaseName('gym_app_production'));
        $this->assertFalse(TestDbFresh::isAllowedTestDatabaseName('contest'));
    }
}

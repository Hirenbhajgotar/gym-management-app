<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ErrorReporting\ExceptionTraceFormatter;
use App\Services\ErrorReportService;
use RuntimeException;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class ErrorReporterFailureSafetyTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_reporting_failure_does_not_replace_the_original_failure(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');
        config(['error-reporting.auto_reporting' => true]);

        // Keep the report service usable so the render path stays intact, but
        // make the trace formatter unavailable to the reporter itself. This
        // mirrors an un-loadable class without touching Laravel's own logger.
        $this->app->instance(ErrorReportService::class, $this->app->make(ErrorReportService::class));
        $this->app->bind(ExceptionTraceFormatter::class, static function (): never {
            throw new RuntimeException('trace formatter unavailable');
        });

        $this->app->make('router')->get('/reporter-failure-safety', static function (): never {
            throw new RuntimeException('original failure');
        });

        // The original failure must still render as a normal 500, not escape as
        // a second, uncaught exception from the reporter.
        $this->get('/reporter-failure-safety')->assertInternalServerError();
    }

    public function test_unavailable_report_service_does_not_break_error_rendering(): void
    {
        config(['error-reporting.auto_reporting' => true]);

        $this->app->bind(ErrorReportService::class, static function (): never {
            throw new RuntimeException('report service unavailable');
        });

        $this->app->make('router')->get('/reporter-render-failure', static function (): never {
            throw new RuntimeException('original failure');
        });

        $this->get('/reporter-render-failure')->assertInternalServerError();
    }
}

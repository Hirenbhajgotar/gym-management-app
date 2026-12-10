<?php

declare(strict_types=1);

namespace Tests\Unit;

use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

final class CiWorkflowTriggerTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function workflowTriggers(string $file): array
    {
        /** @var array<string, mixed> $workflow */
        $workflow = Yaml::parseFile(base_path('.github/workflows/' . $file));

        /** @var array<string, mixed> $triggers */
        $triggers = $workflow['on'];

        return $triggers;
    }

    public function test_quality_and_tests_workflows_run_on_the_project_branch_flow(): void
    {
        foreach (['lint.yml', 'tests.yml'] as $file) {
            $triggers = $this->workflowTriggers($file);

            foreach (['push', 'pull_request'] as $event) {
                /** @var array<int, string> $branches */
                $branches = $triggers[$event]['branches'];

                $this->assertContains('development', $branches, "{$file} {$event} must include development");
                $this->assertContains('feature/**', $branches, "{$file} {$event} must include feature branches");
                $this->assertContains('integration/**', $branches, "{$file} {$event} must include integration branches");
                $this->assertNotContains('develop', $branches, "{$file} {$event} must not use the nonexistent develop branch");
                $this->assertNotContains('master', $branches, "{$file} {$event} must not use the nonexistent master branch");
            }
        }
    }

    public function test_playwright_workflow_runs_on_the_project_branch_flow(): void
    {
        $triggers = $this->workflowTriggers('playwright.yml');

        foreach (['push', 'pull_request'] as $event) {
            /** @var array<int, string> $branches */
            $branches = $triggers[$event]['branches'];

            $this->assertContains('development', $branches, "playwright {$event} must include development");
            $this->assertContains('feature/**', $branches, "playwright {$event} must include feature branches");
            $this->assertContains('integration/**', $branches, "playwright {$event} must include integration branches");
            $this->assertNotContains('develop', $branches, "playwright {$event} must not use develop");
            $this->assertNotContains('master', $branches, "playwright {$event} must not use master");
        }
    }
}

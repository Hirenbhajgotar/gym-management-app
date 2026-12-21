<?php

declare(strict_types=1);

/**
 * Shared process runner for the repository's CLI guardrail scripts.
 *
 * @param  array<int, string>  $command
 * @return array{output: string, error: string, exit: int}
 */
function runCliCommand(array $command, ?string $cwd = null): array
{
    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        $cwd,
    );

    if (! is_resource($process)) {
        return [
            'output' => '',
            'error' => 'Could not start command: ' . implode(' ', $command),
            'exit' => 1,
        ];
    }

    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    $error = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    return ['output' => $output, 'error' => $error, 'exit' => $exitCode];
}

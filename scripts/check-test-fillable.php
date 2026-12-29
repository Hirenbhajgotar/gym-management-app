<?php

declare(strict_types=1);

/**
 * Reject non-fillable attributes in newly written Eloquent `::create([...])` test fixtures.
 *
 * Eloquent silently discards non-fillable keys passed to `create()`, which lets
 * a fixture pass while testing the wrong payload (e.g. `meta_template_id` being
 * dropped from a WhatsAppTemplate fixture). A single global
 * `Model::preventSilentlyDiscardingAttributes()` in tests/TestCase.php would
 * break hundreds of legacy fixtures, so this deterministic, diff-scoped check
 * blocks new mistakes while leaving existing tests untouched.
 *
 * Usage:
 *   php scripts/check-test-fillable.php [--base=<ref>] [--root=<dir>]
 *   php scripts/check-test-fillable.php <path>...
 *
 * The default diff is `git diff HEAD`, covering staged and unstaged changes.
 */

/**
 * @param  array<int, string>  $command
 * @return array{output: string, error: string, exit: int}
 */
function checkTestFillableRun(array $command): array
{
    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
    );

    if (! is_resource($process)) {
        return ['output' => '', 'error' => 'Could not start command: ' . implode(' ', $command), 'exit' => 1];
    }

    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    $error = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return ['output' => $output, 'error' => $error, 'exit' => proc_close($process)];
}

/**
 * @param  array<int, string>  $arguments
 * @return array<int, string>
 */
function checkTestFillableDiffCommand(array $arguments, string $root, bool $nameOnly): array
{
    $base = 'HEAD';

    foreach ($arguments as $argument) {
        if (str_starts_with($argument, '--base=')) {
            $base = substr($argument, 7);
        }
    }

    $command = ['git', '-C', $root, 'diff', $nameOnly ? '--name-only' : '-U0', '--diff-filter=ACMR', $base];

    if (! $nameOnly) {
        $command[] = '--';
        $command[] = 'tests';
    }

    return $command;
}

/**
 * @param  array<int, string>  $arguments
 * @return array<int, string>
 */
function checkTestFillableChangedFiles(array $arguments, string $root): array
{
    $result = checkTestFillableRun(checkTestFillableDiffCommand($arguments, $root, true));

    if ($result['exit'] !== 0) {
        fwrite(STDERR, $result['error'] !== '' ? $result['error'] : 'git diff failed.');
        exit(1);
    }

    $files = [];

    foreach (preg_split('/\R/', trim($result['output'])) ?: [] as $file) {
        if ($file !== '' && str_starts_with($file, 'tests/') && str_ends_with($file, 'Test.php')) {
            $files[] = $file;
        }
    }

    return $files;
}

/**
 * @return array<int, int>
 */
function checkTestFillableAddedLines(array $arguments, string $root): array
{
    $result = checkTestFillableRun(checkTestFillableDiffCommand($arguments, $root, false));

    if ($result['exit'] !== 0) {
        return [];
    }

    $added = [];
    $file = null;
    $line = 0;

    foreach (preg_split('/\R/', $result['output']) ?: [] as $row) {
        if (preg_match('/^\+\+\+ "?b\/(.+?)"?$/', $row, $pathMatch) === 1) {
            $file = $pathMatch[1];

            continue;
        }

        if (preg_match('/^@@ -\d+(?:,\d+)? \+(\d+)(?:,\d+)? @@/', $row, $matches) === 1) {
            $line = (int) $matches[1];

            continue;
        }

        if ($file === null || $line === 0) {
            continue;
        }

        if (str_starts_with($row, '+') && ! str_starts_with($row, '+++')) {
            $added[$file][] = $line;
            $line++;
        } elseif (! str_starts_with($row, '-')) {
            $line++;
        }
    }

    return $added;
}

/**
 * @return array<int, string>|null
 */
function checkTestFillableModelFields(string $modelClass): ?array
{
    if (! class_exists($modelClass) || ! is_subclass_of($modelClass, 'Illuminate\\Database\\Eloquent\\Model')) {
        return null;
    }

    $model = (new ReflectionClass($modelClass))->newInstanceWithoutConstructor();

    return $model->getFillable();
}

$arguments = array_slice($argv, 1);
$root = dirname(__DIR__);

foreach ($arguments as $argument) {
    if (str_starts_with($argument, '--root=')) {
        $root = substr($argument, 7);
    }
}

$autoload = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

$explicitPaths = array_values(array_filter(
    $arguments,
    static fn (string $argument): bool => ! str_starts_with($argument, '--'),
));

$isDiffScoped = $explicitPaths === [];
$files = $explicitPaths !== []
    ? $explicitPaths
    : checkTestFillableChangedFiles($arguments, $root);
$addedLines = $isDiffScoped ? checkTestFillableAddedLines($arguments, $root) : [];
$violations = [];

foreach ($files as $relative) {
    $path = is_file($relative) ? $relative : $root . DIRECTORY_SEPARATOR . $relative;
    if (! is_file($path)) {
        continue;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        continue;
    }

    $lineCount = count($lines);

    for ($index = 0; $index < $lineCount; $index++) {
        $lineNumber = $index + 1;

        if ($isDiffScoped && ! in_array($lineNumber, $addedLines[$relative] ?? [], true)) {
            continue;
        }

        if (preg_match('/([A-Z][A-Za-z0-9_]*)::(?:query\(\)->)?(create|firstOrCreate|updateOrCreate|forceCreate)\(\[/', $lines[$index], $matches) !== 1) {
            continue;
        }

        $modelClass = 'App\\Models\\' . $matches[1];
        $method = $matches[2];
        $fillable = checkTestFillableModelFields($modelClass);
        if ($fillable === null) {
            continue;
        }

        $depth = substr_count($lines[$index], '[') - substr_count($lines[$index], ']');

        for ($cursor = $index + 1; $cursor < $lineCount && $depth > 0; $cursor++) {
            $bodyLine = $lines[$cursor];
            $depth += substr_count($bodyLine, '[') - substr_count($bodyLine, ']');

            if (preg_match("/^\s*['\"]([a-zA-Z_][a-zA-Z0-9_]*)['\"]\s*=>/", $bodyLine, $keyMatch) === 1
                && ! in_array($keyMatch[1], $fillable, true)) {
                $violations[] = sprintf(
                    '%s:%d: non-fillable attribute "%s" in %s (use forceFill or a direct assignment)',
                    $relative,
                    $cursor + 1,
                    $keyMatch[1],
                    $modelClass . '::' . $method . '()',
                );
            }
        }
    }
}

if ($violations !== []) {
    foreach ($violations as $violation) {
        fwrite(STDERR, $violation . PHP_EOL);
    }

    exit(1);
}

echo 'No non-fillable test fixtures found.' . PHP_EOL;
exit(0);

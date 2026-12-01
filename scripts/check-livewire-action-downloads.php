<?php

declare(strict_types=1);

/**
 * Rejects binary file responses returned from Filament/Livewire action closures.
 *
 * Livewire serialises an action's return value as JSON. Returning a PDF/CSV byte
 * stream (via download/streamDownload/stream, or raw Storage::...->get() bytes)
 * therefore fails with "Malformed UTF-8 characters". Exports must store the
 * file and send a signed download link via a notification action instead.
 */
$paths = array_slice($argv, 1);
if ($paths === []) {
    $paths = [dirname(__DIR__) . '/app/Filament'];
}

$files = [];
foreach ($paths as $path) {
    if (is_dir($path)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                $files[] = $file->getPathname();
            }
        }
    } elseif (is_file($path)) {
        $files[] = $path;
    }
}

sort($files);

$violations = [];
$forbiddenMethods = ['download', 'streamdownload', 'stream'];

foreach ($files as $file) {
    $tokens = token_get_all((string) file_get_contents($file));
    $flat = [];
    $line = 1;

    foreach ($tokens as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $flat[] = [
            'type' => is_array($token) ? $token[0] : null,
            'text' => $text,
            'line' => $line,
        ];
        $line += substr_count($text, "\n");
    }

    $count = count($flat);
    for ($i = 0; $i < $count - 2; $i++) {
        if (
            $flat[$i]['type'] !== T_OBJECT_OPERATOR
            || $flat[$i + 1]['type'] !== T_STRING
            || $flat[$i + 1]['text'] !== 'action'
            || $flat[$i + 2]['text'] !== '('
        ) {
            continue;
        }

        $start = $i + 2;
        $end = $count - 1;
        $depth = 0;
        for ($j = $start; $j < $count; $j++) {
            if ($flat[$j]['text'] === '(') {
                $depth++;
            } elseif ($flat[$j]['text'] === ')') {
                $depth--;
                if ($depth === 0) {
                    $end = $j;
                    break;
                }
            }

            if (
                $flat[$j]['type'] === T_OBJECT_OPERATOR
                && isset($flat[$j + 1], $flat[$j + 2])
                && $flat[$j + 1]['type'] === T_STRING
                && in_array(strtolower($flat[$j + 1]['text']), $forbiddenMethods, true)
                && $flat[$j + 2]['text'] === '('
            ) {
                $violations[] = sprintf(
                    '%s:%d: forbidden %s() inside a Livewire action; store the file and send a signed download link',
                    $file,
                    $flat[$j + 1]['line'],
                    $flat[$j + 1]['text']
                );
            }
        }

        for ($j = $start; $j < $end; $j++) {
            if (
                $flat[$j]['type'] !== T_STRING
                || strtolower($flat[$j]['text']) !== 'storage'
                || ! isset($flat[$j + 1])
                || $flat[$j + 1]['text'] !== '::'
            ) {
                continue;
            }

            for ($k = $j + 2; $k < $end; $k++) {
                if ($flat[$k]['text'] === ';') {
                    break;
                }

                if (
                    $flat[$k]['type'] === T_OBJECT_OPERATOR
                    && isset($flat[$k + 1], $flat[$k + 2])
                    && $flat[$k + 1]['type'] === T_STRING
                    && strtolower($flat[$k + 1]['text']) === 'get'
                    && $flat[$k + 2]['text'] === '('
                ) {
                    $violations[] = sprintf(
                        '%s:%d: forbidden Storage::...->get() inside a Livewire action; store the file and send a signed download link',
                        $file,
                        $flat[$k + 1]['line']
                    );
                    break;
                }
            }
        }
    }
}

if ($violations !== []) {
    echo implode(PHP_EOL, array_unique($violations)) . PHP_EOL;
    exit(1);
}

echo 'OK: no binary downloads inside Livewire actions' . PHP_EOL;
exit(0);

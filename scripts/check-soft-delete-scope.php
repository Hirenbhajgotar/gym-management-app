<?php

declare(strict_types=1);

/**
 * Reject `withoutGlobalScopes()` calls that silently drop SoftDeletingScope.
 *
 * Calling `withoutGlobalScopes()` with no arguments (or `null`) removes every
 * global scope, including SoftDeletingScope, so soft-deleted rows silently
 * start satisfying queries. Use `withoutGlobalScopesExcept([SoftDeletingScope::class])`
 * to drop tenant scopes while retaining soft-delete filtering, or pass the
 * scopes to drop explicitly when a query deliberately needs retired rows.
 *
 * Usage:
 *   php scripts/check-soft-delete-scope.php [path]...
 */
$paths = array_slice($argv, 1);

if ($paths === []) {
    $paths = [dirname(__DIR__) . '/app'];
}

$files = [];

foreach ($paths as $path) {
    if (is_dir($path)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                $files[] = $file->getPathname();
            }
        }
    } elseif (is_file($path)) {
        $files[] = $path;
    } else {
        fwrite(STDERR, "Path does not exist: {$path}\n");
        exit(1);
    }
}

sort($files);

$violations = [];
$ignoredTokens = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

foreach ($files as $file) {
    $tokens = token_get_all((string) file_get_contents($file));
    $significant = [];
    $line = 1;

    foreach ($tokens as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $type = is_array($token) ? $token[0] : null;
        $tokenLine = $line;
        $line += substr_count($text, "\n");

        if ($type !== null && in_array($type, $ignoredTokens, true)) {
            continue;
        }

        $significant[] = ['type' => $type, 'text' => $text, 'line' => $tokenLine];
    }

    $count = count($significant);

    for ($i = 0; $i < $count - 2; $i++) {
        $operator = $significant[$i]['type'];
        $isObjectOperator = $operator === T_OBJECT_OPERATOR
            || (defined('T_NULLSAFE_OBJECT_OPERATOR') && $operator === T_NULLSAFE_OBJECT_OPERATOR);

        if (
            ! $isObjectOperator
            || $significant[$i + 1]['type'] !== T_STRING
            || $significant[$i + 1]['text'] !== 'withoutGlobalScopes'
            || $significant[$i + 2]['text'] !== '('
        ) {
            continue;
        }

        $depth = 0;
        $arguments = '';

        for ($j = $i + 2; $j < $count; $j++) {
            if ($significant[$j]['text'] === '(') {
                $depth++;

                if ($depth === 1) {
                    continue;
                }
            } elseif ($significant[$j]['text'] === ')') {
                $depth--;

                if ($depth === 0) {
                    break;
                }
            }

            if ($depth >= 1) {
                $arguments .= $significant[$j]['text'];
            }
        }

        $normalised = strtolower($arguments);

        if (! in_array($normalised, ['', 'null'], true)) {
            continue;
        }

        $violations[] = sprintf(
            '%s:%d: withoutGlobalScopes() drops SoftDeletingScope; use withoutGlobalScopesExcept([SoftDeletingScope::class]) or pass explicit scopes',
            str_replace('\\', '/', $file),
            $significant[$i + 1]['line'],
        );
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Unqualified withoutGlobalScopes() call found:\n");
    fwrite(STDERR, implode("\n", $violations) . "\n");
    exit(1);
}

echo "No unqualified withoutGlobalScopes() calls found.\n";
exit(0);

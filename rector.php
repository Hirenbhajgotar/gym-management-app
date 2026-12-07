<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\SetList;
use Rector\Transform\Rector\String_\StringToClassConstantRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\DeclareStrictTypesRector;
use RectorLaravel\Rector\Empty_\EmptyToBlankAndFilledFuncRector;
use RectorLaravel\Rector\FuncCall\RemoveDumpDataDeadCodeRector;
use RectorLaravel\Set\LaravelLevelSetList;
use RectorLaravel\Set\LaravelSetList;
use RectorLaravel\Set\LaravelSetProvider;

return RectorConfig::configure()
    ->withSetProviders(LaravelSetProvider::class)
    ->withComposerBased(laravel: true,
        /** other options */
    )
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/database',
        __DIR__ . '/routes',
        __DIR__ . '/tests',
    ])
    ->withSkip([
        __DIR__ . '/app/Permissions/TeamPermissionRegistrar.php',
        StringToClassConstantRector::class => [
            __DIR__ . '/routes/auth.php',
            __DIR__ . '/tests/Feature/Auth/AuthenticationTest.php',
        ],
    ])
    ->withSets([
        SetList::DEAD_CODE,
        LaravelSetList::LARAVEL_CODE_QUALITY,
        LaravelSetList::LARAVEL_COLLECTION,
        LaravelSetList::LARAVEL_FACTORIES,
        LaravelSetList::LARAVEL_IF_HELPERS,
        LaravelSetList::LARAVEL_TESTING,
        LaravelSetList::LARAVEL_TYPE_DECLARATIONS,
        LaravelSetList::LARAVEL_ARRAYACCESS_TO_METHOD_CALL,
        LaravelSetList::LARAVEL_ARRAY_STR_FUNCTION_TO_STATIC_CALL,
        // LaravelSetList::LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME,
        LaravelSetList::LARAVEL_ELOQUENT_MAGIC_METHOD_TO_QUERY_BUILDER,
        // LaravelSetList::LARAVEL_FACADE_ALIASES_TO_FULL_NAMES,
        LaravelSetList::LARAVEL_LEGACY_FACTORIES_TO_CLASSES,
        // LaravelSetList::LARAVEL_STATIC_TO_INJECTION,
        LaravelLevelSetList::UP_TO_LARAVEL_120,
    ])
    ->withConfiguredRule(RemoveDumpDataDeadCodeRector::class, [
        'dd',
        'dump',
        'var_dump',
    ])
    ->withRules([
        EmptyToBlankAndFilledFuncRector::class,
        DeclareStrictTypesRector::class,
    ])
    // Keep unused imports: both Rector and Pint are prevented from removing them.
    // An agent commonly adds a `use` statement before the reference that needs it,
    // and an editor-run formatter must not delete the not-yet-referenced import in
    // between. Rector is disabled here via `removeUnusedImports: false`; Pint's
    // laravel preset enables `no_unused_imports`, so `pint.json` turns it off
    // explicitly. Missing imports are caught by the phpstan-imports.neon guardrail.
    ->withImportNames(importDocBlockNames: true, importShortClasses: false, removeUnusedImports: false);

<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

// Rector 2 + driftingly/rector-laravel 2.
// Preview: vendor/bin/rector process --dry-run   Apply: vendor/bin/rector process
// Apply as its own commit (never mixed into a feature task), then run the quality gate.
// CI runs the dry-run, so anything listed here must be applied before CI is green.
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withSkip([
        __DIR__.'/bootstrap/cache',
        // Committed migrations may already have run; do not rewrite them.
        __DIR__.'/database/migrations',
    ])
    // PHP-version upgrade rules from composer.json "require.php".
    ->withPhpSets()
    // Laravel upgrade sets matching the installed laravel/framework (rector-laravel).
    ->withComposerBased(laravel: true);

// Stricter, opt-in: uncomment one at a time, apply, commit, repeat.
//    ->withPreparedSets(typeDeclarations: true)
//    ->withPreparedSets(deadCode: true, codeQuality: true)

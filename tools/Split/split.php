<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

/*
 * Checks the monorepo split, and plans the pushes of a release.
 *
 *   php split.phar check
 *   php split.phar plan refs/tags/core/0.1.0
 *
 * `check` reports problems in .github/split.json and the package folders.
 * `plan` checks the release rules for a ref and prints the pushes as a JSON
 * list for the split workflow matrix: `[{"repo", "prefixes", "target"}, ...]`.
 * See Dpi\Graph\Tools\Split\Check and Dpi\Graph\Tools\Split\Plan.
 *
 * Runs from any folder in the monorepo, as split.phar (built by build.php) or
 * as `php tools/Split/split.php`. Needs PHP 8.5 and git, and no Composer
 * packages.
 */

use Dpi\Graph\Tools;

spl_autoload_register(static function (string $class): void {
    $namespace = 'Dpi\\Graph\\Tools\\Split\\';
    if (str_starts_with($class, $namespace)) {
        require __DIR__ . '/src/' . substr($class, strlen($namespace)) . '.php';
    }
});

$fail = static function (string $message): never {
    // GitHub Actions shows `::error::` lines as annotations on the run.
    $prefix = 'true' === getenv('GITHUB_ACTIONS') ? '::error::' : '';
    fwrite(\STDERR, $prefix . str_replace("\n", 'true' === getenv('GITHUB_ACTIONS') ? '%0A' : "\n", $message) . "\n");
    exit(1);
};

$arguments = array_slice($argv ?? [], 1);
$cwd = getcwd();

try {
    $repository = Tools\Split\Command::run(['git', 'rev-parse', '--show-toplevel'], false === $cwd ? '.' : $cwd);
    $map = Tools\Split\SplitMap::load($repository);

    switch ($arguments[0] ?? null) {
        case 'check':
            $errors = Tools\Split\Check::errors($repository, $map);
            if ([] !== $errors) {
                $fail(implode("\n", $errors));
            }
            echo 'Split map OK: ' . count($map->packages()) . " packages.\n";
            break;

        case 'plan':
            $ref = $arguments[1] ?? $fail('Usage: split plan <refs/heads/main|refs/tags/SERIES/VERSION>');
            $pushes = Tools\Split\Plan::pushes($repository, $map, $ref);
            foreach ($pushes as $push) {
                fwrite(\STDERR, sprintf("%s → %s\n", $push['repo'], $push['target']));
            }
            if ([] === $pushes) {
                fwrite(\STDERR, sprintf("Nothing to push for %s.\n", $ref));
            }
            echo json_encode($pushes, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) . "\n";
            break;

        default:
            $fail('Usage: split check | split plan <ref>');
    }
} catch (RuntimeException|JsonException $e) {
    $fail($e->getMessage());
}

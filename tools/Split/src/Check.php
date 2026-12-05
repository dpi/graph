<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tools\Split;

/**
 * Checks that the split map and the package folders agree.
 */
final readonly class Check
{
    /**
     * Test folder names, kept in the split repositories and left out of archives.
     */
    private const array TEST_FOLDERS = [
        'Tests',
        'tests',
    ];

    /**
     * Gets every problem found, as messages.
     *
     * A message is added when:
     *
     * - a composer.json under src/ is not in the split map;
     * - two packages have the same name;
     * - a package folder is part of the split of another package (a nested
     *   folder needs an exclude in the prefixes of the outer package);
     * - a series that takes the version line from a branch alias has packages
     *   with different aliases, or an alias different from the root
     *   composer.json;
     * - a constraint between packages of the split is `*`, a constraint inside
     *   an alias series is not `^<line>` (e.g. `^0.1`), or a constraint on
     *   another series does not allow the current line of that series;
     * - a package has no LICENSE or LICENSE.md;
     * - a test folder (`Tests` or `tests`) is not `export-ignore` in the
     *   package .gitattributes, so the test files would be in Composer
     *   downloads.
     *
     * @return list<string>
     */
    public static function errors(string $repository, SplitMap $map): array
    {
        $errors = [];
        $packages = $map->packages();
        $paths = array_map(static fn (SplitPackage $p): string => $p->path, $packages);

        // composer.json files under src/, tracked or new.
        $found = Command::run(['git', 'ls-files', '--cached', '--others', '--exclude-standard', '--', ':(glob)src/**/composer.json'], $repository)
            |> (static fn (string $out): array => '' === $out ? [] : explode("\n", $out))
            |> (static fn (array $files): array => array_map(dirname(...), $files));
        foreach ($found as $path) {
            if (!\in_array($path, $paths, true)) {
                $errors[] = \sprintf('%s/composer.json is not in %s.', $path, SplitMap::FILE);
            }
        }

        $names = [];
        foreach ($packages as $package) {
            $name = $package->composer->name();
            if (null === $name) {
                $errors[] = \sprintf('%s/composer.json has no name.', $package->path);
            } elseif (isset($names[$name])) {
                $errors[] = \sprintf('%s and %s are both named %s.', $names[$name], $package->path, $name);
            }
            $names[$name ?? ''] = $package->path;
        }

        $lines = self::lines($repository, $map, $errors);

        foreach ($packages as $package) {
            $series = $map->seriesOf($package->composer->name() ?? '');

            foreach ($packages as $outer) {
                if ($outer !== $package && $outer->covers($package->path)) {
                    $errors[] = \sprintf('%s is part of the split of %s. Add an exclude to the prefixes of %s.', $package->path, $outer->path, $outer->path);
                }
            }

            foreach ($package->composer->requirements() as $required => $constraint) {
                $requiredSeries = $map->seriesOf($required);
                if (null === $requiredSeries) {
                    continue;
                }
                $line = $lines[$requiredSeries->name] ?? null;
                if ('*' === trim($constraint)) {
                    $errors[] = \sprintf('%s: %s must not be *.', $package->path, $required);
                } elseif (null === $line) {
                    continue;
                } elseif ($requiredSeries === $series) {
                    $expected = '^' . substr($line, 0, -2);
                    if ($constraint !== $expected) {
                        $errors[] = \sprintf('%s: %s must be %s inside series %s, found %s.', $package->path, $required, $expected, $series->name, $constraint);
                    }
                } else {
                    $pattern = '/^\^' . preg_quote(substr($line, 0, -2), '/') . '(\.\d+)*$/';
                    if (!array_any(explode('||', $constraint), static fn (string $part): bool => 1 === preg_match($pattern, trim($part)))) {
                        $errors[] = \sprintf('%s: %s %s does not allow the current %s line.', $package->path, $required, $constraint, $line);
                    }
                }
            }

            $folder = $repository . '/' . $package->path;
            if (!is_file($folder . '/LICENSE') && !is_file($folder . '/LICENSE.md')) {
                $errors[] = \sprintf('%s has no LICENSE or LICENSE.md.', $package->path);
            }
            $attributes = is_file($folder . '/.gitattributes') ? (string) file_get_contents($folder . '/.gitattributes') : '';
            // Folder names from scandir(), as is_dir() ignores case on some file systems.
            $entries = scandir($folder);
            foreach (array_intersect(false === $entries ? [] : $entries, self::TEST_FOLDERS) as $tests) {
                if (is_dir($folder . '/' . $tests) && 1 !== preg_match('#^/' . $tests . '/?\s+export-ignore\s*$#m', $attributes)) {
                    $errors[] = \sprintf('%s/.gitattributes needs `/%s export-ignore`.', $package->path, $tests);
                }
            }
        }

        return $errors;
    }

    /**
     * Gets the version line of each series, e.g. `0.1.x`, keyed by series name.
     *
     * A series without a valid line is left out, and the problem is added to
     * $errors.
     *
     * @param list<string> $errors
     *
     * @return array<string, string>
     */
    private static function lines(string $repository, SplitMap $map, array &$errors): array
    {
        $root = ComposerFile::read($repository . '/composer.json');
        $lines = [];
        foreach ($map->series as $series) {
            if (Series::isLine($series->branch)) {
                $lines[$series->name] = $series->branch;
                continue;
            }
            $branch = 'dev-' . $series->branch;
            $aliases = [];
            foreach ($series->packages as $package) {
                $aliases[$package->path] = $package->composer->branchAlias($branch);
            }
            $distinct = array_values(array_unique(array_map(strval(...), $aliases)));
            if (1 !== \count($distinct) || '' === $distinct[0]) {
                $errors[] = \sprintf('Series %s: every package needs the same %s branch alias, found %s.', $series->name, $branch, json_encode($aliases, \JSON_UNESCAPED_SLASHES));
                continue;
            }
            if ($root->branchAlias($branch) !== $distinct[0]) {
                $errors[] = \sprintf('Series %s: the root composer.json %s branch alias must be %s.', $series->name, $branch, $distinct[0]);
            }
            try {
                $lines[$series->name] = $series->line();
            } catch (\RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }

        return $lines;
    }
}

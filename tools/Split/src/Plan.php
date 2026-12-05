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
 * Works out which packages to push for a monorepo ref, and where to.
 */
final readonly class Plan
{
    /**
     * The monorepo branch that is split. Other branches are not split.
     */
    public const string MAIN = 'main';

    /**
     * Gets the pushes for a monorepo ref, after checking the release rules.
     *
     * A push to main is pushed to the series branch of every package, e.g.
     * `main` for core and `5.x` for auditfiles. A tag `<series>/<version>` is
     * pushed as `<version>` to the packages of that series only, after these
     * checks:
     *
     * - the tag is `<series>/X.Y.Z`, with an optional -alphaN, -betaN or -rcN
     *   suffix;
     * - the tagged commit is on main;
     * - the version is in the version line of the series, e.g. 0.1.* for the
     *   `0.1.x` line;
     * - Check finds no problems in the tagged commit.
     *
     * The tagged commit must be checked out, as the split map and composer.json
     * files are read from the working tree.
     *
     * @param string $ref
     *   the monorepo ref, e.g. `refs/heads/main` or `refs/tags/core/0.1.0`
     *
     * @return list<array{repo: string, prefixes: string, target: string}>
     *   one entry per push: the GitHub repository, the splitsh-lite prefixes
     *   separated by spaces, and the ref to push to
     *
     * @throws \RuntimeException
     *   when the ref breaks a release rule
     */
    public static function pushes(string $repository, SplitMap $map, string $ref): array
    {
        if (!Command::succeeds(['git', 'rev-parse', '--verify', '--quiet', $ref . '^{commit}'], $repository)) {
            throw new \RuntimeException(\sprintf('%s does not exist.', $ref));
        }

        if (str_starts_with($ref, 'refs/heads/')) {
            if ('refs/heads/' . self::MAIN !== $ref) {
                return [];
            }
            $pushes = [];
            foreach ($map->series as $series) {
                foreach ($series->packages as $package) {
                    $pushes[] = self::push($package, 'refs/heads/' . $series->branch);
                }
            }

            return $pushes;
        }

        if (!str_starts_with($ref, 'refs/tags/')) {
            throw new \RuntimeException(\sprintf('%s is not a branch or tag ref.', $ref));
        }
        $tag = ReleaseTag::parse(substr($ref, \strlen('refs/tags/')));
        $series = $map->seriesNamed($tag->series);

        $onMain = array_any(
            ['refs/remotes/origin/' . self::MAIN, 'refs/heads/' . self::MAIN],
            static fn (string $main): bool => Command::succeeds(['git', 'rev-parse', '--verify', '--quiet', $main], $repository)
                && Command::succeeds(['git', 'merge-base', '--is-ancestor', $ref, $main], $repository),
        );
        if (!$onMain) {
            throw new \RuntimeException(\sprintf('%s is not on %s.', $ref, self::MAIN));
        }

        $line = $series->line();
        if (!$tag->isInLine($line)) {
            throw new \RuntimeException(\sprintf('Version %s is not in the %s line of series %s.', $tag->version, $line, $series->name));
        }

        $errors = Check::errors($repository, $map);
        if ([] !== $errors) {
            throw new \RuntimeException(\sprintf("%s fails the split check:\n%s", $ref, implode("\n", $errors)));
        }

        return array_map(static fn (SplitPackage $package): array => self::push($package, 'refs/tags/' . $tag->version), $series->packages);
    }

    /**
     * @return array{repo: string, prefixes: string, target: string}
     */
    private static function push(SplitPackage $package, string $target): array
    {
        return [
            'repo' => $package->repo,
            'prefixes' => implode(' ', $package->prefixes),
            'target' => $target,
        ];
    }
}

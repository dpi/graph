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
 * Packages that share one version and one tag prefix.
 *
 * The series name is the tag prefix: tag `core/0.1.0` releases version 0.1.0
 * of every package in the `core` series. A push to main is pushed to the
 * series branch in each split repository, e.g. `main` or `5.x`.
 */
final readonly class Series
{
    /**
     * @param list<SplitPackage> $packages
     */
    private function __construct(
        public string $name,
        public string $branch,
        public array $packages,
    ) {
    }

    /**
     * Creates a series from an entry of the split map.
     *
     * @param array<mixed> $entry
     *   the entry: `branch`, and `packages` keyed by folder
     */
    public static function fromMap(string $repository, string $name, array $entry): self
    {
        $branch = $entry['branch'] ?? null;
        $packages = $entry['packages'] ?? null;
        if (!\is_string($branch) || 1 !== preg_match('#^[\w.-]+$#', $branch) || !\is_array($packages) || [] === $packages) {
            throw new \RuntimeException(\sprintf('%s: series %s needs `branch` and `packages`.', SplitMap::FILE, $name));
        }

        $list = [];
        foreach ($packages as $path => $package) {
            if (!\is_string($path) || !\is_array($package)) {
                throw new \RuntimeException(\sprintf('%s: series %s has an invalid package entry.', SplitMap::FILE, $name));
            }
            $list[] = SplitPackage::fromMap($repository, $path, $package);
        }

        return new self(
            name: $name,
            branch: $branch,
            packages: $list,
        );
    }

    /**
     * Gets the version line of the series, e.g. `0.1.x` or `5.x`.
     *
     * A branch named like a version line (`5.x`) is the line itself. Any other
     * branch (`main`) takes the line from the branch alias of the first
     * package, e.g. `dev-main: 0.1.x-dev` is the `0.1.x` line.
     */
    public function line(): string
    {
        if (self::isLine($this->branch)) {
            return $this->branch;
        }

        $composer = $this->packages[0]->composer;
        $alias = $composer->branchAlias('dev-' . $this->branch);
        $line = null === $alias ? null : preg_replace('/-dev$/', '', $alias);
        if (null === $line || !self::isLine($line)) {
            throw new \RuntimeException(\sprintf('%s needs a branch alias for dev-%s, e.g. 0.1.x-dev.', $composer->file, $this->branch));
        }

        return $line;
    }

    /**
     * Checks whether a name is a version line such as `5.x` or `0.1.x`.
     */
    public static function isLine(string $name): bool
    {
        return 1 === preg_match('/^\d+(\.\d+)*\.x$/', $name);
    }
}

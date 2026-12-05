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
 * The package folders to split, grouped by series, from `.github/split.json`.
 */
final readonly class SplitMap
{
    public const string FILE = '.github/split.json';

    /**
     * @param array<string, Series> $series
     */
    private function __construct(
        public array $series,
    ) {
    }

    /**
     * Reads `.github/split.json` and the composer.json of each package.
     */
    public static function load(string $repository): self
    {
        $file = $repository . '/' . self::FILE;
        $contents = is_file($file) ? file_get_contents($file) : false;
        if (false === $contents) {
            throw new \RuntimeException(\sprintf('%s could not be read.', self::FILE));
        }
        try {
            $entries = json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(\sprintf('%s is not valid JSON: %s.', self::FILE, $e->getMessage()), previous: $e);
        }
        if (!\is_array($entries) || [] === $entries) {
            throw new \RuntimeException(\sprintf('%s is not a JSON object of series.', self::FILE));
        }

        $series = [];
        foreach ($entries as $name => $entry) {
            if (!\is_string($name) || 1 !== preg_match('/^[a-z0-9-]+$/', $name) || !\is_array($entry)) {
                throw new \RuntimeException(\sprintf('%s: series names are lower case letters, digits and hyphens.', self::FILE));
            }
            $series[$name] = Series::fromMap($repository, $name, $entry);
        }

        return new self(series: $series);
    }

    /**
     * Gets a series by name.
     */
    public function seriesNamed(string $name): Series
    {
        return $this->series[$name] ?? throw new \RuntimeException(\sprintf('%s has no series %s.', self::FILE, $name));
    }

    /**
     * Gets every package of every series.
     *
     * @return list<SplitPackage>
     */
    public function packages(): array
    {
        return array_merge(...array_values(array_map(static fn (Series $series): array => $series->packages, $this->series)));
    }

    /**
     * Gets the series that contains a package name, e.g. `dpi/graph-core`.
     */
    public function seriesOf(string $package): ?Series
    {
        return array_find($this->series, static fn (Series $series): bool => array_any($series->packages, static fn (SplitPackage $p): bool => $p->composer->name() === $package));
    }
}

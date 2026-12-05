<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

/**
 * Filters file system paths with glob patterns (fnmatch()): an include list, an
 * exclude list, or both.
 *
 * With no patterns, the filter includes every file. The empty filter is the
 * default for LocalFileSystem and FlysystemFileSystem.
 *
 * A pattern matches the whole path, relative to the file system root, and `*`
 * also matches `/`. The filter checks the file first, then each parent
 * directory, and the first matching pattern decides.
 */
final readonly class FileFilter implements FileFilterInterface
{
    /**
     * The characters that make a pattern a glob instead of a plain path.
     *
     * A pattern without these characters matches one path (plus everything
     * inside, when the path is a directory).
     */
    public const WILDCARDS = '*?[';

    /**
     * @var list<array{string, bool}>
     *   each normalised pattern, and whether the pattern includes (true) or
     *   excludes (false)
     */
    private array $patterns;

    /**
     * @var array<string, bool>
     *   patterns without a wildcard, keyed by key() => whether the pattern
     *   includes
     */
    private array $paths;

    /**
     * @var list<string>
     *   the keys of include patterns without a wildcard
     */
    private array $includedPaths;

    /**
     * @var list<string>
     *   exclude patterns where the only wildcard is a leading `*`, such as
     *   `*.php`, stored as the text after the `*`
     */
    private array $excludedSuffixes;

    /**
     * @var list<string>
     *   the keys of other exclude patterns with a wildcard
     */
    private array $excludedGlobs;

    /**
     * @var list<string>
     *   the keys of include patterns with a wildcard
     */
    private array $includedGlobs;

    private bool $onlyIncluded;

    /**
     * @param iterable<string> $include
     *   patterns for the paths to include, relative to the file system root;
     *   empty to include every path that is not excluded
     * @param iterable<string> $exclude
     *   patterns for the paths to exclude, in the same format as $include
     * @param bool $caseSensitive
     *   whether patterns are case-sensitive
     *
     * @throws \InvalidArgumentException
     *   when a pattern is empty, or climbs above the root with `..`
     */
    public function __construct(
        iterable $include = [],
        iterable $exclude = [],
        private bool $caseSensitive = true,
    ) {
        // Keyed by key(), so a pattern in both lists is excluded, at the
        // position of the first occurrence.
        $patterns = [];
        foreach ([[$include, true], [$exclude, false]] as [$listed, $included]) {
            foreach ($listed as $pattern) {
                $pattern = FileUri::normalise($pattern);
                $key = $this->key($pattern);
                $patterns[$key] = [$patterns[$key][0] ?? $pattern, $included];
            }
        }
        $patterns = array_values($patterns);

        $paths = $includedPaths = $excludedSuffixes = $excludedGlobs = $includedGlobs = [];
        foreach ($patterns as [$pattern, $included]) {
            $key = $this->key($pattern);
            $wildcard = strcspn($key, self::WILDCARDS);
            if (strlen($key) === $wildcard) {
                $paths[$key] = $included;
                if ($included) {
                    $includedPaths[] = $key;
                }
            } elseif ($included) {
                $includedGlobs[] = $key;
            } elseif (0 === $wildcard && '*' === $key[0] && strlen($key) - 1 === strcspn($key, self::WILDCARDS, 1)) {
                $excludedSuffixes[] = substr($key, 1);
            } else {
                $excludedGlobs[] = $key;
            }
        }
        $this->patterns = $patterns;
        $this->paths = $paths;
        $this->includedPaths = $includedPaths;
        $this->excludedSuffixes = $excludedSuffixes;
        $this->excludedGlobs = $excludedGlobs;
        $this->includedGlobs = $includedGlobs;
        $this->onlyIncluded = [] !== $include;
    }

    public function includes(string $path): bool
    {
        return $this->decide($path) ?? !$this->onlyIncluded;
    }

    public function enters(string $directory): bool
    {
        return match ($this->decide($directory)) {
            true => true,
            false => $this->includesPathInside($directory),
            null => !$this->onlyIncluded || [] !== $this->includedGlobs || $this->includesPathInside($directory),
        };
    }

    /**
     * @return \Generator<string, bool>
     *   pattern => whether the pattern includes
     */
    public function getIterator(): \Generator
    {
        foreach ($this->patterns as [$pattern, $included]) {
            yield $pattern => $included;
        }
    }

    /**
     * Decides whether the patterns include a path (true) or exclude the path
     * (false).
     *
     * The check starts at the path, then checks each parent directory. Returns
     * null when no pattern matches.
     */
    private function decide(string $path): ?bool
    {
        $globIncluded = false;
        for ($at = $this->key($path); '' !== $at && '.' !== $at; $at = dirname($at)) {
            $listed = $this->paths[$at] ?? null;
            if (false === $listed || $this->excludedByGlob($at)) {
                return false;
            }
            if (true === $listed) {
                return true;
            }
            $globIncluded = $globIncluded || $this->matchesAny($this->includedGlobs, $at);
        }

        return $globIncluded ? true : null;
    }

    private function excludedByGlob(string $path): bool
    {
        foreach ($this->excludedSuffixes as $suffix) {
            if (str_ends_with($path, $suffix)) {
                return true;
            }
        }

        return $this->matchesAny($this->excludedGlobs, $path);
    }

    /**
     * @param list<string> $globs
     */
    private function matchesAny(array $globs, string $path): bool
    {
        foreach ($globs as $glob) {
            if (fnmatch($glob, $path, \FNM_NOESCAPE)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an include pattern without a wildcard is a path inside
     * $directory.
     *
     * If true, a listing must enter the directory to find the path.
     */
    private function includesPathInside(string $directory): bool
    {
        $inside = $this->key($directory) . '/';
        foreach ($this->includedPaths as $path) {
            if (str_starts_with($path, $inside)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A pattern or path in the form the filter compares: lower case when the
     * filter is not case-sensitive.
     */
    private function key(string $path): string
    {
        return $this->caseSensitive ? $path : strtolower($path);
    }
}

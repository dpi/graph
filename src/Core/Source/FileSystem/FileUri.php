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
 * A file location: a scheme (the file system, such as `uploads`, `storage` or
 * `s3`) and a path within the scheme, as in `uploads://2026/hero.jpg`.
 *
 * The path is normalised, so the same file always has the same uri. A
 * normalised path has `/` between segments, no leading or trailing `/`, and no
 * empty, `.` or `..` segments.
 */
final readonly class FileUri implements \Stringable
{
    private const SCHEME = '/^[a-z][a-z0-9+.-]*$/i';

    public string $path;

    /**
     * @throws \InvalidArgumentException
     *   when the scheme is not valid, or the path is empty, contains a NUL byte
     *   or climbs above the root with `..`
     */
    public function __construct(
        public string $scheme,
        string $path,
    ) {
        self::checkScheme($scheme);
        $this->path = self::normalise($path);
    }

    /**
     * Checks that a scheme is a letter then letters, digits, `+`, `.` or `-`.
     *
     * @throws \InvalidArgumentException
     *   when the scheme is not valid
     */
    public static function checkScheme(string $scheme): void
    {
        if (1 !== preg_match(self::SCHEME, $scheme)) {
            throw new \InvalidArgumentException(sprintf('A scheme is a letter then letters, digits, "+", "." or "-", got "%s"', $scheme));
        }
    }

    /**
     * Normalises a path within a scheme: `/` between segments, no leading or
     * trailing `/`, and no empty, `.` or `..` segments.
     *
     * @throws \InvalidArgumentException
     *   when the path is empty, contains a NUL byte, or climbs above the root
     *   with `..`
     */
    public static function normalise(string $path): string
    {
        // File system functions reject a path with a NUL byte.
        if (str_contains($path, "\0")) {
            throw new \InvalidArgumentException(sprintf('A file path may not contain a NUL byte, got "%s"', addcslashes($path, "\0")));
        }
        $segments = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ('..' === $segment) {
                throw new \InvalidArgumentException(sprintf('A file path may not climb out of its scheme, got "%s"', $path));
            }
            if ('' !== $segment && '.' !== $segment) {
                $segments[] = $segment;
            }
        }
        if ([] === $segments) {
            throw new \InvalidArgumentException(sprintf('A file path is not empty, got "%s"', $path));
        }

        return implode('/', $segments);
    }

    /**
     * @throws \InvalidArgumentException
     *   when the uri is not `scheme://path`
     */
    public static function parse(string $uri): self
    {
        $parts = explode('://', $uri, 2);
        if (2 !== count($parts)) {
            throw new \InvalidArgumentException(sprintf('A file uri is scheme://path, got "%s"', $uri));
        }

        return new self(
            scheme: $parts[0],
            path: $parts[1],
        );
    }

    /**
     * The directory of the path, within the scheme: `2026` for
     * `uploads://2026/hero.jpg`.
     *
     * Empty for a file at the scheme root.
     */
    public function directory(): string
    {
        $slash = strrpos($this->path, '/');

        return false === $slash ? '' : substr($this->path, 0, $slash);
    }

    public function __toString(): string
    {
        return $this->scheme . '://' . $this->path;
    }
}

<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * A directory on a local disk as one scheme, such as `uploads`.
 *
 * The file nodes are LocalFileNode objects.
 *
 * Symbolic links to directories are not followed, and unreadable directories
 * are skipped. A FileFilterInterface can exclude paths.
 */
final readonly class LocalFileSystem implements FileSystemInterface
{
    private string $root;

    /**
     * @param string $root
     *   the root directory of the scheme
     * @param FileFilterInterface $filter
     *   the paths to list, relative to $root
     */
    public function __construct(
        private string $scheme,
        string $root,
        private FileIds $ids,
        private FileFilterInterface $filter = new FileFilter(),
    ) {
        FileUri::checkScheme($scheme);
        $this->root = rtrim($root, '/\\');
    }

    public function scheme(): string
    {
        return $this->scheme;
    }

    /**
     * @return \Generator<FileInfo>
     */
    public function files(): \Generator
    {
        if (!is_dir($this->root)) {
            return;
        }
        $files = Finder::create()
            ->files()
            ->in($this->root)
            ->ignoreDotFiles(false)
            ->ignoreVCS(false)
            ->ignoreUnreadableDirs()
            // Prune directories that the filter does not enter.
            ->filter(fn (SplFileInfo $file): bool => $file->isDir() ? $this->filter->enters(self::path($file)) : $this->filter->includes(self::path($file)), prune: true);
        foreach ($files as $file) {
            yield new FileInfo(new FileUri($this->scheme, self::path($file)), (int) $file->getSize(), (int) $file->getMTime());
        }
    }

    public function file(FileUri $uri): ?FileInfo
    {
        $this->check($uri);
        $file = new \SplFileInfo(Path::join($this->root, $uri->path));

        return $file->isFile() && $this->filter->includes($uri->path) ? new FileInfo($uri, (int) $file->getSize(), (int) $file->getMTime()) : null;
    }

    public function node(FileUri $uri): LocalFileNode
    {
        $this->check($uri);

        return LocalFileNode::create($uri, $this->ids);
    }

    /**
     * Gets the path of a listed file, relative to the root, with `/` between
     * segments.
     */
    private static function path(SplFileInfo $file): string
    {
        return Path::normalize($file->getRelativePathname());
    }

    private function check(FileUri $uri): void
    {
        if ($uri->scheme !== $this->scheme) {
            throw new \InvalidArgumentException(sprintf('The %s file system has no "%s"', $this->scheme, $uri));
        }
    }
}

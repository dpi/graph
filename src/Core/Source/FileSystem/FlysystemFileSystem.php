<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemReader;
use League\Flysystem\UnableToRetrieveMetadata;

/**
 * A Flysystem v3 file system as one scheme, such as an S3 bucket.
 *
 * The file nodes are FlysystemFileNode objects.
 *
 * files() makes one recursive listing. When the listing fails, files() throws
 * instead of returning an empty list, because an empty list would mark every
 * file as missing. A FileFilterInterface can exclude paths.
 */
final readonly class FlysystemFileSystem implements FileSystemInterface
{
    /**
     * @param FileFilterInterface $filter
     *   the paths to list, relative to the file system root
     */
    public function __construct(
        private string $scheme,
        private FilesystemReader $filesystem,
        private FileIds $ids,
        private FileFilterInterface $filter = new FileFilter(),
    ) {
        FileUri::checkScheme($scheme);
    }

    public function scheme(): string
    {
        return $this->scheme;
    }

    /**
     * @return \Generator<FileInfo>
     *
     * @throws FilesystemException
     *   when the file system cannot be listed
     */
    public function files(): \Generator
    {
        foreach ($this->filesystem->listContents('', FilesystemReader::LIST_DEEP) as $item) {
            if (!$item instanceof FileAttributes || !$this->filter->includes($item->path())) {
                continue;
            }
            $uri = new FileUri($this->scheme, $item->path());

            yield new FileInfo(
                $uri,
                $item->fileSize() ?? $this->filesystem->fileSize($uri->path),
                $item->lastModified() ?? $this->filesystem->lastModified($uri->path),
            );
        }
    }

    /**
     * @throws FilesystemException
     *   when the file system cannot be reached
     */
    public function file(FileUri $uri): ?FileInfo
    {
        $this->check($uri);
        if (!$this->filter->includes($uri->path)) {
            return null;
        }
        try {
            return new FileInfo($uri, $this->filesystem->fileSize($uri->path), $this->filesystem->lastModified($uri->path));
        } catch (UnableToRetrieveMetadata $e) {
            // The file is missing or the file system is unreachable. Only an
            // unreachable file system is an error.
            if (!$this->filesystem->fileExists($uri->path)) {
                return null;
            }
            throw $e;
        }
    }

    public function node(FileUri $uri): FlysystemFileNode
    {
        $this->check($uri);

        return FlysystemFileNode::create($uri, $this->ids);
    }

    private function check(FileUri $uri): void
    {
        if ($uri->scheme !== $this->scheme) {
            throw new \InvalidArgumentException(sprintf('The %s file system has no "%s"', $this->scheme, $uri));
        }
    }
}

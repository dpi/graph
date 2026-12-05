<?php

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

/**
 * File system data about one file.
 */
final readonly class FileInfo
{
    /**
     * @param int $size
     *   the file size in bytes
     * @param int $modified
     *   the last change time, as a Unix timestamp
     */
    public function __construct(
        public FileUri $uri,
        public int $size,
        public int $modified,
    ) {
    }
}

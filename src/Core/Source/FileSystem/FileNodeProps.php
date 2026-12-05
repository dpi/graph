<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

use Dpi\Graph\Props;

/**
 * The properties of a file node (FileNodeInterface):
 * - the `fileSystem` that holds the file, such as `local-file`;
 * - the file uri, as `scheme`, `path` and `uri`;
 * - the `directory` of the path (FileUri::directory()), so a store can select
 *   the files in one directory;
 * - `present`, `size` and `modified`, when the file system found the file.
 *
 * To read file node props from the graph, use of():
 * `FileNodeProps::of($props)->uri`.
 */
final class FileNodeProps implements Props\NodePropsInterface
{
    use Props\NodePropsTrait;

    /**
     * The file location, built from `scheme` and `path`.
     *
     * Null when the props have no `scheme` and `path`.
     *
     * @throws \InvalidArgumentException
     *   when `scheme` or `path` is not valid in a uri
     */
    public ?FileUri $uri {
        get {
            $scheme = $this->string('scheme');
            $path = $this->string('path');

            return null === $scheme || null === $path ? null : new FileUri($scheme, $path);
        }
    }

    /**
     * The directory of the file path, within the scheme (FileUri::directory()).
     *
     * Empty for a file at the scheme root.
     */
    public ?string $directory {
        get => $this->string('directory');
    }

    /**
     * True when the file system found the file.
     *
     * Null otherwise. Never false (see FileNodeInterface).
     */
    public ?bool $present {
        get => $this->bool(FileNodeInterface::PRESENT);
    }

    /**
     * The file size in bytes, when the file system found the file.
     */
    public ?int $size {
        get => $this->int('size');
    }

    /**
     * The last change time, as a Unix timestamp, when the file system found the
     * file.
     */
    public ?int $modified {
        get => $this->int('modified');
    }

    /**
     * Builds the props for a file node from the file system $fileSystem,
     * including the file system data.
     *
     * @param FileInfo|null $file
     *   null when no file system checked for the file, and the file is only
     *   known from a link
     */
    public static function forFile(string $fileSystem, FileUri $uri, ?FileInfo $file = null): self
    {
        $props = [
            'fileSystem' => $fileSystem,
            'scheme' => $uri->scheme,
            'path' => $uri->path,
            'uri' => (string) $uri,
            'directory' => $uri->directory(),
        ];
        if (null !== $file) {
            $props[FileNodeInterface::PRESENT] = true;
            $props['size'] = $file->size;
            $props['modified'] = $file->modified;
        }

        return new self(values: $props);
    }
}

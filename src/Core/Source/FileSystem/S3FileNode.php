<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A file in an S3 bucket (S3FileSystem) as a graph node.
 *
 * The node id is `file:s3:scheme:hash`, such as `file:s3:uploads:9b1d…`: the
 * scheme, then the hash of the file uri (see FileIds). So the id does not
 * reveal the path, nor the bucket and key prefix.
 *
 * The node properties are `fileSystem` (`s3-file`), `scheme`, `path`,
 * `uri` and `directory`. When the file system found the file, the properties
 * also have `present`, the `size` in bytes, and the `modified` time. A node
 * read from the graph (fromStored()) gets the uri from the properties, because
 * the uri cannot be read from the id.
 */
final readonly class S3FileNode implements FileNodeInterface, \Stringable
{
    public const PREFIX = 'file:s3:';

    /**
     * The node `fileSystem` property.
     */
    public const FILE_SYSTEM = 's3-file';

    private function __construct(
        private Id\NodeId $id,
        private FileUri $uri,
    ) {
    }

    /**
     * The node for the file at $uri, even when the file does not exist.
     */
    public static function create(FileUri $uri, FileIds $ids): self
    {
        return new self(
            id: Id\NodeId::of(self::PREFIX . $uri->scheme . ':' . $ids->hash($uri)),
            uri: $uri,
        );
    }

    /**
     * Whether a stored node is an S3 file node.
     */
    public static function applies(Id\NodeId $id, Props\NodePropsInterface $props): bool
    {
        return str_starts_with($id->value, self::PREFIX);
    }

    /**
     * @throws \InvalidArgumentException
     *   when the stored node is not an S3 file node, or has no `scheme`
     *   and `path`
     */
    public static function fromStored(Id\NodeId $id, Props\NodePropsInterface $props): static
    {
        if (!self::applies($id, $props)) {
            throw new \InvalidArgumentException(sprintf('An S3 file node is %sscheme:hash, got "%s"', self::PREFIX, $id->value));
        }
        $uri = FileNodeProps::of($props)->uri;
        if (null === $uri) {
            throw new \InvalidArgumentException(sprintf('The S3 file node "%s" has no scheme and path', $id->value));
        }

        return new self(
            id: $id,
            uri: $uri,
        );
    }

    public function id(): Id\NodeId
    {
        return $this->id;
    }

    public function uri(): FileUri
    {
        return $this->uri;
    }

    public function props(?FileInfo $file = null): FileNodeProps
    {
        return FileNodeProps::forFile(self::FILE_SYSTEM, $this->uri, $file);
    }

    public function __toString(): string
    {
        return $this->id->value;
    }
}

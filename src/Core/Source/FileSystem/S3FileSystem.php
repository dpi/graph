<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

use Aws\Exception\AwsException;
use Aws\ResultInterface;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3ClientInterface;

/**
 * An S3 bucket, or a key prefix in a bucket, as one scheme.
 *
 * The file nodes are S3FileNode objects. A file path is the object key without
 * the prefix: with the prefix `uploads`, the key `uploads/2026/hero.jpg` is
 * `scheme://2026/hero.jpg`.
 *
 * files() lists the objects under the prefix, a request per thousand objects.
 * Keys ending in `/` (folder markers) are skipped, and so are keys that are
 * not a normalised path (FileUri::normalise()), such as `a//b`, because no uri
 * finds those keys. When the listing fails, files() throws instead of
 * returning an empty list, because an empty list would mark every file as
 * missing. A FileFilterInterface can exclude paths.
 */
final readonly class S3FileSystem implements FileSystemInterface
{
    /**
     * The key prefix, without a leading or trailing `/`.
     */
    private string $prefix;

    /**
     * @param string $prefix
     *   the key prefix of the files in the bucket, such as `uploads` or
     *   `site/uploads`; empty for the whole bucket
     * @param FileFilterInterface $filter
     *   the paths to list, relative to the prefix
     */
    public function __construct(
        private string $scheme,
        private S3ClientInterface $client,
        private string $bucket,
        private FileIds $ids,
        string $prefix = '',
        private FileFilterInterface $filter = new FileFilter(),
    ) {
        FileUri::checkScheme($scheme);
        $this->prefix = trim(str_replace('\\', '/', $prefix), '/');
    }

    public function scheme(): string
    {
        return $this->scheme;
    }

    /**
     * @return \Generator<FileInfo>
     *
     * @throws AwsException
     *   when the bucket cannot be listed
     * @throws \UnexpectedValueException
     *   when an object in the listing has no size or modified time
     */
    public function files(): \Generator
    {
        $args = ['Bucket' => $this->bucket];
        if ('' !== $this->prefix) {
            $args['Prefix'] = $this->prefix . '/';
        }
        foreach ($this->client->getPaginator('ListObjectsV2', $args) as $page) {
            $objects = $page instanceof ResultInterface ? $page->get('Contents') : null;
            foreach (is_array($objects) ? $objects : [] as $object) {
                if (!is_array($object) || !is_string($object['Key'] ?? null)) {
                    continue;
                }
                $path = $this->path($object['Key']);
                if (null === $path || !$this->filter->includes($path)) {
                    continue;
                }

                yield self::info(new FileUri($this->scheme, $path), $object['Size'] ?? null, $object['LastModified'] ?? null);
            }
        }
    }

    /**
     * @throws AwsException
     *   when the bucket cannot be reached, or refuses the request
     * @throws \UnexpectedValueException
     *   when the object has no size or modified time
     */
    public function file(FileUri $uri): ?FileInfo
    {
        $this->check($uri);
        if (!$this->filter->includes($uri->path)) {
            return null;
        }
        try {
            $result = $this->client->headObject([
                'Bucket' => $this->bucket,
                'Key' => $this->key($uri->path),
            ]);
        } catch (S3Exception $e) {
            // Only a missing object is no file. An unreachable bucket, or a
            // refused request, is an error.
            if (404 === $e->getStatusCode() || in_array($e->getAwsErrorCode(), ['NotFound', 'NoSuchKey'], true)) {
                return null;
            }
            throw $e;
        }

        return self::info($uri, $result->get('ContentLength'), $result->get('LastModified'));
    }

    public function node(FileUri $uri): S3FileNode
    {
        $this->check($uri);

        return S3FileNode::create($uri, $this->ids);
    }

    private function check(FileUri $uri): void
    {
        if ($uri->scheme !== $this->scheme) {
            throw new \InvalidArgumentException(sprintf('The %s file system has no "%s"', $this->scheme, $uri));
        }
    }

    /**
     * Gets the object key of a path.
     */
    private function key(string $path): string
    {
        return '' === $this->prefix ? $path : $this->prefix . '/' . $path;
    }

    /**
     * Gets the path of an object key, relative to the prefix.
     *
     * Null for a folder marker, a key outside the prefix, and a key that is not
     * a normalised path.
     */
    private function path(string $key): ?string
    {
        if (str_ends_with($key, '/')) {
            return null;
        }
        if ('' !== $this->prefix) {
            if (!str_starts_with($key, $this->prefix . '/')) {
                return null;
            }
            $key = substr($key, strlen($this->prefix) + 1);
        }
        try {
            return FileUri::normalise($key) === $key ? $key : null;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @throws \UnexpectedValueException
     *   when $size is not a number of bytes, or $modified is not a time
     */
    private static function info(FileUri $uri, mixed $size, mixed $modified): FileInfo
    {
        if (!is_int($size) && !(is_string($size) && ctype_digit($size))) {
            throw new \UnexpectedValueException(sprintf('S3 gave no size for "%s"', $uri));
        }
        if (!$modified instanceof \DateTimeInterface) {
            throw new \UnexpectedValueException(sprintf('S3 gave no modified time for "%s"', $uri));
        }

        return new FileInfo($uri, (int) $size, $modified->getTimestamp());
    }
}

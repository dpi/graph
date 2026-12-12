<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\File;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\StreamWrapper\StreamWrapperInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\s3fs\StreamWrapper\S3fsStream;

/**
 * The schemes that the S3 File System module (drupal/s3fs) stores in a bucket.
 *
 * Each scheme with an s3fs stream wrapper has a key prefix in the bucket, as
 * s3fs stores the files:
 *
 * - `s3`: the root folder (`root_folder`), or the whole bucket
 * - `public`, when s3fs stores the public files (the `s3fs.use_s3_for_public`
 *   setting): the public folder in the root folder, `s3fs-public` by default
 * - `private`, when s3fs stores the private files (`s3fs.use_s3_for_private`):
 *   the private folder in the root folder, `s3fs-private` by default
 *
 * The prefix of one scheme can be inside the prefix of another: the public
 * folder is inside the `s3` root. hidden() gives such folders, so the files of
 * `public://` are not also files of `s3://`.
 */
final readonly class S3fsSchemes
{
    /**
     * The s3fs config key of the folder of each scheme, and the folder s3fs
     * uses when the key is empty.
     */
    private const FOLDERS = [
        'public' => ['public_folder', 's3fs-public'],
        'private' => ['private_folder', 's3fs-private'],
    ];

    /**
     * @param array<string, string> $prefixes
     *   scheme => the key prefix of the scheme files, without a leading or
     *   trailing `/`, empty for the whole bucket
     */
    private function __construct(
        public array $prefixes,
    ) {
    }

    /**
     * Finds each scheme with an s3fs stream wrapper, with the folders of the
     * s3fs config (`s3fs.settings`).
     */
    public static function create(StreamWrapperManagerInterface $streamWrappers, ConfigFactoryInterface $configFactory): self
    {
        $schemes = [];
        foreach (array_keys($streamWrappers->getWrappers(StreamWrapperInterface::NORMAL)) as $scheme) {
            $class = $streamWrappers->getClass((string) $scheme);
            if (\is_string($class) && is_a($class, S3fsStream::class, true)) {
                $schemes[] = (string) $scheme;
            }
        }
        $config = $configFactory->get('s3fs.settings')->get();

        return self::of($schemes, \is_array($config) ? $config : []);
    }

    /**
     * Gets the key prefixes of the schemes that s3fs stores.
     *
     * @param iterable<string> $schemes
     *   the schemes with an s3fs stream wrapper
     * @param array<mixed> $config
     *   the s3fs config (`s3fs.settings`)
     */
    public static function of(iterable $schemes, array $config): self
    {
        $root = self::folder($config['root_folder'] ?? null, '');
        $prefixes = [];
        foreach ($schemes as $scheme) {
            [$key, $default] = self::FOLDERS[$scheme] ?? [null, ''];
            $folder = null === $key ? '' : self::folder($config[$key] ?? null, $default);
            $prefixes[$scheme] = implode('/', array_filter([$root, $folder], static fn (string $part): bool => '' !== $part));
        }

        return new self(prefixes: $prefixes);
    }

    /**
     * Gets the folders of the other s3fs schemes inside a scheme, relative to
     * the scheme prefix.
     *
     * For example, `s3fs-public` in `s3` when s3fs stores the public files.
     * Empty for a scheme that s3fs does not store.
     *
     * @return list<string>
     */
    public function hidden(string $scheme): array
    {
        $prefix = $this->prefixes[$scheme] ?? null;
        if (null === $prefix) {
            return [];
        }
        $hidden = [];
        foreach ($this->prefixes as $other => $folder) {
            if ($other === $scheme || $folder === $prefix) {
                continue;
            }
            if ('' === $prefix) {
                $hidden[] = $folder;
            } elseif (str_starts_with($folder, $prefix . '/')) {
                $hidden[] = substr($folder, \strlen($prefix) + 1);
            }
        }

        return $hidden;
    }

    /**
     * Gets a folder from the s3fs config, without a leading or trailing `/`.
     */
    private static function folder(mixed $folder, string $default): string
    {
        $folder = \is_string($folder) ? trim(str_replace('\\', '/', $folder), '/') : '';

        return '' === $folder ? $default : $folder;
    }
}

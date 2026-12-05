<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\File;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\Site\Settings;
use Safe\Exceptions\FilesystemException;

use function Safe\realpath;

use Symfony\Component\Filesystem\Path;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The site file systems, one per scheme.
 *
 * The listeners to `CollectFileSystemsEvent` find the file systems:
 * - `LocalFilesListener` finds the files on disk (`public://` and `private://`).
 * - `FlysystemFilesListener` finds the files in Flysystem, such as an S3 bucket.
 *
 * The `filesystem` source scans the file systems. The entity source finds the
 * file of a file entity in the same file systems.
 *
 * A file node id is keyed with the site hash salt. The id is the same on every
 * build of the graph, and a visitor cannot work back from the id to a path.
 * DrupalFileFilter excludes files that Drupal generates from each file system.
 * A stream wrapper that no listener knows is skipped. Such a wrapper needs a
 * separate FileSystemInterface.
 */
final class DrupalFileSystems
{
    public static function ids(): Source\FileSystem\FileIds
    {
        return new Source\FileSystem\FileIds(Settings::getHashSalt());
    }

    public static function create(EventDispatcherInterface $dispatcher, Source\FileSystem\FileIds $ids): Source\FileSystem\FileSystems
    {
        return $dispatcher->dispatch(new Bridge\Source\Event\CollectFileSystemsEvent($ids))->fileSystems();
    }

    /**
     * Gets where a directory is inside another directory, relative to the outer
     * directory.
     *
     * The directories are compared as written, with `.` and `..` segments
     * resolved (Path::isBasePath()). The directories are also compared as real
     * paths when both have one. For example, one directory may be written
     * relative to the app root and the other as absolute. Returns null when the
     * directory is not inside the outer directory.
     */
    public static function within(string $root, string $directory): ?string
    {
        $relative = self::relative($root, $directory);

        return '' === $relative ? null : $relative;
    }

    /**
     * Gets where a directory is, relative to another directory.
     *
     * Works as within(), but returns an empty string when the two are the same
     * directory.
     */
    public static function relative(string $root, string $directory): ?string
    {
        $pairs = [[$root, $directory]];
        try {
            $pairs[] = [realpath($root), realpath($directory)];
        } catch (FilesystemException) {
            // one of the directories does not exist, so compare only as written
        }
        foreach ($pairs as [$inside, $path]) {
            if (Path::isBasePath($inside, $path)) {
                return Path::makeRelative($path, $inside);
            }
        }

        return null;
    }
}

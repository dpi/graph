<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Event;

use Dpi\Graph\Source;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Collects the site file systems, once, when DrupalFileSystems builds them.
 *
 * Each listener adds the file systems of the schemes that the listener knows,
 * such as the local stream wrappers or the Flysystem schemes.
 */
final class CollectFileSystemsEvent extends Event
{
    /**
     * @var list<Source\FileSystem\FileSystemInterface>
     */
    private array $fileSystems = [];

    /**
     * @param Source\FileSystem\FileIds $ids
     *   the file node ids of the site, to build each file system with. Every
     *   file system uses the same ids, so a uri has the same file node id
     *   whichever file system finds the file.
     */
    public function __construct(
        public readonly Source\FileSystem\FileIds $ids,
    ) {
    }

    public function add(Source\FileSystem\FileSystemInterface ...$fileSystems): void
    {
        $this->fileSystems = [...$this->fileSystems, ...array_values($fileSystems)];
    }

    /**
     * Gets the file systems, in the order added.
     */
    public function fileSystems(): Source\FileSystem\FileSystems
    {
        return new Source\FileSystem\FileSystems(...$this->fileSystems);
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\EventListener;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\StreamWrapper\LocalStream;
use Drupal\Core\StreamWrapper\StreamWrapperInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\flysystem\Adapter\FilesystemFactoryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Finds the site files in Flysystem (drupal/flysystem 3.x).
 *
 * Each Flysystem scheme that Drupal has a stream wrapper for is a FlysystemFileSystem, such as an S3 bucket.
 *
 * A Flysystem scheme that replaces a local scheme, such as `public`, uses Flysystem.
 *
 * What Drupal generates in Flysystem schemes is skipped, and so are code and
 * front end assets (DrupalFileFilterFactory). The filter is the same in every
 * scheme, with the directories that the Drupal settings place in `public` and
 * `private`.
 */
#[AsEntityGraphListener(
    description: 'Finds the files in each Flysystem scheme, such as an S3 bucket.',
    modules: ['flysystem'],
    packages: ['league/flysystem'],
)]
final class FlysystemFilesListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'flysystem-files';

    /**
     * @param FilesystemFactoryInterface|null $flysystem
     *   the Flysystem schemes, or null when drupal/flysystem is not enabled
     */
    public function __construct(
        private readonly StreamWrapperManagerInterface $streamWrappers,
        private readonly Bridge\File\DrupalFileFilterFactory $fileFilterFactory,
        // By id, since Flysystem does not alias the factory interface. Null
        // without Flysystem, since the parameter is nullable.
        #[Autowire(service: 'flysystem.filesystem_factory')]
        private readonly ?FilesystemFactoryInterface $flysystem = null,
    ) {
    }

    #[AsEventListener]
    public function collect(Bridge\Source\Event\CollectFileSystemsEvent $event): void
    {
        if (null === $this->flysystem) {
            return;
        }
        foreach (array_keys($this->streamWrappers->getWrappers(StreamWrapperInterface::NORMAL)) as $scheme) {
            $scheme = (string) $scheme;
            if ($this->streamWrappers->getViaScheme($scheme) instanceof LocalStream || !$this->flysystem->hasScheme($scheme)) {
                continue;
            }
            $event->add(new Source\FileSystem\FlysystemFileSystem(
                scheme: $scheme,
                filesystem: $this->flysystem->getFilesystem($scheme),
                ids: $event->ids,
                filter: $this->fileFilterFactory->create($scheme),
            ));
        }
    }
}

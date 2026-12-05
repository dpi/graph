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
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Finds the site files on disk.
 *
 * Every visible, writable stream wrapper on the local disk is a
 * LocalFileSystem. That is `public://`, and `private://` when the site has a
 * private directory.
 *
 * What Drupal generates in the local schemes is skipped, since generated files
 * are not content and Drupal makes the files again. Code and front end assets
 * are also skipped, and the config export directory (`config_sync_directory`)
 * when inside a local scheme (DrupalFileFilterFactory).
 */
#[AsEntityGraphListener(
    description: 'Finds the files on disk in the public directory, and in the private directory when the site has one.',
)]
final class LocalFilesListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'local-files';

    public function __construct(
        private readonly StreamWrapperManagerInterface $streamWrappers,
        private readonly Bridge\File\DrupalFileFilterFactory $fileFilterFactory,
    ) {
    }

    #[AsEventListener]
    public function collect(Bridge\Source\Event\CollectFileSystemsEvent $event): void
    {
        foreach (array_keys($this->streamWrappers->getWrappers(StreamWrapperInterface::NORMAL)) as $scheme) {
            $scheme = (string) $scheme;
            $wrapper = $this->streamWrappers->getViaScheme($scheme);
            if (!$wrapper instanceof LocalStream) {
                continue;
            }
            $root = $wrapper->getDirectoryPath();
            $event->add(new Source\FileSystem\LocalFileSystem(
                scheme: $scheme,
                root: $root,
                ids: $event->ids,
                filter: $this->fileFilterFactory->create($scheme),
            ));
        }
    }
}

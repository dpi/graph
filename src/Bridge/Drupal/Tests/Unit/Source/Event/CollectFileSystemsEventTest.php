<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Source\Event;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\Event\CollectFileSystemsEvent::class)]
final class CollectFileSystemsEventTest extends TestCase
{
    /**
     * The file systems are kept in the order added, across listeners.
     */
    public function testAdd(): void
    {
        $ids = new Source\FileSystem\FileIds('salt');
        $event = new Bridge\Source\Event\CollectFileSystemsEvent($ids);
        self::assertSame($ids, $event->ids);
        self::assertCount(0, $event->fileSystems());

        $event->add(
            new Source\FileSystem\LocalFileSystem('uploads', '/tmp/uploads', $event->ids),
            new Source\FileSystem\LocalFileSystem('storage', '/tmp/storage', $event->ids),
        );
        $event->add(new Source\FileSystem\LocalFileSystem('cache', '/tmp/cache', $event->ids));

        $fileSystems = $event->fileSystems();
        self::assertSame(['uploads', 'storage', 'cache'], array_keys(iterator_to_array($fileSystems)));
        self::assertTrue($fileSystems->has('storage'));
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\File;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\File\DrupalFileSystems::class)]
final class DrupalFileSystemsTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string, 2: string|null}>
     */
    public static function directories(): iterable
    {
        yield 'inside' => ['sites/default/files', 'sites/default/files/config_abc/sync', 'config_abc/sync'];
        yield 'trailing slashes' => ['sites/default/files/', 'sites/default/files/config_abc/sync/', 'config_abc/sync'];
        yield 'a stream url' => ['vfs://root/files', 'vfs://root/files/config/sync', 'config/sync'];
        yield 'outside' => ['sites/default/files', '../config/sync', null];
        yield 'a sibling that starts the same' => ['sites/default/files', 'sites/default/files-config/sync', null];
        yield 'itself' => ['sites/default/files', 'sites/default/files', null];
        yield 'climbing out' => ['/var/www/files', '/var/www/files/../private', null];
        yield 'climbing out and back' => ['/var/www/files', '/var/www/files/../files/sync', 'sync'];
        yield 'dot segments and slashes' => ['/var/www/files', '/var/www/files/.//sync', 'sync'];
    }

    /**
     * The config directory is skipped only when inside the scheme.
     */
    #[DataProvider('directories')]
    public function testConfigDirectory(string $root, string $directory, ?string $relative): void
    {
        self::assertSame($relative, Bridge\File\DrupalFileSystems::within($root, $directory));
    }
}

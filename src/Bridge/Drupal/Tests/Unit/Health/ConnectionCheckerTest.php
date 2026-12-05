<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Health;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Health\ConnectionChecker::class)]
#[CoversClass(Bridge\Health\ConnectionHealth::class)]
final class ConnectionCheckerTest extends TestCase
{
    /**
     * A healthy connection is OK and timed.
     */
    public function testHealthy(): void
    {
        $health = $this->health('ready');

        self::assertTrue($health->ok());
        self::assertSame(Doctrine\SqlAdapter::class, $health->adapter);
        // Stopwatch rounds to 0.1 ms, and a lookup in an in-memory SQLite
        // database can take less time
        self::assertGreaterThanOrEqual(0.0, $health->ms);
    }

    /**
     * A connection without the graph schema fails.
     */
    public function testNoSchema(): void
    {
        $health = $this->health('empty');

        self::assertFalse($health->ok());
        self::assertNotNull($health->error);
    }

    /**
     * An adapter that cannot be built fails.
     */
    public function testAdapterFails(): void
    {
        $health = $this->health('broken');

        self::assertFalse($health->ok());
        self::assertNull($health->adapter);
        self::assertSame('no such server', $health->error);
    }

    /**
     * An error never shows a DSN.
     */
    public function testErrorHidesDsn(): void
    {
        self::assertSame('Cannot reach [DSN hidden] in time', $this->health('leaky')->error);
    }

    /**
     * A connection is checked in a namespace.
     */
    public function testNamespace(): void
    {
        $health = $this->checker()->checkConnection('ready', 'other');

        self::assertSame('ready', $health->name);
        self::assertSame(Doctrine\SqlAdapter::class, $health->adapter);
        // The namespace tables, which have no schema yet
        self::assertFalse($health->ok());
        self::assertTrue($this->checker()->checkConnection('ready')->ok());
    }

    /**
     * A connection that does not accept the namespace fails.
     */
    public function testNamespaceRefused(): void
    {
        $health = $this->checker()->checkConnection('ready', 'not a namespace!');

        self::assertFalse($health->ok());
        self::assertNull($health->adapter);
    }

    /**
     * Every connection is checked.
     */
    public function testEveryConnection(): void
    {
        self::assertSame(['ready', 'empty', 'broken', 'leaky'], array_map(static fn ($h): string => $h->name, $this->checker()->checkAll()));
    }

    /**
     * Gets the heartbeat of a connection from checkAll().
     */
    private function health(string $name): Bridge\Health\ConnectionHealth
    {
        foreach ($this->checker()->checkAll() as $health) {
            if ($name === $health->name) {
                return $health;
            }
        }

        self::fail(sprintf('No heartbeat of %s', $name));
    }

    private function checker(): Bridge\Health\ConnectionChecker
    {
        $ready = self::sqlite();
        $ready->ensureSchema();

        return new Bridge\Health\ConnectionChecker(new DependencyInjection\GraphAdapterLocator([
            'ready' => static fn (): Adapter\GraphAdapterInterface => $ready,
            'empty' => static fn (): Adapter\GraphAdapterInterface => self::sqlite(),
            'broken' => static fn (): Adapter\GraphAdapterInterface => throw new \RuntimeException('no such server'),
            'leaky' => static fn (): Adapter\GraphAdapterInterface => throw new \RuntimeException('Cannot reach bolt://neo4j:secret@neo4j:7687 in time'),
        ]));
    }

    private static function sqlite(): Doctrine\SqlAdapter
    {
        return new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
    }
}

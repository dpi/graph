<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Entity;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Entity\EntityId::class)]
#[CoversClass(Bridge\Entity\EntityIdRepository::class)]
final class EntityIdTest extends TestCase
{
    /**
     * An entity is one object while code references the id.
     */
    public function testOneObject(): void
    {
        $node = Bridge\Entity\EntityId::of('node', 12);

        self::assertSame($node, Bridge\Entity\EntityId::of('node', '12'), 'An int is its string');
        self::assertNotSame($node, Bridge\Entity\EntityId::of('node', 13));
        self::assertNotSame($node, Bridge\Entity\EntityId::of('media', 12));
        self::assertSame(['node', '12'], [$node->entityTypeId, $node->id]);
        self::assertSame('node:12', (string) $node);
    }

    /**
     * An id may have colons.
     */
    public function testColons(): void
    {
        self::assertNotSame(Bridge\Entity\EntityId::of('a', 'b:c'), Bridge\Entity\EntityId::of('a:b', 'c'));
    }

    /**
     * An entity id that no code references is forgotten.
     */
    public function testForgotten(): void
    {
        $before = Bridge\Entity\EntityIdRepository::count();
        $id = Bridge\Entity\EntityId::of('entity_id_test', 'forgotten');
        self::assertSame($before + 1, Bridge\Entity\EntityIdRepository::count());

        $reference = \WeakReference::create($id);
        unset($id);

        self::assertNull($reference->get());
        self::assertSame($before, Bridge\Entity\EntityIdRepository::count());
    }

    /**
     * An entity needs a type and an id.
     */
    public function testEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Bridge\Entity\EntityId::of('node', '');
    }

    /**
     * An id is not copied.
     */
    public function testClone(): void
    {
        $this->expectException(\LogicException::class);
        serialize(Bridge\Entity\EntityId::of('node', 1));
    }
}

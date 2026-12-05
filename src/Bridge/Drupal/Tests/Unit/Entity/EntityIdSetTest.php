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

#[CoversClass(Bridge\Entity\EntityIdSet::class)]
final class EntityIdSetTest extends TestCase
{
    /**
     * An entity is in the set once, in the order first added.
     */
    public function testOf(): void
    {
        $node1 = Bridge\Entity\EntityId::of('node', 1);
        $media1 = Bridge\Entity\EntityId::of('media', 1);
        $node2 = Bridge\Entity\EntityId::of('node', 2);

        $set = Bridge\Entity\EntityIdSet::of([$node1, $media1, $node2, Bridge\Entity\EntityId::of('node', '1')]);

        self::assertSame([$node1, $media1, $node2], $set->toList());
        self::assertSame([$node1, $media1, $node2], iterator_to_array($set, false));
        self::assertCount(3, $set);
    }

    /**
     * The callable sees each yielded id in the set before resuming.
     */
    public function testCollect(): void
    {
        $node1 = Bridge\Entity\EntityId::of('node', 1);
        $node2 = Bridge\Entity\EntityId::of('node', 2);
        $seen = [];

        $set = Bridge\Entity\EntityIdSet::collect(static function (Bridge\Entity\EntityIdSet $found) use ($node1, $node2, &$seen): \Generator {
            yield $node1;
            $seen[] = $found->contains($node1);
            yield $node2;
            yield $node1;
        });

        self::assertSame([$node1, $node2], $set->toList());
        self::assertSame([true], $seen);
    }

    /**
     * A yielded value that is not an EntityId throws.
     */
    public function testCollectNotEntityId(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('An entity id set collects EntityId values, got string');
        Bridge\Entity\EntityIdSet::collect(static fn (): iterable => ['node:1']);
    }

    public function testEmpty(): void
    {
        $set = Bridge\Entity\EntityIdSet::of();

        self::assertSame([], $set->toList());
        self::assertSame([], $set->byType());
        self::assertCount(0, $set);
    }

    /**
     * Adding an id already in the set changes nothing.
     */
    public function testAdd(): void
    {
        $node = Bridge\Entity\EntityId::of('node', 12);
        $set = Bridge\Entity\EntityIdSet::of();

        self::assertFalse($set->contains($node));
        $set->add($node);
        self::assertTrue($set->contains($node));
        $set->add(Bridge\Entity\EntityId::of('node', '12'));
        self::assertFalse($set->contains(Bridge\Entity\EntityId::of('media', 12)));
        self::assertCount(1, $set);
    }

    /**
     * An id is added with `$set[] = $id`, and found or removed by the entity id
     * or the `entity_type:id` string.
     */
    public function testArrayAccess(): void
    {
        $node = Bridge\Entity\EntityId::of('node', 12);
        $set = Bridge\Entity\EntityIdSet::of();

        $set[] = $node;
        $set[] = $node;
        self::assertCount(1, $set);
        self::assertTrue(isset($set[$node]));
        self::assertTrue(isset($set['node:12']));
        self::assertFalse(isset($set['media:12']));
        self::assertSame($node, $set['node:12']);
        self::assertSame($node, $set[$node]);

        unset($set['node:12']);
        self::assertFalse(isset($set[$node]));
        self::assertCount(0, $set);
        unset($set[$node]);
        self::assertCount(0, $set);
    }

    public function testArrayAccessGetMissing(): void
    {
        $this->expectException(\OutOfBoundsException::class);
        Bridge\Entity\EntityIdSet::of()['node:12'];
    }

    public function testArrayAccessSetOffset(): void
    {
        $set = Bridge\Entity\EntityIdSet::of();

        $this->expectException(\LogicException::class);
        $set['node:12'] = Bridge\Entity\EntityId::of('node', 12);
    }

    public function testByType(): void
    {
        self::assertSame(
            ['node' => ['1', '2'], 'media' => ['1']],
            Bridge\Entity\EntityIdSet::of([
                Bridge\Entity\EntityId::of('node', 1),
                Bridge\Entity\EntityId::of('media', 1),
                Bridge\Entity\EntityId::of('node', 2),
                Bridge\Entity\EntityId::of('node', '1'),
            ])->byType(),
        );
    }
}

<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Id;

use Dpi\Graph\Id;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Id\IdMap::class)]
final class IdMapTest extends TestCase
{
    public function testMap(): void
    {
        $a = Id\NodeId::of('id-map-test:a');
        $b = Id\NodeId::of('id-map-test:b');

        /** @var Id\IdMap<Id\NodeId, int> $map */
        $map = new Id\IdMap();
        $map[$a] = 1;
        $map[$b] = 2;
        $map[$a] = 3;

        self::assertCount(2, $map);
        self::assertSame([$a, $b], $map->keys());
        self::assertSame([3, 2], $map->values());
        self::assertSame(3, $map[$a]);
        self::assertSame(2, $map->get($b));
        self::assertNull($map->get(Id\NodeId::of('id-map-test:none')));
        self::assertSame(0, $map->get(Id\NodeId::of('id-map-test:none'), 0));

        $iterated = [];
        foreach ($map as $id => $value) {
            $iterated[] = [$id, $value];
        }
        self::assertSame([[$a, 3], [$b, 2]], $iterated);

        unset($map[$a]);
        self::assertFalse(isset($map[$a]));
        self::assertSame([$b], $map->keys());
    }

    public function testMissing(): void
    {
        $this->expectException(\OutOfBoundsException::class);
        $this->expectExceptionMessage('No "id-map-test:none"');
        (new Id\IdMap())[Id\NodeId::of('id-map-test:none')];
    }

    public function testAppend(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $map = new Id\IdMap();
        $map[] = 1;
    }
}

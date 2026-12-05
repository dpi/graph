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
use Dpi\Graph\Path;
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function Safe\json_encode;

#[CoversClass(Id\PathId::class)]
#[CoversClass(Id\PathIdRepository::class)]
#[CoversClass(Path\Paths::class)]
#[CoversClass(Path\PathWithProps::class)]
final class PathIdTest extends TestCase
{
    public function testIdentity(): void
    {
        $tour = Id\PathId::of('path-id-test:tour');

        self::assertSame($tour, Id\PathId::of('path-id-test:tour'));
        self::assertSame($tour, Id\PathId::of($tour));
        self::assertNotSame($tour, Id\PathId::of('path-id-test:other'));
        self::assertSame(Id\PathId::of('5'), Id\PathId::of(5), 'An int is its string');
        self::assertNotSame(Id\NodeId::of('path-id-test:tour'), $tour, 'Not a node id');
        self::assertSame('path-id-test:tour', (string) $tour);
        self::assertSame('"path-id-test:tour"', json_encode($tour));

        /** @var Id\IdMap<Id\PathId, int> $map */
        $map = new Id\IdMap();
        $map[$tour] = 1;
        self::assertSame(1, $map[Id\PathId::of('path-id-test:tour')]);
    }

    public function testWeakReference(): void
    {
        $before = Id\PathIdRepository::count();
        $reference = \WeakReference::create(Id\PathId::of('path-id-test:forgotten'));

        self::assertNull($reference->get());
        self::assertSame($before, Id\PathIdRepository::count());
    }

    public function testClone(): void
    {
        $this->expectException(\LogicException::class);
        serialize(Id\PathId::of('path-id-test:tour'));
    }

    public function testMap(): void
    {
        $tour = new Path\PathWithProps(Id\PathId::of('path-id-test:tour'), Id\NodeId::list(['A', 'B']), Props\Props::of(['name' => 'Tour']));
        $walk = new Path\PathWithProps(Id\PathId::of('path-id-test:walk'), Id\NodeId::list(['B', 'C', 'B']));
        $longer = new Path\PathWithProps($tour->id, Id\NodeId::list(['A', 'B', 'C']));

        $map = Path\Paths::of([$tour, $walk]);
        $map[$tour->id] = $longer;

        self::assertCount(2, $map);
        self::assertSame([$tour->id, $walk->id], $map->ids());
        self::assertSame($longer, $map[$tour->id]);
        self::assertNull($map->get(Id\PathId::of('path-id-test:none')));
        self::assertFalse(isset($map[Id\PathId::of('path-id-test:none')]));
        self::assertSame([$longer, $walk], iterator_to_array($map, false));
        self::assertSame([
            'path-id-test:tour' => ['nodes' => ['A', 'B', 'C'], 'props' => []],
            'path-id-test:walk' => ['nodes' => ['B', 'C', 'B'], 'props' => []],
        ], $map->toArray());

        unset($map[$walk->id]);
        self::assertFalse($map->has($walk->id));
    }

    public function testMapSet(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $map = new Path\Paths();
        $map[Id\PathId::of('path-id-test:other')] = new Path\PathWithProps(Id\PathId::of('path-id-test:tour'), Id\NodeId::list(['A', 'B']));
    }
}

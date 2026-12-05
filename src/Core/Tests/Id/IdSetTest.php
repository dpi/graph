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

#[CoversClass(Id\IdSet::class)]
final class IdSetTest extends TestCase
{
    public function testAdd(): void
    {
        $a = Id\NodeId::of('id-set-test:a');
        $b = Id\NodeId::of('id-set-test:b');

        /** @var Id\IdSet<Id\NodeId> $set */
        $set = new Id\IdSet();
        $set->add($a, $b);
        $set->add($a);

        self::assertCount(2, $set);
        self::assertTrue($set->has($a));
        self::assertFalse($set->has(Id\NodeId::of('id-set-test:c')));
        self::assertSame([$a, $b], $set->values());
        self::assertSame([$a, $b], iterator_to_array($set));
    }
}

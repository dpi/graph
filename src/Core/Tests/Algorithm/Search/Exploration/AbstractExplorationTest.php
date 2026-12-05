<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Exploration;

use Dpi\Graph\Algorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Algorithm\Search\Exploration\AbstractExploration::class)]
final class AbstractExplorationTest extends TestCase
{
    public function testRouteData(): void
    {
        $data = new Algorithm\Search\Route\RouteData();
        $calls = [];
        $exploration = new class(static function (array $ids, array $edges) use ($data, &$calls): Algorithm\Search\Route\RouteData {
            $calls[] = [$ids, $edges];

            return $data;
        }) extends Algorithm\Search\Exploration\AbstractExploration {
            public function graph(): Algorithm\Search\Graph\CompactGraph
            {
                return new Algorithm\Search\Graph\CompactGraph();
            }

            public function hops(): int
            {
                return 0;
            }

            public function deepen(): bool
            {
                return false;
            }

            public function reachAll(): void
            {
            }
        };

        self::assertSame($data, $exploration->routeData(['id:a', 'id:b'], [['id:a', 'id:b']]));
        self::assertSame([[['id:a', 'id:b'], [['id:a', 'id:b']]]], $calls);
    }
}

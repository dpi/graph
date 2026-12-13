<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Traversal;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function Safe\json_encode;

#[CoversClass(Traversal\Path::class)]
#[CoversClass(Traversal\SavedPath::class)]
final class PathTest extends TestCase
{
    public function testJson(): void
    {
        [$nodes, $edges] = self::route();
        $path = new Traversal\Path($nodes, $edges, weight: 3, cost: 4.5);

        self::assertSame(1, $path->hops());
        self::assertSame([Id\NodeId::of('path-test:a'), Id\NodeId::of('path-test:b')], $path->ids());
        self::assertSame('main', $path->withConnection('main')->connection);
        self::assertNull($path->connection, 'withConnection() returns a copy');
        self::assertSame([
            'hops' => 1,
            'weight' => 3,
            'cost' => 4.5,
            'nodes' => [['name' => 'A', 'id' => 'path-test:a'], ['id' => 'path-test:b']],
            'edges' => [['km' => 3, 'from' => 'path-test:a', 'to' => 'path-test:b']],
        ], $path->jsonSerialize());
    }

    /**
     * The JSON of a path without a weight or cost has neither.
     */
    public function testJsonUnweighted(): void
    {
        [$nodes, $edges] = self::route();

        self::assertSame(
            '{"hops":1,"nodes":[{"name":"A","id":"path-test:a"},{"id":"path-test:b"}],"edges":[{"km":3,"from":"path-test:a","to":"path-test:b"}]}',
            json_encode(new Traversal\Path($nodes, $edges)),
        );
    }

    public function testSavedPathJson(): void
    {
        [$nodes, $edges] = self::route();
        $saved = new Traversal\SavedPath(Id\PathId::of('path-test:tour'), Props\Props::of(['name' => 'Tour']), $nodes, $edges);

        self::assertSame([Id\NodeId::of('path-test:a'), Id\NodeId::of('path-test:b')], $saved->ids());
        self::assertSame('main', $saved->withConnection('main')->connection);

        self::assertSame([
            'path' => ['name' => 'Tour', 'id' => 'path-test:tour'],
            'nodes' => [['name' => 'A', 'id' => 'path-test:a'], ['id' => 'path-test:b']],
            'edges' => [['km' => 3, 'from' => 'path-test:a', 'to' => 'path-test:b']],
        ], $saved->jsonSerialize());
    }

    /**
     * @return array{0: list<Node\NodeWithProps>, 1: list<Edge\EdgeWithProps>}
     */
    private static function route(): array
    {
        $a = new Node\Node(Id\NodeId::of('path-test:a'));
        $b = new Node\Node(Id\NodeId::of('path-test:b'));

        return [
            [new Node\NodeWithProps($a, Props\NodeProps::of(['name' => 'A'])), new Node\NodeWithProps($b, Props\NodeProps::of())],
            [new Edge\EdgeWithProps(Edge\Edge::of($a, $b), Props\EdgeProps::of(['km' => 3]))],
        ];
    }
}

<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\AdaptersAgree;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\Adapter\Bridge\Falkor;
use Dpi\Graph\Adapter\Bridge\Ladybug;
use Dpi\Graph\Adapter\Bridge\Neo4j;
use Dpi\Graph\Adapter\Bridge\Redis;
use Dpi\Graph\Adapter\Bridge\YouTrackDb;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Dpi\Graph\Tests;
use Dpi\Graph\Traversal;
use Dpi\Graph\Traversal\Path;
use FalkorDB\FalkorDB;
use PHPUnit\Framework\TestCase;

/**
 * Loads one generated graph (1,500 nodes, about 6,000 edges) into every
 * adapter, and the subclasses check that every adapter gives the same answers.
 *
 * The comparison catches what the six-node graph of the contract hides: a
 * native shortest-path search, a filter pushed into that search, and
 * tie-breaking.
 *
 * The adapters compared are SQLite (each loading strategy), files and Neo4j;
 * YouTrackDB unless YOUTRACKDB_TEST_URL is empty; and FalkorDB, Valkey (each
 * search) and LadybugDB when phpredis and ext-ladybug are loaded. The graph
 * goes in a separate namespace, dropped afterwards.
 *
 * The questions are split over several classes, because paratest runs each
 * class in one process.
 */
abstract class AbstractAdaptersAgree extends TestCase
{
    private const NODES = 1500;

    /**
     * @var array<string, AdapterGraphStore>
     */
    final protected static array $stores = [];
    final protected static Source\Bench\GraphGenerator $graph;

    /**
     * @var list<Source\Endpoints>
     */
    final protected static array $pairs;

    final public static function tearDownAfterClass(): void
    {
        foreach (self::$stores as $store) {
            $store->drop();
        }
        self::$stores = [];
    }

    final public static function setUpBeforeClass(): void
    {
        self::$graph = new Source\Bench\GraphGenerator(self::NODES, degree: 4, seed: 7);
        self::$pairs = self::$graph->pairs(25, hops: 5);

        $adapters = [
            'sqlite/frontier' => new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), null, Doctrine\Loading::Frontier),
            'sqlite/full' => new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), null, Doctrine\Loading::Full),
            'sqlite/recursive' => new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), null, Doctrine\Loading::Recursive),
            'file' => new Adapter\File\FileAdapter(sys_get_temp_dir() . '/adapters-agree-never-saved'),
            'neo4j' => new Neo4j\Neo4jAdapter(Neo4j\Neo4jClientFactory::create(Tests\Env::require('NEO4J_TEST_URL'))),
        ];
        // an empty YOUTRACKDB_TEST_URL: no YouTrackDB server to compare (CI)
        if (null !== Tests\Env::get('YOUTRACKDB_TEST_URL')) {
            $adapters['youtrackdb'] = YouTrackDb\Tests\YouTrackDbAdapterTest::adapter();
        }
        // these two need an extension; without the extension the two adapters
        // sit the comparison out
        if (extension_loaded('redis')) {
            $adapters['falkordb'] = new Falkor\FalkorAdapter(FalkorDB::connect(['host' => Tests\Env::require('FALKORDB_TEST_HOST'), 'port' => 6379, 'context' => []]), 'adapters_agree');
            $adapters['valkey/lua'] = new Redis\RedisAdapter(Redis\Tests\RedisAdapterTest::connect(), 'adapters_agree_lua', Redis\Search::Lua);
            $adapters['valkey/php'] = new Redis\RedisAdapter(Redis\Tests\RedisAdapterTest::connect(), 'adapters_agree_php', Redis\Search::Php);
        }
        if (extension_loaded('ladybug')) {
            $adapters['ladybug'] = new Ladybug\LadybugAdapter(Ladybug\Tests\LadybugAdapterTest::inMemory());
        }

        $namespace = 'agree_' . bin2hex(random_bytes(6));
        foreach ($adapters as $name => $adapter) {
            $store = new AdapterGraphStore($adapter->withNamespace($namespace));
            $store->ensureSchema();
            $store->reset();
            $store->import(self::$graph->nodes(), self::$graph->edges());
            self::$stores[$name] = $store;
        }
    }

    /**
     * @return array<string, mixed>
     *   what each adapter answers, keyed by adapter name
     */
    final protected function ask(\Closure $question): array
    {
        return array_map($question, self::$stores);
    }

    /**
     * @param array<string, mixed> $answers
     */
    final protected function assertAllEqual(array $answers, string $what): void
    {
        $reference = array_key_first($answers);
        foreach ($answers as $name => $answer) {
            self::assertEquals(array_first($answers), $answer, "{$what}: {$name} differs from {$reference}");
        }
    }

    final protected static function passable(): Filter\PathFilter
    {
        return new Filter\PathFilter(edges: [Filter\Condition::eq('open', true), Filter\Condition::ne('toll', true)], nodes: [Filter\Condition::ne('closed', true)]);
    }

    /**
     * @return list<array{0: string, 1: int}>
     *   each node reached and the node hops
     */
    final protected static function hops(Traversal\ReachableResult $reached): array
    {
        return array_map(static fn (Id\NodeId $id): array => [$id->value, $reached->hops($id)], $reached->ids());
    }

    /**
     * @return list<array{0: string, 1: int, 2: string}>
     *   each node reached, the hops, and the node the search came from
     */
    final protected static function steps(Traversal\ReachableResult $reached): array
    {
        return array_map(static fn (Id\NodeId $id): array => [$id->value, $reached->hops($id), $reached->via($id)->value], $reached->ids());
    }
}

<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\Adapter\Bridge\Falkor;
use Dpi\Graph\Adapter\Bridge\Ladybug;
use Dpi\Graph\Adapter\Bridge\Neo4j;
use Dpi\Graph\Adapter\Bridge\Redis;
use Dpi\Graph\Adapter\Bridge\YouTrackDb;
use Dpi\Graph\Algorithm;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Safe\Exceptions\FilesystemException;

use function Safe\mkdir;

use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * The stores the benchmarks run on.
 */
final class Stores
{
    /**
     * The SQL servers, and the ways of running the SQL adapter on each (on
     * SQLite too).
     */
    private const SQL = [
        'mariadb',
        'postgres',
    ];

    public const SQL_VARIANTS = [
        'full',
        'cached-apcu',
        'cached-array',
        'frontier',
        'recursive',
    ];

    /**
     * The graph servers.
     */
    private const GRAPH = [
        'falkordb',
        'neo4j',
        'youtrackdb',
    ];

    /**
     * Plain Valkey (RedisAdapter), searching in Lua or in PHP.
     */
    private const VALKEY_VARIANTS = [
        'lua',
        'php',
    ];

    /**
     * The embedded stores: SQLite with every way of running the SQL adapter,
     * and LadybugDB.
     */
    public const EMBEDDED = [
        'sqlite:full',
        'sqlite:cached-apcu',
        'sqlite:cached-array',
        'sqlite:frontier',
        'sqlite:recursive',
        'ladybug',
    ];

    /**
     * A saved path whose props say which graph the store contains, so setUp()
     * loads the graph only when that changes.
     */
    private const MARKER = 'bench-graph';

    /**
     * The saved path loadPath reads: the fewest-hops route of the first pair,
     * as graph:bench saves the route.
     */
    public const SAVED_PATH = 'bench-path';

    /**
     * One parameter set per server store, named `<db>:<variant>` for SQL and
     * Valkey and `<db>` otherwise, at BENCH_NODES nodes (default 10000).
     *
     * Pick some with `--variant`, a regex on the names: `--variant='^mariadb'`.
     *
     * @return \Generator<string, array{store: string, nodes: int}>
     */
    public static function provide(): \Generator
    {
        $nodes = (int) (self::env('BENCH_NODES') ?? 10000);
        foreach (self::SQL as $db) {
            foreach (self::SQL_VARIANTS as $variant) {
                yield "{$db}:{$variant}" => ['store' => "{$db}:{$variant}", 'nodes' => $nodes];
            }
        }
        foreach (self::GRAPH as $db) {
            yield $db => ['store' => $db, 'nodes' => $nodes];
        }
        foreach (self::VALKEY_VARIANTS as $variant) {
            yield "valkey:{$variant}" => ['store' => "valkey:{$variant}", 'nodes' => $nodes];
        }
    }

    /**
     * The adapter for a store; BENCH_LATENCY_MS adds that much simulated
     * latency per SQL round trip (see Latency).
     *
     * @param string|null $dir
     *   Where the embedded stores' files are, or null for dataDir()
     */
    public static function adapter(string $store, int $nodes, ?string $dir = null): Adapter\GraphAdapterInterface
    {
        $parts = explode(':', $store, 2);
        [$db, $variant] = [$parts[0], $parts[1] ?? null];
        $dir ??= self::dataDir();

        return match ($db) {
            'falkordb' => new Falkor\FalkorAdapter(\FalkorDB\FalkorDB::connect(['host' => 'falkordb', 'port' => 6379, 'context' => [], 'readTimeout' => 600.0]), "bench-{$nodes}"),
            'neo4j' => new Neo4j\Neo4jAdapter(Neo4j\Neo4jClientFactory::create(self::env('NEO4J_URL') ?? 'bolt://neo4j:secret-password@neo4j:7687')),
            'ladybug' => new Ladybug\LadybugAdapter((new \Ladybug\Database(self::embeddedFile($dir, 'ladybug', $nodes), self::ladybugConfig()))->connect()),
            'youtrackdb' => new YouTrackDb\YouTrackDbAdapter(new YouTrackDb\GremlinClient('youtrackdb', 8182, 'root', 'secret', 600.0), "bench-{$nodes}"),
            'valkey' => new Redis\RedisAdapter(self::valkey(), "bench-{$nodes}", Redis\Search::from($variant ?? 'lua')),
            default => match ($variant) {
                'full' => new Doctrine\SqlAdapter(self::connection($db, $nodes, $dir), null, Doctrine\Loading::Full),
                'cached-apcu' => new Doctrine\SqlAdapter(self::connection($db, $nodes, $dir), new ApcuAdapter('graph-bench', 0)),
                'cached-array' => new Doctrine\SqlAdapter(self::connection($db, $nodes, $dir), new ArrayAdapter(0, false)),
                'frontier' => new Doctrine\SqlAdapter(self::connection($db, $nodes, $dir), null, Doctrine\Loading::Frontier),
                'recursive' => new Doctrine\SqlAdapter(self::connection($db, $nodes, $dir), null, Doctrine\Loading::Recursive),
                default => throw new \InvalidArgumentException(sprintf('Unknown store "%s"', $store)),
            },
        };
    }

    /**
     * The file in $dir an embedded database keeps the graph of $nodes nodes in.
     *
     * @param 'sqlite'|'ladybug' $db
     */
    public static function embeddedFile(string $dir, string $db, int $nodes): string
    {
        return $dir . '/bench-' . $nodes . ('sqlite' === $db ? '.db' : '.lbdb');
    }

    /**
     * Makes sure $graph contains the $generator graph and the saved path
     * loadPath reads: loads both, after emptying the store, unless the marker
     * says the graph is already there.
     */
    public static function ensureGraph(GraphStoreInterface $graph, Source\Bench\GraphGenerator $generator, int $hops): void
    {
        $graph->ensureSchema();
        $want = sprintf('%s nodes=%d degree=%d window=%d seed=%d', Source\AsGraphSource::nameOf(Source\Bench\GraphGenerator::class), $generator->nodes, $generator->degree, $generator->window, $generator->seed);
        if ($want === ($graph->loadPath(Id\PathId::of(self::MARKER))?->props['graph'] ?? null)) {
            return;
        }

        $graph->reset();
        Source\GraphSourceLoader::load($generator, $graph);
        $pair = $generator->pairs(1, $hops)[0];
        $walk = $graph->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
            from: $pair->from,
            to: $pair->to,
            maxHops: 20,
        ));
        if (null !== $walk) {
            $graph->savePath(Id\PathId::of(self::SAVED_PATH), $walk->ids(), Props\Props::of(['name' => 'bench']));
        }
        $graph->savePath(Id\PathId::of(self::MARKER), [$generator->id(0), $generator->id(1)], Props\Props::of(['graph' => $want]));
    }

    private static function valkey(): \Redis
    {
        $redis = new \Redis();
        $redis->connect('valkey', 6379);

        return $redis;
    }

    /**
     * LadybugDB with a smaller buffer pool and database size than the LadybugDB
     * defaults, which reserve more address space than Valgrind (Tally) can
     * give, and one thread, so Tally counts the same every run.
     */
    private static function ladybugConfig(): \Ladybug\Config
    {
        return new \Ladybug\Config(
            bufferPoolSize: 256 * 1024 * 1024,
            maxThreads: 1,
            maxDbSize: 4 * 1024 * 1024 * 1024,
        );
    }

    private static function connection(string $db, int $nodes, string $dir): Connection
    {
        $latency = (float) (self::env('BENCH_LATENCY_MS') ?? 0);

        return DriverManager::getConnection(match ($db) {
            'sqlite' => ['driver' => 'pdo_sqlite', 'path' => self::embeddedFile($dir, 'sqlite', $nodes)],
            'mariadb' => ['driver' => 'pdo_mysql', 'host' => 'mariadb', 'user' => 'app', 'password' => 'secret', 'dbname' => 'app'],
            'postgres' => ['driver' => 'pdo_pgsql', 'host' => 'postgres', 'user' => 'app', 'password' => 'secret', 'dbname' => 'app'],
            default => throw new \InvalidArgumentException(sprintf('Unknown SQL database "%s"', $db)),
        }, $latency > 0 ? (new Configuration())->setMiddlewares([new Latency($latency)]) : null);
    }

    /**
     * The value of the environment variable, or null when the variable is unset
     * or empty.
     */
    private static function env(string $name): ?string
    {
        $value = getenv($name);

        return false === $value || '' === $value ? null : $value;
    }

    /**
     * For the embedded databases' files: BENCH_DB_DIR (compose puts that
     * directory on a volume, off the bind mount), or bench/data/.
     */
    public static function dataDir(): string
    {
        $dir = self::env('BENCH_DB_DIR') ?? __DIR__ . '/data';
        if (!is_dir($dir)) {
            try {
                mkdir($dir, 0o777, true);
            } catch (FilesystemException $e) {
                // Another process created the directory first.
                if (!is_dir($dir)) {
                    throw $e;
                }
            }
        }

        return $dir;
    }
}

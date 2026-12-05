<?php

/*
 * This file is part of dpi/graph-bundle.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bundle\GraphBundle\Tests\DependencyInjection;

use Dpi\Graph\Adapter;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\Adapter\Bridge\Falkor;
use Dpi\Graph\Adapter\Bridge\Ladybug;
use Dpi\Graph\Adapter\Bridge\Neo4j;
use Dpi\Graph\Adapter\Bridge\Redis;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bundle;
use Dpi\Graph\Console;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Source;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

use function Safe\putenv;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Tests that the `graph:` config selects the adapter behind GraphStoreInterface.
 *
 * Compiles GraphExtension and GraphServicesPass with Fixtures/graph.yaml, a
 * copy of the Symfony app's config/packages/graph.yaml.
 */
#[CoversClass(Bundle\GraphBundle\DependencyInjection\GraphServicesPass::class)]
final class GraphServicesPassTest extends TestCase
{
    /**
     * @var array<string, string|false>
     *   the value of each variable before a test changed the variable
     */
    private array $savedEnvironment = [];

    /**
     * Tests the adapter locator is a service that other services can autowire.
     */
    public function testAdapterLocator(): void
    {
        $this->useDriver('sql');
        $container = $this->container();
        $container->addCompilerPass(new PublicPass(DependencyInjection\GraphServiceRegistrar::ADAPTERS));
        $container->addCompilerPass(new PublicPass(Console\Command\GraphBenchCommand::class));
        $container->compile(true);

        $adapters = $container->get(DependencyInjection\GraphServiceRegistrar::ADAPTERS);
        self::assertInstanceOf(ContainerInterface::class, $adapters);
        self::assertInstanceOf(Doctrine\SqlAdapter::class, $adapters->get('sqlite'));

        $command = $container->get(Console\Command\GraphBenchCommand::class);
        self::assertInstanceOf(Console\Command\GraphBenchCommand::class, $command);
        self::assertSame($adapters, (new \ReflectionProperty(Console\Command\GraphBenchCommand::class, 'graphAdapters'))->getValue($command));
    }

    /**
     * Tests the source locator contains every source by name.
     */
    public function testSourceLocator(): void
    {
        $this->useDriver('sql');
        $container = $this->container();
        $container->addCompilerPass(new PublicPass(DependencyInjection\GraphServiceRegistrar::SOURCES));
        $container->addCompilerPass(new PublicPass(Console\Command\GraphLoadCommand::class));
        $container->compile(true);

        $sources = $container->get(DependencyInjection\GraphServiceRegistrar::SOURCES);
        self::assertInstanceOf(DependencyInjection\GraphSourceLocator::class, $sources);
        self::assertSame(['demo', 'generated'], array_keys($sources->getProvidedServices()));
        self::assertInstanceOf(Source\DemoData::class, $sources->get('demo'));
        self::assertInstanceOf(Source\Bench\GraphGenerator::class, $sources->get('generated'));

        $command = $container->get(Console\Command\GraphLoadCommand::class);
        self::assertInstanceOf(Console\Command\GraphLoadCommand::class, $command);
        self::assertSame($sources, (new \ReflectionProperty(Console\Command\GraphLoadCommand::class, 'graphSources'))->getValue($command));
    }

    /**
     * Tests the SQL driver gives the store a SQL adapter.
     */
    public function testSql(): void
    {
        self::assertInstanceOf(Doctrine\SqlAdapter::class, $this->adapterFor('sql'));
    }

    /**
     * Tests the FalkorDB driver gives the store a FalkorDB adapter.
     */
    #[RequiresPhpExtension('redis')]
    public function testFalkor(): void
    {
        self::assertInstanceOf(Falkor\FalkorAdapter::class, $this->adapterFor('falkordb'));
    }

    /**
     * Tests the Valkey driver gives the store a Valkey/Redis adapter.
     */
    #[RequiresPhpExtension('redis')]
    public function testValkey(): void
    {
        self::assertInstanceOf(Redis\RedisAdapter::class, $this->adapterFor('valkey'));
    }

    /**
     * Tests the Neo4j driver gives the store a Neo4j adapter.
     */
    public function testNeo4j(): void
    {
        // the client connects lazily
        self::assertInstanceOf(Neo4j\Neo4jAdapter::class, $this->adapterFor('neo4j'));
    }

    /**
     * Tests the LadybugDB driver gives the store a LadybugDB adapter.
     */
    #[RequiresPhpExtension('ladybug')]
    public function testLadybug(): void
    {
        self::assertInstanceOf(Ladybug\LadybugAdapter::class, $this->adapterFor('ladybug'));
    }

    /**
     * Tests the file connection gives the store a file adapter.
     */
    public function testFile(): void
    {
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $this->adapterFor('file'));
    }

    /**
     * Tests an unknown scheme is rejected with a clear message.
     */
    public function testUnknownScheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot pick a graph adapter for the DSN scheme "bogus"');
        $this->adapterFor('bogus');
    }

    /**
     * Tests the default is the first connection with a non-empty DSN.
     */
    public function testDefault(): void
    {
        $this->useConnections(['SQLITE_URL' => 'sqlite:///:memory:', 'FILE_URL' => 'file:///tmp/graph-services-test']);
        $container = $this->container();
        $container->addCompilerPass(new PublicPass(GraphStoreInterface::class));
        $container->addCompilerPass(new PublicPass(DependencyInjection\GraphServiceRegistrar::ADAPTERS));
        $container->compile(true);

        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        // mysql and postgres have no value, so sqlite is first
        self::assertInstanceOf(Doctrine\SqlAdapter::class, $store->adapter);
        $adapters = $container->get(DependencyInjection\GraphServiceRegistrar::ADAPTERS);
        self::assertInstanceOf(DependencyInjection\GraphAdapterLocator::class, $adapters);
        // the connections with an empty DSN are skipped
        self::assertSame(['sqlite', 'file'], array_keys($adapters->getProvidedServices()));
    }

    /**
     * Tests graph.default selects a connection other than the first.
     */
    public function testDefaultConfigured(): void
    {
        $this->useConnections(['SQLITE_URL' => 'sqlite:///:memory:', 'FILE_URL' => 'file:///tmp/graph-services-test'], 'file');
        $container = $this->container();
        $container->addCompilerPass(new PublicPass(GraphStoreInterface::class));
        $container->compile(true);

        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);
        self::assertInstanceOf(Adapter\File\FileAdapter::class, $store->adapter);
    }

    /**
     * Tests compiling with no connection says so.
     */
    public function testNoConnection(): void
    {
        $this->useConnections([]);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('No graph connection is configured');
        $this->container()->compile(true);
    }

    /**
     * Restores each changed env var.
     *
     * Other tests read the env vars to decide whether a real server is
     * configured, so each variable goes back exactly.
     */
    protected function tearDown(): void
    {
        foreach ($this->savedEnvironment as $name => $original) {
            if (false === $original) {
                unset($_ENV[$name]);
                putenv($name);
            } else {
                $_ENV[$name] = $original;
                putenv("{$name}={$original}");
            }
        }
        $this->savedEnvironment = [];
    }

    private function setEnvironment(string $name, string $value): void
    {
        $this->savedEnvironment[$name] ??= getenv($name);
        $_ENV[$name] = $value;
        putenv("{$name}={$value}");
    }

    /**
     * Sets the DSN of the given connections and empties every other variable in graph.yaml.
     *
     * @param array<string, string> $dsns
     *   the DSN by env var, e.g. ['SQLITE_URL' => 'sqlite:///:memory:']
     */
    private function useConnections(array $dsns, ?string $default = null): void
    {
        $this->setEnvironment('GRAPH_DEFAULT', $default ?? '');
        foreach (['DATABASE_URL', 'POSTGRES_URL', 'SQLITE_URL', 'FALKORDB_URL', 'NEO4J_URL', 'VALKEY_URL', 'LADYBUG_URL', 'FILE_URL'] as $name) {
            $this->setEnvironment($name, $dsns[$name] ?? '');
        }
    }

    private function useDriver(string $driver): void
    {
        $this->useConnections(match ($driver) {
            'sql' => ['SQLITE_URL' => 'sqlite:///:memory:'],
            'falkordb' => ['FALKORDB_URL' => sprintf('falkordb://%s:6379/services_test', Tests\Env::require('FALKORDB_TEST_HOST'))],
            'valkey' => ['VALKEY_URL' => sprintf('valkey://%s:%d/services_test', Tests\Env::require('VALKEY_TEST_HOST'), (int) (Tests\Env::get('VALKEY_TEST_PORT') ?? 6379))],
            'neo4j' => ['NEO4J_URL' => Tests\Env::require('NEO4J_TEST_URL')],
            'ladybug' => ['LADYBUG_URL' => 'ladybug://:memory:'],
            'file' => ['FILE_URL' => 'file://' . sys_get_temp_dir() . '/graph-services-test'],
            default => ['DATABASE_URL' => $driver . '://nowhere'],
        });
    }

    private function adapterFor(string $driver): Adapter\GraphAdapterInterface
    {
        $this->useDriver($driver);
        $container = $this->container();
        $container->addCompilerPass(new PublicPass(GraphStoreInterface::class));
        $container->compile(true);

        $store = $container->get(GraphStoreInterface::class);
        self::assertInstanceOf(AdapterGraphStore::class, $store);

        return $store->adapter;
    }

    /**
     * Builds an app container before compiling: graph.yaml, the extension and the pass.
     */
    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new Bundle\GraphBundle\DependencyInjection\GraphExtension());
        (new YamlFileLoader($container, new FileLocator(__DIR__ . '/Fixtures')))->load('graph.yaml');
        $container->addCompilerPass(new Bundle\GraphBundle\DependencyInjection\GraphServicesPass());

        return $container;
    }
}

/**
 * Makes one service public once the pass has registered the service, so the test can fetch the service.
 */
final class PublicPass implements CompilerPassInterface
{
    public function __construct(
        private readonly string $id,
    ) {
    }

    public function process(ContainerBuilder $container): void
    {
        $container->hasAlias($this->id)
            ? $container->getAlias($this->id)->setPublic(true)
            : $container->getDefinition($this->id)->setPublic(true);
    }
}

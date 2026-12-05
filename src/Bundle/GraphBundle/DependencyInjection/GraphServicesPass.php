<?php

/*
 * This file is part of dpi/graph-bundle.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bundle\GraphBundle\DependencyInjection;

use Dpi\Graph\Console;
use Dpi\Graph\DependencyInjection;

use function Safe\preg_replace_callback;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Registers the graph services and commands from the `graph:` config.
 *
 * Skips each connection whose DSN resolves to an empty string, e.g.
 * `%env(FALKORDB_URL)%` with FALKORDB_URL unset or blank, so the connection is
 * neither built nor in the adapter locator. GraphServiceRegistrar then
 * registers the remaining connections. GraphBundle adds this pass.
 *
 * @internal
 */
final class GraphServicesPass implements CompilerPassInterface
{
    private const array COMMANDS = [
        Console\Command\GraphLoadCommand::class,
        Console\Command\GraphBenchCommand::class,
        Console\Command\GraphResetCommand::class,
    ];

    public function process(ContainerBuilder $container): void
    {
        $dsns = $this->connections($container);
        if ([] === $dsns) {
            throw new \LogicException('No graph connection is configured: set one of the env vars under graph.connections in config/packages/graph.yaml');
        }

        DependencyInjection\GraphServiceRegistrar::register($container, $dsns, $container->hasParameter('graph.default') ? $container->getParameter('graph.default') : null);

        foreach (self::COMMANDS as $command) {
            $container->setDefinition($command, (new Definition($command))
                ->setAutowired(true)
                ->addTag('console.command'));
        }
    }

    /**
     * Returns the configured connections with a non-empty DSN, in order.
     *
     * @return array<string, string>
     */
    private function connections(ContainerBuilder $container): array
    {
        $configured = $container->hasParameter('graph.connections') ? $container->getParameter('graph.connections') : [];
        if (!is_array($configured)) {
            return [];
        }

        $kept = [];
        foreach ($configured as $name => $dsn) {
            if (!is_string($dsn)) {
                continue;
            }
            $resolved = $container->resolveEnvPlaceholders($dsn);
            if (is_string($resolved) && '' !== trim($this->withEnv($container, $resolved))) {
                $kept[(string) $name] = $dsn;
            }
        }

        return $kept;
    }

    /**
     * Replaces each `%env(...)%` in the DSN with the current value of the variable.
     *
     * The value comes from the real environment, else from the `env(NAME)`
     * parameter, else is an empty string.
     */
    private function withEnv(ContainerBuilder $container, string $dsn): string
    {
        return preg_replace_callback('/%env\(([^)]+)\)%/', static function (array $matches) use ($container): string {
            $processors = explode(':', $matches[1]);
            $name = array_pop($processors);
            $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
            if (false === $value) {
                $value = $container->hasParameter("env({$name})") ? $container->getParameter("env({$name})") : '';
            }

            return is_scalar($value) ? (string) $value : '';
        }, $dsn);
    }
}

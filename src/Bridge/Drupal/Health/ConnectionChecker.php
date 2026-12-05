<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Health;

use Dpi\Graph\Adapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Id;

use function Safe\preg_replace;

use Symfony\Component\Stopwatch\Stopwatch;

/**
 * Checks each graph connection with a heartbeat.
 *
 * The heartbeat makes one round trip with the connection adapter. The heartbeat
 * looks up a node that does not exist, with a zero-hop fewestHops().
 */
final class ConnectionChecker
{
    /**
     * A node id that no graph has, so the lookup finds nothing after a real query.
     */
    public const PING = 'graph:ping';

    public function __construct(
        private readonly DependencyInjection\GraphAdapterLocator $adapters,
    ) {
    }

    /**
     * @return list<ConnectionHealth>
     */
    public function checkAll(): array
    {
        $health = [];
        foreach (array_keys($this->adapters->getProvidedServices()) as $name) {
            $health[] = $this->checkConnection((string) $name);
        }

        return $health;
    }

    /**
     * Checks one connection by name.
     *
     * With a namespace, the check runs in that namespace of the connection
     * (withNamespace()). The check fails when the adapter cannot be built, or
     * does not accept the namespace.
     */
    public function checkConnection(string $name, ?string $namespace = null): ConnectionHealth
    {
        $event = (new Stopwatch(true))->start($name);
        try {
            $graph = $this->adapters->get($name);
            if (null !== $namespace) {
                $graph = $graph->withNamespace($namespace);
            }
        } catch (\Throwable $e) {
            return new ConnectionHealth($name, null, $event->stop()->getDuration(), self::error($e));
        }

        return $this->check($name, $graph);
    }

    public function check(string $name, Adapter\GraphAdapterInterface $graph): ConnectionHealth
    {
        $event = (new Stopwatch(true))->start($name);
        try {
            (new AdapterGraphStore($graph))->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: Id\NodeId::of(self::PING),
                to: Id\NodeId::of(self::PING),
                maxHops: 1,
            ));
            $error = null;
        } catch (\Throwable $e) {
            $error = self::error($e);
        }

        return new ConnectionHealth($name, $graph::class, $event->stop()->getDuration(), $error);
    }

    /**
     * Gets why the check failed, with any DSN hidden.
     *
     * A driver may quote the DSN that the connection failed on, including the
     * credentials.
     */
    private static function error(\Throwable $e): string
    {
        return preg_replace('~[a-z][a-z0-9+.-]*://\S+~i', '[DSN hidden]', $e->getMessage());
    }
}

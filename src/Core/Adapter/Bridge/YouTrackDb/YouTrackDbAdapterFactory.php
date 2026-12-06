<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb;

use Dpi\Graph\Adapter;

/**
 * Builds a YouTrackDbAdapter from a DSN such as youtrackdb://user:password@host:8182/database. The database defaults
 * to "graph" and the port to 8182. ensureSchema() needs a user with the database.create role, such as root.
 */
#[Adapter\Factory\AsGraphAdapter('YouTrackDB', ['youtrackdb'], 'youtrackdb://root:password@host:8182/graph', packages: ['phrity/websocket' => \WebSocket\Client::class])]
final class YouTrackDbAdapterFactory implements Adapter\Factory\GraphAdapterFactoryInterface
{
    public function create(Adapter\Factory\Dsn $dsn): YouTrackDbAdapter
    {
        if ('' === $dsn->getHost() || null === $dsn->getUser()) {
            throw new \InvalidArgumentException('A YouTrackDB DSN looks like youtrackdb://user:password@host:8182/database');
        }

        return new YouTrackDbAdapter(
            new GremlinClient($dsn->getHost(), $dsn->getPort(8182) ?? 8182, $dsn->getUser(), $dsn->getPassword() ?? ''),
            '' === ($database = ltrim($dsn->getPath() ?? '', '/')) ? 'graph' : $database,
        );
    }

    public function supports(Adapter\Factory\Dsn $dsn): bool
    {
        return 'youtrackdb' === $dsn->getScheme();
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Health;

/**
 * The heartbeat of one graph connection.
 *
 * The health says whether a round trip to the connection worked, and how long
 * the trip took. The health contains no DSN, so the health is safe to show.
 */
final readonly class ConnectionHealth
{
    /**
     * @param string $name
     *   the connection name
     * @param string|null $adapter
     *   the adapter class, when the adapter could be built
     * @param float $ms
     *   milliseconds for the round trip, including connecting and the query.
     *   When the check failed, the time until the failure. When building the
     *   adapter failed, the time to build the adapter.
     * @param string|null $error
     *   why the check failed, or null when healthy
     */
    public function __construct(
        public string $name,
        public ?string $adapter,
        public float $ms,
        public ?string $error = null,
    ) {
    }

    public function ok(): bool
    {
        return null === $this->error;
    }
}

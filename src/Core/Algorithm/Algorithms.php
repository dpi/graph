<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm;

/**
 * A set of algorithm services, keyed by the algorithm interface each service is
 * for.
 */
final readonly class Algorithms
{
    /**
     * @param array<class-string<Algorithm>, Algorithm> $services
     *   the services, keyed by algorithm interface
     *
     * @throws \LogicException
     *   when a service does not implement the interface it is keyed by
     */
    public function __construct(
        private array $services = [],
    ) {
        foreach ($services as $algorithm => $service) {
            if (!$service instanceof $algorithm) {
                throw new \LogicException(sprintf('The service for %s is a %s', $algorithm, $service::class));
            }
        }
    }

    /**
     * A copy with the service for an algorithm interface, which replaces an
     * existing service for the interface.
     *
     * @template T of Algorithm
     *
     * @param class-string<T> $algorithm
     *   the algorithm interface
     * @param T $service
     *   the service
     */
    public function with(string $algorithm, Algorithm $service): self
    {
        return new self([$algorithm => $service] + $this->services);
    }

    /**
     * The service for an algorithm interface.
     *
     * @template T of Algorithm
     *
     * @param class-string<T> $algorithm
     *   the algorithm interface
     *
     * @return T|null
     *   the service, or null when there is no service for the interface
     */
    public function get(string $algorithm): ?Algorithm
    {
        $service = $this->services[$algorithm] ?? null;

        // The constructor checked each service, so the check narrows the type
        // to T.
        return $service instanceof $algorithm ? $service : null;
    }

    /**
     * Whether there is a service for an algorithm interface.
     *
     * @param class-string<Algorithm> $algorithm
     *   the algorithm interface
     */
    public function has(string $algorithm): bool
    {
        return isset($this->services[$algorithm]);
    }
}

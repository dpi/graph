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
 * Implements AlgorithmProviderInterface from the services in algorithms().
 *
 * @phpstan-require-implements AlgorithmProviderInterface
 */
trait AlgorithmProviderTrait
{
    final public function algorithm(string $algorithm): Algorithm
    {
        return $this->algorithms()->get($algorithm) ?? throw new UnsupportedAlgorithmException($algorithm, static::class);
    }

    final public function supports(string $algorithm): bool
    {
        return $this->algorithms()->has($algorithm);
    }

    /**
     * The services.
     *
     * The services are built on each call, so each service uses the current
     * node and props factories.
     */
    abstract protected function algorithms(): Algorithms;
}

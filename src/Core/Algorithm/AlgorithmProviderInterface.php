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
 * Returns the service for an algorithm interface.
 */
interface AlgorithmProviderInterface
{
    /**
     * @template T of Algorithm
     *
     * @param class-string<T> $algorithm
     *   the algorithm interface
     *
     * @return T
     *
     * @throws UnsupportedAlgorithmException
     *   when the algorithm is not supported
     */
    public function algorithm(string $algorithm): Algorithm;

    /**
     * Whether algorithm() has a service for the algorithm.
     *
     * @param class-string<Algorithm> $algorithm
     */
    public function supports(string $algorithm): bool;
}

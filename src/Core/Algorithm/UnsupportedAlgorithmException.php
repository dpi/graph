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
 * Thrown by AlgorithmProviderInterface::algorithm() when the algorithm is not supported.
 */
final class UnsupportedAlgorithmException extends \LogicException
{
    /**
     * @param class-string $algorithm
     * @param class-string $provider
     */
    public function __construct(
        public readonly string $algorithm,
        string $provider,
    ) {
        parent::__construct(sprintf('%s has no service for %s', $provider, $algorithm));
    }
}

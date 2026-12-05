<?php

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

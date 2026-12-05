<?php

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection\Tests\Double;

use Psr\Container\ContainerInterface;

/**
 * A service that autowires the graph locators by constructor argument name.
 */
final readonly class LocatorConsumer
{
    public function __construct(
        public ContainerInterface $graphAdapters,
        public ContainerInterface $graphBaseAdapters,
        public ContainerInterface $graphSources,
    ) {
    }
}

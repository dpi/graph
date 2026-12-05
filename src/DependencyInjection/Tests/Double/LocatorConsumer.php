<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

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

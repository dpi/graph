<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection;

use Dpi\Graph\Adapter;
use Symfony\Contracts\Service\ServiceLocatorTrait;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Locates graph connection adapters by connection name.
 *
 * The GraphServiceRegistrar::ADAPTERS and GraphServiceRegistrar::BASE_ADAPTERS
 * services are instances of this class, and the ADAPTERS service is
 * autowirable by this class name. Only the requested adapter is built.
 *
 * @implements ServiceProviderInterface<Adapter\GraphAdapterInterface>
 */
final class GraphAdapterLocator implements ServiceProviderInterface
{
    use ServiceLocatorTrait {
        get as private locate;
    }

    public function get(string $id): Adapter\GraphAdapterInterface
    {
        $adapter = $this->locate($id);
        if (!$adapter instanceof Adapter\GraphAdapterInterface) {
            throw new \LogicException(sprintf('The "%s" graph connection is not a %s', $id, Adapter\GraphAdapterInterface::class));
        }

        return $adapter;
    }

    /**
     * @return list<string>
     *   the name of each connection
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->getProvidedServices()));
    }
}

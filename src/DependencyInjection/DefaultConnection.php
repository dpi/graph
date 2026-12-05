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
use Psr\Container\ContainerInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Finds the default graph connection.
 *
 * GraphServiceRegistrar uses this class as the factory of the
 * GraphAdapterInterface service and of the AdapterGraphStore connection name.
 * The default connection name may be an env placeholder, so the name is only
 * known at runtime.
 *
 * @internal
 */
final class DefaultConnection
{
    /**
     * Gets the default connection adapter from the connection locator.
     *
     * @param string|null $default
     *   the default connection name; null or a blank string uses $first
     * @param string $first
     *   the name of the first connection defined
     * @param ContainerInterface $connections
     *   the connection adapters, keyed by connection name
     *
     * @throws \InvalidArgumentException
     *   when the connection locator has no connection with the default name
     * @throws \LogicException
     *   when the connection service is not a GraphAdapterInterface
     */
    public static function adapter(?string $default, string $first, ContainerInterface $connections): Adapter\GraphAdapterInterface
    {
        $name = self::name($default, $first);

        if (!$connections->has($name)) {
            $known = $connections instanceof ServiceProviderInterface ? implode(', ', array_keys($connections->getProvidedServices())) : $first;
            throw new \InvalidArgumentException(sprintf('The default graph connection must be one of [%s], got "%s"', $known, $name));
        }

        $adapter = $connections->get($name);
        if (!$adapter instanceof Adapter\GraphAdapterInterface) {
            throw new \LogicException(sprintf('The "%s" graph connection is not a %s', $name, Adapter\GraphAdapterInterface::class));
        }

        return $adapter;
    }

    /**
     * Gets the default connection name.
     *
     * @param string|null $default
     *   the default connection name, e.g. ` file `; null or a blank string
     *   uses $first
     * @param string $first
     *   the name of the first connection defined
     *
     * @return string
     *   the trimmed default connection name, e.g. `file`
     */
    public static function name(?string $default, string $first): string
    {
        return null === $default || '' === trim($default) ? $first : trim($default);
    }
}

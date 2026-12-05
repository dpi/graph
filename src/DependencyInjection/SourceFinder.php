<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection;

use Dpi\Graph\Source;
use Psr\Container\ContainerInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Finds a graph source by name in the source locator.
 *
 * The source locator is the GraphServiceRegistrar::SOURCES service.
 *
 * @internal
 */
final class SourceFinder
{
    /**
     * @param ContainerInterface $sources
     *   the graph sources, keyed by AsGraphSource name
     * @param mixed $name
     *   the source name, for example `demo`
     *
     * @throws \InvalidArgumentException
     *   when $name is not a string, or the source locator has no source with
     *   that name
     * @throws \LogicException
     *   when the source service is not a GraphSourceInterface
     */
    public static function find(ContainerInterface $sources, mixed $name): Source\GraphSourceInterface
    {
        $name = self::check($sources, $name);
        $source = $sources->get($name);
        if (!$source instanceof Source\GraphSourceInterface) {
            throw new \LogicException(sprintf('The "%s" graph source is not a %s', $name, Source\GraphSourceInterface::class));
        }

        return $source;
    }

    /**
     * Checks that the source locator has a source with the name, without
     * building the source.
     *
     * @param ContainerInterface $sources
     *   the graph sources, keyed by AsGraphSource name
     * @param mixed $name
     *   the source name, for example `demo`
     *
     * @return string
     *   the source name
     *
     * @throws \InvalidArgumentException
     *   when $name is not a string, or the source locator has no source with
     *   that name
     */
    public static function check(ContainerInterface $sources, mixed $name): string
    {
        if (!is_string($name) || !$sources->has($name)) {
            $known = $sources instanceof ServiceProviderInterface ? implode(', ', array_keys($sources->getProvidedServices())) : '?';
            throw new \InvalidArgumentException(sprintf('The graph source must be one of [%s], got "%s"', $known, is_string($name) ? $name : get_debug_type($name)));
        }

        return $name;
    }
}

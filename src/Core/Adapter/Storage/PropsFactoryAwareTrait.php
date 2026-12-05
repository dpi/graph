<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Storage;

use Dpi\Graph\Adapter;
use Dpi\Graph\Edge;
use Dpi\Graph\Props;

/**
 * Implements PropsFactoryAwareInterface.
 *
 * The adapter uses PropsFactory until another factory is set.
 *
 * NodeFactoryAwareTrait::nodeOf() uses the props factory for node props.
 * edgePropsOf(), edgeOf(), pathEdges() and EdgeQuery use the props factory for
 * edge props.
 *
 * @phpstan-require-implements Adapter\Storage\PropsFactoryAwareInterface
 */
trait PropsFactoryAwareTrait
{
    private ?Props\PropsFactoryInterface $propsFactory = null;

    final public function setPropsFactory(Props\PropsFactoryInterface $propsFactory): void
    {
        $this->propsFactory = $propsFactory;
    }

    final protected function propsFactory(): Props\PropsFactoryInterface
    {
        return $this->propsFactory ??= new Props\PropsFactory();
    }

    /**
     * The StorageIds for the id property (IdPropertyTrait).
     */
    abstract protected function storageIds(): StorageIds;

    /**
     * Converts stored edge props into the props factory class.
     *
     * @param array<mixed> $props
     */
    final protected function edgePropsOf(Edge\Edge $edge, array $props): Props\EdgePropsInterface
    {
        return $this->propsFactory()->createEdgeProps($edge, Props\EdgeProps::of($props));
    }

    /**
     * Builds a path edge from stored data.
     *
     * - $from and $to are the stored node ids.
     * - The props factory sets the class of $props.
     *
     * @param array<mixed> $props
     */
    final protected function edgeOf(string $from, string $to, array $props): Edge\EdgeWithProps
    {
        $edge = $this->storageIds()->edge($from, $to);

        return new Edge\EdgeWithProps($edge, $this->edgePropsOf($edge, $props));
    }

    /**
     * Builds the edges between the steps of a saved path, in order.
     *
     * Each edge has the stored edge properties, or `missing: true` when no edge
     * exists between the two steps.
     *
     * @param list<string> $steps
     *   the qualified ids of the path nodes, in order
     * @param array<string, array<string,mixed>> $edges
     *   the edges between steps, keyed by "from\0to"
     *
     * @return list<Edge\EdgeWithProps>
     */
    final protected function pathEdges(array $steps, array $edges): array
    {
        $links = [];
        for ($i = 1, $n = count($steps); $i < $n; $i++) {
            [$from, $to] = [$steps[$i - 1], $steps[$i]];
            $links[] = $this->edgeOf($from, $to, $edges["{$from}\0{$to}"] ?? ['missing' => true]);
        }

        return $links;
    }

    /**
     * Copies the props factory to another adapter instance, such as the
     * instance from withNamespace().
     *
     * @template T of self
     *
     * @param T $adapter
     *
     * @return T
     */
    final protected function keepPropsFactory(self $adapter): self
    {
        $adapter->propsFactory = $this->propsFactory;

        return $adapter;
    }
}

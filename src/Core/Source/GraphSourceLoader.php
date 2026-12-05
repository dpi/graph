<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source;

use Dpi\Graph\Adapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Sync\Origins;

/**
 * Loads a GraphSourceInterface into a store, and merges with existing data.
 *
 * Several sources can yield the same node, and the store merges the properties.
 * The node `origins` combine the stored origins with the source origins, so a
 * later sync of either source keeps the node.
 */
final class GraphSourceLoader
{
    /**
     * The number of nodes to read from the store at once, for the stored
     * origins.
     */
    private const CHUNK = 500;

    /**
     * @param (\Closure('nodes'|'edges'): void)|null $progress
     *   called after each node or edge loads, with 'nodes' or 'edges'
     */
    public static function load(GraphSourceInterface $source, GraphStoreInterface $graph, ?\Closure $progress = null): Loaded
    {
        $counts = ['nodes' => 0, 'edges' => 0, 'paths' => 0];
        $files = [];

        $graph->import(
            (static function () use ($source, $graph, $progress, &$counts): \Generator {
                foreach (self::withOrigins($source->nodes(), $graph) as $node => $props) {
                    yield $node => $props;
                    $counts['nodes']++;
                    $progress?->__invoke('nodes');
                }
            })(),
            (static function () use ($source, $progress, &$counts): \Generator {
                foreach ($source->edges() as $edge => $props) {
                    yield $edge => $props;
                    $counts['edges']++;
                    $progress?->__invoke('edges');
                }
            })(),
        );

        foreach ($source->paths() as $path) {
            $graph->savePath($path->id, $path->nodes, $path->props);
            $counts['paths']++;
        }
        if ($graph instanceof AdapterGraphStore && $graph->adapter instanceof Adapter\File\FileAdapter) {
            // A FileAdapter writes files only on save().
            $files = $graph->adapter->save();
        }

        return new Loaded($counts['nodes'], $counts['edges'], $counts['paths'], $files);
    }

    /**
     * Yields the nodes, and adds the stored origins of each node to the source
     * origins.
     *
     * Reads the store in chunks of nodes. A node without `origins` is yielded
     * unchanged.
     *
     * @param iterable<Node\NodeInterface, Props\NodePropsInterface> $nodes
     *
     * @return \Generator<Node\NodeInterface, Props\NodePropsInterface>
     */
    private static function withOrigins(iterable $nodes, GraphStoreInterface $graph): \Generator
    {
        $chunk = [];
        foreach ($nodes as $node => $props) {
            $chunk[] = new Node\NodeWithProps($node, $props);
            if (self::CHUNK === count($chunk)) {
                yield from self::mergeOrigins($chunk, $graph);
                $chunk = [];
            }
        }
        yield from self::mergeOrigins($chunk, $graph);
    }

    /**
     * @param list<Node\NodeWithProps> $chunk
     *   a duplicate node appears twice in the chunk, and the store merges both
     *
     * @return \Generator<Node\NodeInterface, Props\NodePropsInterface>
     */
    private static function mergeOrigins(array $chunk, GraphStoreInterface $graph): \Generator
    {
        $ids = [];
        foreach ($chunk as $entry) {
            if (null !== $entry->props->origins()) {
                $ids[] = $entry->node->id();
            }
        }
        /** @var Id\IdMap<Id\NodeId, list<Id\NodeId>> $stored */
        $stored = new Id\IdMap();
        foreach ([] === $ids ? [] : $graph->nodes(new Filter\Criteria\NodeCriteria(ids: $ids)) as $node => $props) {
            $origins = $props->origins();
            if (null !== $origins) {
                $stored[$node->id()] = $origins;
            }
        }

        foreach ($chunk as $entry) {
            $before = $stored->get($entry->node->id());
            yield $entry->node => null === $before ? $entry->props : $entry->props->withOrigins([...$before, ...$entry->props->origins() ?? []]);
        }
    }
}

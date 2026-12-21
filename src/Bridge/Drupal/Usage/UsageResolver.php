<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Usage;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;

/**
 * Finds where a node is used, and what the node uses.
 *
 *  - usedBy() follows references back to the nodes that use the start node.
 *  - uses() follows references out to the nodes that the start node uses.
 *
 * Stops and carriers are selectors of node properties. The search ends at a
 * stop and passes through a carrier.
 *
 * The search returns only the node before each reached node, so the edges
 * along each usage trail are read afterwards. Each distinct edge is one
 * fewestHops() query of one hop. Profiling is opt in, with withProfiling().
 *
 * The searches follow every edge. With a perspective (withPerspective()), the
 * searches follow only the edges in the perspective, such as the edges of the
 * current revisions.
 */
final class UsageResolver
{
    private Bridge\Profile\Profiling $profiling = Bridge\Profile\Profiling::Off;

    private ?Bridge\Revision\Perspective $perspective = null;

    public function __construct(
        private readonly GraphStoreInterface $graph,
    ) {
    }

    /**
     * Finds the stops that use the start node.
     *
     * With no stops, finds everything that uses the start node except
     * the carriers. With Reach::Direct, finds what references the start node
     * itself, except carriers.
     *
     * @param Id\NodeId $nodeId
     *   the start node
     * @param list<Filter\Selector> $stops
     *   the nodes where the search ends
     * @param list<Filter\Selector> $carriers
     *   the nodes that are passed through and not listed when there are no
     *   stops, or with Reach::Direct
     * @param int $maxHops
     *   the maximum number of references between a stop and the start node,
     *   kept within the store limit
     * @param Reach $reach
     *   how far to follow references back: to the stops, or through the
     *   carriers and one reference more. Direct passes through a carrier, but
     *   ends at a stop.
     *
     * @return UsageResult
     *   nearest first, then by node id. Each trail runs from the stop towards
     *   the start node.
     */
    public function usedBy(
        Id\NodeId $nodeId,
        array $stops,
        array $carriers = [],
        int $maxHops = Algorithm\Reachable\ReachableQuery::MAX_HOPS,
        Reach $reach = Reach::Full,
    ): UsageResult {
        return $this->search(
            nodeId: $nodeId,
            direction: Traversal\Direction::In,
            terminals: self::terminals($stops, $carriers, $reach),
            maxHops: $maxHops,
            listed: self::listedForUsedBy($stops, $carriers, $reach),
        );
    }

    /**
     * Counts the usages that usedBy() lists, without reading the references
     * of each usage.
     *
     * @param Id\NodeId $nodeId
     *   the start node
     * @param list<Filter\Selector> $stops
     *   the nodes where the search ends
     * @param list<Filter\Selector> $carriers
     *   the nodes that are passed through and not counted when there are no
     *   stops, or with Reach::Direct
     * @param int $maxHops
     *   the maximum number of references between a stop and the start node,
     *   kept within the store limit
     * @param Reach $reach
     *   how far to follow references back
     *
     * @return int<0, max>
     */
    public function countUsedBy(
        Id\NodeId $nodeId,
        array $stops,
        array $carriers = [],
        int $maxHops = Algorithm\Reachable\ReachableQuery::MAX_HOPS,
        Reach $reach = Reach::Full,
    ): int {
        return $this->countListed(
            nodeId: $nodeId,
            direction: Traversal\Direction::In,
            terminals: self::terminals($stops, $carriers, $reach),
            maxHops: $maxHops,
            listed: self::listedForUsedBy($stops, $carriers, $reach),
        );
    }

    /**
     * Finds what the start node uses.
     *
     * The result is everything that the start node references, directly or
     * through carriers, up to and including stops.
     *
     * @param Id\NodeId $nodeId
     *   the start node
     * @param list<Filter\Selector> $stops
     *   the nodes where the search ends
     * @param list<Filter\Selector> $carriers
     *   the nodes that are passed through and not listed. A stop among the
     *   carriers is still a stop.
     * @param Reach $reach
     *   how far to follow references: to the stops, or through the carriers
     *   and one reference more. Direct passes through a carrier, but ends at
     *   a stop.
     *
     * @return UsageResult
     *   nearest first, then by node id. Each trail runs from the start node
     *   towards what is used.
     */
    public function uses(
        Id\NodeId $nodeId,
        array $stops,
        array $carriers,
        int $maxHops = Algorithm\Reachable\ReachableQuery::MAX_HOPS,
        Reach $reach = Reach::Full,
    ): UsageResult {
        return $this->search(
            nodeId: $nodeId,
            direction: Traversal\Direction::Out,
            terminals: self::terminals($stops, $carriers, $reach),
            maxHops: $maxHops,
            listed: self::listedDirectly($stops, $carriers),
        );
    }

    /**
     * Counts the usages that uses() lists, without reading the references of
     * each usage.
     *
     * @param Id\NodeId $nodeId
     *   the start node
     * @param list<Filter\Selector> $stops
     *   the nodes where the search ends
     * @param list<Filter\Selector> $carriers
     *   the nodes that are passed through and not counted. A stop among the
     *   carriers is still a stop.
     * @param Reach $reach
     *   how far to follow references
     *
     * @return int<0, max>
     */
    public function countUses(
        Id\NodeId $nodeId,
        array $stops,
        array $carriers,
        int $maxHops = Algorithm\Reachable\ReachableQuery::MAX_HOPS,
        Reach $reach = Reach::Full,
    ): int {
        return $this->countListed(
            nodeId: $nodeId,
            direction: Traversal\Direction::Out,
            terminals: self::terminals($stops, $carriers, $reach),
            maxHops: $maxHops,
            listed: self::listedDirectly($stops, $carriers),
        );
    }

    /**
     * Makes a copy of the resolver that profiles the resolver queries as asked.
     */
    #[\NoDiscard]
    public function withProfiling(Bridge\Profile\Profiling $profiling): self
    {
        return clone($this, ['profiling' => $profiling]);
    }

    /**
     * Makes a copy that follows only the edges in a perspective, such as the
     * references of the current revisions.
     *
     * @param Bridge\Revision\Perspective|null $perspective
     *   null to follow every edge
     */
    #[\NoDiscard]
    public function withPerspective(?Bridge\Revision\Perspective $perspective): self
    {
        return clone($this, ['perspective' => $perspective]);
    }

    /**
     * @param Filter\Terminals $terminals
     *   the nodes that the search reaches but does not pass
     * @param \Closure(Props\NodePropsInterface): bool $listed
     *   checks whether a node with these properties is listed
     */
    private function search(
        Id\NodeId $nodeId,
        Traversal\Direction $direction,
        Filter\Terminals $terminals,
        int $maxHops,
        \Closure $listed,
    ): UsageResult {
        [$reached, $timing] = $this->reach($nodeId, $direction, $terminals, $maxHops);

        $usages = [];
        foreach ($reached as $end => $props) {
            if (!$listed($props)) {
                continue;
            }

            // via leads back to the start node. Towards the start node, the
            // via runs inwards, so from the user. Back against the references, the via
            // runs outwards, so is reversed to run from the user.
            $ids = [];
            for ($at = $reached->via($end); $at !== $nodeId; $at = $reached->via($at)) {
                $ids[] = $at;
            }
            $trail = new Node\Nodes();
            foreach (Traversal\Direction::Out === $direction ? array_reverse($ids) : $ids as $at) {
                $trail[$reached->node($at) ?? new Node\Node($at)] = $reached->props($at);
            }
            $usages[] = [new Node\NodeWithProps($end, $props), $reached->hops($end), $trail];
        }

        /** @var Id\IdMap<Edge\Edge, array{0: Edge\EdgeWithProps, 1: Bridge\Profile\Timing|null}> $edges each edge and the edge lookup timing */
        $edges = new Id\IdMap();
        $filter = $this->perspective?->filter();

        return new UsageResult(
            usages: array_map(
                callback: function (array $usage) use ($nodeId, $direction, $edges, $filter): Usage {
                    [$end, $hops, $trail] = $usage;
                    $ids = [$end->node->id(), ...$trail->ids()];
                    $ids = Traversal\Direction::Out === $direction
                        ? [$nodeId, ...array_slice($ids, 1), $ids[0]]
                        : [...$ids, $nodeId];

                    $path = new Edge\Edges();
                    $timings = [];
                    for ($i = 1; $i < count($ids); $i++) {
                        [$from, $to] = [$ids[$i - 1], $ids[$i]];
                        $edgeId = Edge\Edge::of(new Node\Node($from), new Node\Node($to));
                        $known = $edges->get($edgeId);
                        if (null !== $known) {
                            [$edge, $timing] = $known;
                            $timing = $timing?->asShared();
                        } else {
                            [$path1, $timing] = Bridge\Profile\Timing::measure(
                                profiling: $this->profiling,
                                label: "fewestHops({$from}, {$to}, 1 hop)",
                                graph: $this->graph,
                                query: static fn (GraphStoreInterface $graph) => $graph
                                    ->algorithm(Algorithm\FewestHops\FewestHops::class)
                                    ->find(
                                        new Algorithm\FewestHops\FewestHopsQuery(
                                            from: $from,
                                            to: $to,
                                            maxHops: 1,
                                            filter: $filter,
                                        ),
                                    ),
                            );
                            $edge = $path1?->edges[0] ?? new Edge\EdgeWithProps($edgeId, Props\EdgeProps::of());
                            $edges[$edgeId] = [$edge, $timing];
                        }
                        $path[$edgeId] = $edge->props;
                        if (null !== $timing) {
                            $timings[] = $timing;
                        }
                    }

                    return new Usage(end: $end, hops: $hops, trail: $trail, edges: $path, timings: $timings);
                },
                array: $usages,
            ),
            search: $timing,
            connection: $reached->connection,
        );
    }

    /**
     * @param Filter\Terminals $terminals
     *   the nodes that the search reaches but does not pass
     * @param \Closure(Props\NodePropsInterface): bool $listed
     *   checks whether a node with these properties is counted
     *
     * @return int<0, max>
     */
    private function countListed(
        Id\NodeId $nodeId,
        Traversal\Direction $direction,
        Filter\Terminals $terminals,
        int $maxHops,
        \Closure $listed,
    ): int {
        [$reached] = $this->reach($nodeId, $direction, $terminals, $maxHops);

        $count = 0;
        foreach ($reached as $props) {
            if ($listed($props)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * @param Filter\Terminals $terminals
     *   the nodes that the search reaches but does not pass
     *
     * @return array{0: Traversal\ReachableResult, 1: Bridge\Profile\Timing|null}
     *   what the search reached, and the search timing when profiling
     */
    private function reach(
        Id\NodeId $nodeId,
        Traversal\Direction $direction,
        Filter\Terminals $terminals,
        int $maxHops,
    ): array {
        $filter = $this->perspective?->filter();

        return Bridge\Profile\Timing::measure(
            profiling: $this->profiling,
            label: "reachable({$nodeId}, {$direction->name}, {$maxHops} hops)",
            graph: $this->graph,
            query: static fn (GraphStoreInterface $graph): Traversal\ReachableResult => $graph->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                from: $nodeId,
                maxHops: $maxHops,
                filter: $filter,
                direction: $direction,
                terminals: $terminals,
            )),
        );
    }

    /**
     * Gets the nodes that a search reaches but does not pass.
     *
     * - With Reach::Full, the terminals are the stops.
     * - With Reach::Direct, the terminals are the stops and every node that is
     *   not a carrier.
     *
     * @param list<Filter\Selector> $stops
     * @param list<Filter\Selector> $carriers
     */
    private static function terminals(array $stops, array $carriers, Reach $reach): Filter\Terminals
    {
        return match ($reach) {
            Reach::Full => Filter\Terminals::ofSelectors(...$stops),
            Reach::Direct => Filter\Terminals::ofSelectors(...$stops)->passingOnly(...$carriers),
        };
    }

    /**
     * Makes a closure that checks whether usedBy() lists a node.
     *
     * The closure takes the node props and returns TRUE when the node is
     * listed.
     *
     * With Reach::Full and at least one stop, only the stops are listed.
     * Otherwise, the stops and every node that is not a carrier are listed.
     *
     * @param list<Filter\Selector> $stops
     * @param list<Filter\Selector> $carriers
     *
     * @return \Closure(Props\NodePropsInterface): bool
     */
    private static function listedForUsedBy(array $stops, array $carriers, Reach $reach): \Closure
    {
        return (Reach::Direct === $reach || [] === $stops)
            ? self::listedDirectly($stops, $carriers)
            : static fn (Props\NodePropsInterface $props): bool => Filter\Selector::any($stops, $props);
    }

    /**
     * Makes a closure that checks whether uses() lists a node.
     *
     * The closure takes the node props and returns TRUE when the node is
     * listed.
     *
     * The stops and every node that is not a carrier are listed. usedBy()
     * lists nodes with the same check for Reach::Direct, or when there are no
     * stops.
     *
     * @param list<Filter\Selector> $stops
     * @param list<Filter\Selector> $carriers
     *
     * @return \Closure(Props\NodePropsInterface): bool
     */
    private static function listedDirectly(array $stops, array $carriers): \Closure
    {
        return static fn (Props\NodePropsInterface $props): bool => Filter\Selector::any($stops, $props) || !Filter\Selector::any($carriers, $props);
    }
}

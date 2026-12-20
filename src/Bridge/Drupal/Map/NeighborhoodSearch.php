<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Map;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Traversal;

/**
 * Searches the neighborhood of a node, for the map on the Graph tab.
 *
 * The neighborhood is every node within some hops of the node, and the edges
 * between those nodes, as stored in the graph. The search looks ahead past
 * carriers.
 *
 * The graph is read one hop at a time, and nothing is read twice. The
 * properties of each node, the edges of each node in each direction, whether
 * the user can view each node, and whether each carrier leads on are kept. What is kept depends on the current user, so a search is for one
 * user.
 */
final class NeighborhoodSearch
{
    /**
     * The properties of each node read.
     */
    private Node\Nodes $read;

    /**
     * Every edge read, with the edge properties.
     */
    private Edge\Edges $edges;

    /**
     * The edges of each node read in each direction, keyed by the Direction
     * name.
     *
     * The directions are out of the node and into the node.
     *
     * @var array<string, Id\IdMap<Id\NodeId, list<Edge\Edge>>>
     */
    private array $edgesOf = [];

    /**
     * Whether the user can view each node checked.
     *
     * @var Id\IdMap<Id\NodeId, bool>
     */
    private Id\IdMap $viewable;

    /**
     * Whether each carrier looked ahead from leads on, keyed by the Direction
     * name.
     *
     * @var array<string, Id\IdMap<Id\NodeId, bool>>
     */
    private array $leads = [];

    /**
     * @param list<Filter\Selector> $usesCarriers
     *   the carriers going out
     * @param list<Filter\Selector> $usedByCarriers
     *   the carriers going in
     * @param int $maxNodes
     *   the maximum number of nodes in a neighborhood, including the node
     *   searched around
     * @param Bridge\Revision\Perspective|null $perspective
     *   which edges the search follows, such as only the edges of the default
     *   revisions. Null follows every edge.
     */
    public function __construct(
        private readonly GraphStoreInterface $graph,
        private readonly NodeVisibility $visibility,
        private readonly array $usesCarriers = [],
        private readonly array $usedByCarriers = [],
        private readonly int $maxNodes = \PHP_INT_MAX,
        private readonly ?Bridge\Revision\Perspective $perspective = null,
    ) {
        $this->read = new Node\Nodes();
        $this->edges = new Edge\Edges();
        $this->viewable = new Id\IdMap();
        foreach (Traversal\Direction::cases() as $direction) {
            /** @var Id\IdMap<Id\NodeId, list<Edge\Edge>> $edgesOf */
            $edgesOf = new Id\IdMap();
            $this->edgesOf[$direction->name] = $edgesOf;
            /** @var Id\IdMap<Id\NodeId, bool> $leads */
            $leads = new Id\IdMap();
            $this->leads[$direction->name] = $leads;
        }
    }

    /**
     * Searches the neighborhood of a node: every node within $hops edges, in
     * the directions asked.
     *
     * With no direction, the neighborhood is the node alone.
     */
    public function around(Node\NodeWithProps $subject, int $hops, Traversal\Direction ...$directions): Neighborhood
    {
        $directions = array_values($directions);
        $this->read[$subject->node] = $subject->props;
        $nodes = new Node\Nodes();
        $nodes[$subject->node] = $subject->props;
        /** @var Id\IdMap<Id\NodeId, int> $hopsTo */
        $hopsTo = new Id\IdMap();
        $hopsTo[$subject->node->id()] = 0;
        // The edges between nodes of the neighborhood, and some edges to
        // skipped nodes.
        $found = new Edge\Edges();
        $frontier = [$subject->node->id()];
        $truncated = false;

        for ($hop = 1; $hop <= $hops && [] !== $frontier && !$truncated; ++$hop) {
            // The nodes one edge away from the frontier, in either direction,
            // that are not in the neighborhood yet. Each node has the
            // directions the node was reached in.
            /** @var Id\IdMap<Id\NodeId, list<Traversal\Direction>> $reachedIn */
            $reachedIn = new Id\IdMap();
            foreach ($directions as $direction) {
                foreach ($this->edgesOf($frontier, $direction) as $edge) {
                    $found[$edge] = $this->edges[$edge];
                    $other = $this->far($edge, $direction);
                    $in = $reachedIn->get($other, []);
                    if (!isset($hopsTo[$other]) && !\in_array($direction, $in, true)) {
                        $reachedIn[$other] = [...$in, $direction];
                    }
                }
            }

            // Of those nodes, keep the nodes the user can view, then look ahead
            // from the carriers among them.
            $this->load($reachedIn->keys());
            /** @var list<array{0: Node\NodeInterface, 1: list<Traversal\Direction>}> $next */
            $next = [];
            foreach ($reachedIn as $id => $in) {
                $node = $this->read->node($id);
                if (null !== $node && $this->isViewable($node)) {
                    $next[] = [$node, $in];
                }
            }
            foreach ($directions as $direction) {
                $carriers = [];
                foreach ($next as [$node, $in]) {
                    if (\in_array($direction, $in, true) && $this->isCarrier($node->id(), $direction)) {
                        $carriers[] = $node->id();
                    }
                }
                $this->lookAhead($carriers, $direction);
            }

            $frontier = [];
            foreach ($next as [$node, $in]) {
                if (!$this->shown($node->id(), $in)) {
                    continue;
                }
                if (\count($nodes) >= $this->maxNodes) {
                    $truncated = true;
                    break;
                }
                $nodes[$node] = $this->read[$node];
                $hopsTo[$node->id()] = $hop;
                $frontier[] = $node->id();
            }
        }

        // The edges of the last hop, which is not searched past. These are the
        // edges between two nodes of the last hop. One of the directions
        // searched is enough. An edge between two nodes of the last hop leads
        // out of one node and into the other. An edge between the last hop and
        // an earlier hop was found in the search of the earlier hop, which read
        // every direction searched.
        if ([] !== $directions) {
            foreach ($this->edgesOf($frontier, $directions[0]) as $edge) {
                $found[$edge] = $this->edges[$edge];
            }
        }

        $edges = new Edge\Edges();
        foreach ($found as $edge => $props) {
            if (isset($hopsTo[$edge->from->id()], $hopsTo[$edge->to->id()])) {
                $edges[$edge] = $props;
            }
        }

        return new Neighborhood($nodes, $hopsTo, $edges, $truncated);
    }

    /**
     * Looks ahead from the carriers reached in a direction.
     *
     * For each carrier, the lookahead checks whether the carrier leads on,
     * through carriers alone, to a node the user can view that is not a
     * carrier. The lookahead goes any number of edges on.
     *
     * Each level of carriers is one read. Carriers looked ahead from before are
     * not read again, or searched past.
     *
     * @param list<Id\NodeId> $carriers
     */
    private function lookAhead(array $carriers, Traversal\Direction $direction): void
    {
        $leads = $this->leads[$direction->name];
        $level = array_filter($carriers, static fn (Id\NodeId $id): bool => !isset($leads[$id]))
            |> array_values(...);
        if ([] === $level) {
            return;
        }
        /** @var Id\IdSet<Id\NodeId> $seen */
        $seen = new Id\IdSet();
        $seen->add(...$level);
        // The carriers that lead to each carrier.
        /** @var Id\IdMap<Id\NodeId, list<Id\NodeId>> $ledFrom */
        $ledFrom = new Id\IdMap();
        // The carriers found to lead on. The answer goes back to the carriers
        // that lead to these carriers.
        $leading = [];

        while ([] !== $level) {
            $edges = $this->edgesOf($level, $direction);
            $this->load(array_map(fn (Edge\Edge $edge): Id\NodeId => $this->far($edge, $direction), $edges));
            $level = [];
            foreach ($edges as $edge) {
                $carrier = $this->near($edge, $direction);
                $end = $this->far($edge, $direction);
                $node = $this->read->node($end);
                if (null === $node || !$this->isViewable($node)) {
                    continue;
                }
                if (!$this->isCarrier($end, $direction)) {
                    $leading[] = $carrier;
                } elseif (isset($leads[$end])) {
                    // A carrier looked ahead from before.
                    if ($leads[$end]) {
                        $leading[] = $carrier;
                    }
                } else {
                    $ledFrom[$end] = [...$ledFrom->get($end, []), $carrier];
                    if (!$seen->has($end)) {
                        $seen->add($end);
                        $level[] = $end;
                    }
                }
            }
        }

        // Go back from each carrier that leads on, to the carriers that lead to
        // that carrier.
        while (null !== ($carrier = array_pop($leading))) {
            if (!isset($leads[$carrier])) {
                $leads[$carrier] = true;
                array_push($leading, ...$ledFrom->get($carrier, []));
            }
        }
        foreach ($seen as $carrier) {
            if (!isset($leads[$carrier])) {
                $leads[$carrier] = false;
            }
        }
    }

    /**
     * Checks whether a node reached in these directions is in the neighborhood.
     *
     * The node is in the neighborhood when, in any one of the directions, the
     * node is not a carrier, or is a carrier that leads on.
     *
     * @param list<Traversal\Direction> $in
     */
    private function shown(Id\NodeId $id, array $in): bool
    {
        foreach ($in as $direction) {
            if (!$this->isCarrier($id, $direction) || true === $this->leads[$direction->name]->get($id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reads the edges of nodes in a direction, for the nodes not read before,
     * in one read.
     *
     * An edge that does not match the perspective is skipped.
     *
     * @param list<Id\NodeId> $ids
     *
     * @return list<Edge\Edge>
     */
    private function edgesOf(array $ids, Traversal\Direction $direction): array
    {
        $edgesOf = $this->edgesOf[$direction->name];
        $unread = array_filter($ids, static fn (Id\NodeId $id): bool => !isset($edgesOf[$id]))
            |> array_values(...);
        if ([] !== $unread) {
            foreach ($unread as $id) {
                $edgesOf[$id] = [];
            }
            $filter = $this->perspective?->filter();
            foreach ($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
                ids: $unread,
                direction: $direction,
            )) as $edge => $props) {
                if (null !== $filter && !$filter->edgeMatches($props->toArray())) {
                    continue;
                }
                $this->edges[$edge] = $props;
                $near = $this->near($edge, $direction);
                $edgesOf[$near] = [...$edgesOf->get($near, []), $edge];
            }
        }

        $edges = [];
        foreach ($ids as $id) {
            array_push($edges, ...$edgesOf->get($id, []));
        }

        return $edges;
    }

    /**
     * Reads the properties of nodes not read before, in one read, and prepares
     * to check whether the user can view them.
     *
     * @param list<Id\NodeId> $ids
     */
    private function load(array $ids): void
    {
        $unread = array_filter($ids, fn (Id\NodeId $id): bool => !$this->read->has($id))
            |> array_values(...);
        if ([] === $unread) {
            return;
        }
        $loaded = new Node\Nodes();
        foreach ($this->graph->nodes(new Filter\Criteria\NodeCriteria(ids: $unread)) as $node => $props) {
            $loaded[$node] = $props;
            $this->read[$node] = $props;
        }
        $this->visibility->preloadNodes($loaded);
    }

    /**
     * Checks whether the user can view a node, checking each node once.
     */
    private function isViewable(Node\NodeInterface $node): bool
    {
        return $this->viewable->get($node->id()) ?? $this->viewable[$node->id()] = $this->visibility->viewable($node);
    }

    /**
     * Checks whether a node read is a carrier in a direction.
     *
     * The node is a carrier when the node matches the Uses carriers going out,
     * or the Used by carriers going in.
     */
    private function isCarrier(Id\NodeId $id, Traversal\Direction $direction): bool
    {
        return Filter\Selector::any(Traversal\Direction::Out === $direction ? $this->usesCarriers : $this->usedByCarriers, $this->read[$id]);
    }

    /**
     * Gets the end of an edge that a search in the direction leaves from.
     */
    private function near(Edge\Edge $edge, Traversal\Direction $direction): Id\NodeId
    {
        return (Traversal\Direction::Out === $direction ? $edge->from : $edge->to)->id();
    }

    /**
     * Gets the end of an edge that a search in the direction arrives at.
     */
    private function far(Edge\Edge $edge, Traversal\Direction $direction): Id\NodeId
    {
        return (Traversal\Direction::Out === $direction ? $edge->to : $edge->from)->id();
    }
}

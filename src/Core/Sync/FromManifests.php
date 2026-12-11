<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;

/**
 * Implements nodes(), edges() and related methods of ManifestSourceInterface by
 * combining the manifests() of the source (see Manifests).
 *
 * The source only provides a manifest for each origin. FromManifests builds the
 * graph from the manifests.
 *
 * @phpstan-require-implements ManifestSourceInterface
 */
trait FromManifests
{
    /**
     * The combined manifests from the last nodes() run.
     *
     * Null until nodes() runs.
     */
    private ?Manifests $combined = null;

    /**
     * The last value wins, like the store merge.
     */
    public function propsMerge(): PropsMergeInterface
    {
        return new LastWins();
    }

    /**
     * @return \Generator<Node\NodeInterface, Props\NodePropsInterface>
     */
    final public function nodes(): \Generator
    {
        $this->combined = new Manifests($this->manifests(), $this->propsMerge());

        yield from $this->combined->nodes();
    }

    /**
     * @return \Generator<Edge\Edge, Props\EdgePropsInterface>
     */
    final public function edges(): \Generator
    {
        // The combined manifests release the edges once every edge is read, so
        // a second read of the edges reads the manifests again.
        if (null === $this->combined || $this->combined->released()) {
            foreach ($this->nodes() as $_) {
                // nodes() reads the manifests, and the manifests have the
                // edges.
            }
        }
        \assert(null !== $this->combined);

        yield from $this->combined->edges();
    }

    /**
     * The edge count, known after nodes() runs.
     *
     * 0 before nodes() runs.
     */
    final public function edgeCount(): int
    {
        return $this->combined?->edgeCount() ?? 0;
    }

    /**
     * Whether the last nodes() run yielded the node.
     *
     * False before nodes() runs.
     */
    final public function has(Id\NodeId $nodeId): bool
    {
        return $this->combined?->has($nodeId) ?? false;
    }

    public function paths(): iterable
    {
        yield from [];
    }

    final public function pairs(int $count, int $hops): array
    {
        $out = [];
        foreach ($this->edges() as $edge => $props) {
            $out[$edge->from->id()->value][] = $edge->to->id()->value;
        }

        return Source\Bench\RandomWalk::pairs($out, 1, $count, $hops);
    }
}

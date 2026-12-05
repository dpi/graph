<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Edge;

use Dpi\Graph\Node;

/**
 * Represents an edge between two nodes.
 *
 * May be combined with \Dpi\Graph\Edge\EdgeWithProps to add properties.
 *
 * All Edges must be constructed via EdgeRepository.
 */
final class Edge implements \Stringable
{
    /**
     * @internal EdgeRepository creates edge ids
     */
    private function __construct(
        public readonly Node\NodeInterface $from,
        public readonly Node\NodeInterface $to,
    ) {
    }

    /**
     * Returns the id of the edge from $from to $to.
     */
    public static function of(Node\NodeInterface $from, Node\NodeInterface $to): self
    {
        return EdgeRepository::get($from, $to);
    }

    public function __toString(): string
    {
        return $this->from->id()->value . ' -> ' . $this->to->id()->value;
    }

    public function __destruct()
    {
        EdgeRepository::forget($this);
    }

    private function __clone()
    {
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new \LogicException(sprintf('An Edge is not serialized, as a copy would be a second object for "%s"', $this));
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('An Edge is not unserialized: Edge::of() its ends');
    }
}

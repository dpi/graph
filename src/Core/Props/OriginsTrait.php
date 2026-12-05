<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Props;

use Dpi\Graph\Id;
use Dpi\Graph\Sync;

/**
 * Reads and sets the origins (see Origins) in node or edge props.
 * NodePropsTrait and EdgePropsTrait use OriginsTrait with PropsTrait.
 */
trait OriginsTrait
{
    /**
     * @return list<Id\NodeId>|null
     */
    final public function origins(): ?array
    {
        return Sync\Origins::of($this);
    }

    final public function hasOrigin(Id\NodeId $origin): bool
    {
        return Sync\Origins::has($this, $origin);
    }

    /**
     * @param iterable<Id\NodeId|string> $origins
     */
    #[\NoDiscard]
    final public function withOrigins(iterable $origins): static
    {
        return $this->with([Sync\Origins::PROP => Sync\Origins::sorted($origins)]);
    }
}

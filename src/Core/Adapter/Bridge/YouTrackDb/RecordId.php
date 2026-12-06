<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb;

/**
 * A YouTrackDB record id, #<collection>:<position> (GraphBinary's custom type `ytdb.RecordId`). The adapter holds a
 * record id only for the request that needs the id.
 */
final readonly class RecordId implements \Stringable
{
    public function __construct(
        public int $collection,
        public int $position,
    ) {
    }

    public function __toString(): string
    {
        return "#{$this->collection}:{$this->position}";
    }
}

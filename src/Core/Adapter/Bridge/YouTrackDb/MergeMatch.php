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
 * The lookup map for mergeV() or mergeE(): the label, the properties to match, and for an edge, the record ids of
 * both nodes. GraphBinary writes these as T.label, Direction.from and Direction.to.
 */
final readonly class MergeMatch
{
    /**
     * @param array<string, mixed> $props
     */
    public function __construct(
        public string $label,
        public array $props = [],
        public ?RecordId $from = null,
        public ?RecordId $to = null,
    ) {
    }
}

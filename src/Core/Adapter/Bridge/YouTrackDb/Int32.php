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
 * An int that GraphBinary writes as a Java Integer rather than a long, for steps that reject a long (times()).
 */
final readonly class Int32
{
    public function __construct(
        public int $value,
    ) {
    }
}

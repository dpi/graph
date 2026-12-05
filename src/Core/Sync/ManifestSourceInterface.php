<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Source;

/**
 * A graph source built from manifests, one manifest per origin.
 *
 * nodes() and edges() combine the manifests (see Manifests and FromManifests).
 * So a full load and a change to one origin (Plan) use the same data.
 */
interface ManifestSourceInterface extends Source\GraphSourceInterface
{
    /**
     * Streams one manifest per origin.
     *
     * A manifest must have every node and edge of the origin, because a Plan
     * deletes anything missing from the manifest.
     *
     * @return iterable<Manifest>
     */
    public function manifests(): iterable;

    /**
     * Strategy for combining the properties of a node or edge with several origins.
     */
    public function propsMerge(): PropsMergeInterface;
}

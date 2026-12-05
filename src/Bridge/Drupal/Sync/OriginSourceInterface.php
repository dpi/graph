<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Sync;

use Dpi\Graph\Id;
use Dpi\Graph\Sync;

/**
 * A manifest source that also gets the manifest of one origin.
 *
 * manifestOf() returns the same manifest for one origin as manifests() would
 * contain for that origin. EntityGraphSync uses manifestOf() to update the
 * graph after one origin changes, such as a content entity being saved or
 * deleted. The other origins in the source are not loaded.
 *
 * EntityGraphSource implements OriginSourceInterface for content entities.
 */
interface OriginSourceInterface extends Sync\ManifestSourceInterface
{
    /**
     * Checks whether an origin belongs to this source, by the origin node id
     * alone.
     *
     * The origin belongs to this source when manifests() would contain the
     * origin, whether or not the source finds anything of the origin now.
     */
    public function ownsOrigin(Id\NodeId $origin): bool;

    /**
     * Gets the manifest of an origin, as in manifests().
     *
     * The manifest is empty when the source finds nothing of the origin now,
     * such as after deletion. A Plan will remove what the graph has of the
     * origin.
     *
     * @throws \InvalidArgumentException
     *   when the origin does not belong to this source (ownsOrigin())
     */
    public function manifestOf(Id\NodeId $origin): Sync\Manifest;
}

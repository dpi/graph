<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Load;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;

/**
 * A revision of an entity that a revision of another entity owns.
 *
 * The source collects the owned revision after the chunk of the owner, with
 * the revision states of the owner revision.
 *
 * @internal
 */
final readonly class OwnedRevision
{
    /**
     * @param string $entityTypeId
     *   the entity type of the owned revision, such as `block_content`
     * @param Id\NodeId $owner
     *   the node id of the entity that owns the revision
     * @param Bridge\Revision\ResolvedRevision $in
     *   the revision states of the owner revision
     */
    public function __construct(
        public string $entityTypeId,
        public int|string $revisionId,
        public Id\NodeId $owner,
        public Bridge\Revision\ResolvedRevision $in,
    ) {
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Event;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after a chunk of entities of one type has been collected.
 *
 * The chunk includes the revisions newer than the default revisions, and the
 * entities are still in the storage cache.
 *
 * Listeners do the lookups that CollectRevisionEvent deferred, with one query
 * each for the whole chunk. Listeners then add the edges that the deferred
 * lookups lead to. The deferred lookups are read with
 * EntityGraphLoad::deferred() or taken with EntityGraphLoad::takeDeferred().
 * The edges of the chunk so far are read with EntityGraphLoad::references().
 */
final class ChunkCollectedEvent extends Event
{
    /**
     * @param string $entityTypeId
     *   the entity type of the chunk, such as `node`
     */
    public function __construct(
        public readonly Bridge\Source\Load\EntityGraphLoad $load,
        public readonly string $entityTypeId,
    ) {
    }
}

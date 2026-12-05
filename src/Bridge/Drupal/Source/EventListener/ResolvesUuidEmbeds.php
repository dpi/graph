<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\EventListener;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Resolves the embeds by uuid (UuidEmbed) that a listener deferred.
 *
 * Each embed becomes an edge to the embedded entity.
 *
 * Each listener that defers embeds also resolves embeds, so each listener works
 * without the other. The first listener to run takes every deferred embed.
 *
 * @internal
 *
 * @property Bridge\Entity\EntityIds $ids
 */
trait ResolvesUuidEmbeds
{
    /**
     * Adds an edge to each entity found embedded by uuid.
     *
     * The ids of the uuids of each entity type are looked up in one query.
     *
     * A uuid that matches no entity, or a uuid of an entity type that is not
     * content, has no edge.
     */
    #[AsEventListener(priority: 100)]
    public function resolveEmbeds(Bridge\Source\Event\ChunkCollectedEvent $event): void
    {
        $embeds = new Bridge\Source\Embed\UuidEmbeds();
        foreach ($event->load->takeDeferred(Bridge\Source\Embed\UuidEmbed::class) as $embed) {
            $embeds->add($embed);
        }

        foreach ($embeds->entityTypeIds() as $entityTypeId) {
            // $ids count might be less than return value of uuids() since some may not exist.
            $ids = $this->ids->byUuid($entityTypeId, $embeds->uuids($entityTypeId));
            foreach ($embeds->edges($entityTypeId, $ids) as $edge) {
                $event->load->addEdge($edge);
            }
        }
    }
}

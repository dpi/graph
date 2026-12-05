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
use Drupal\user\EntityOwnerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links each entity that has an owner to the owner user.
 *
 * The entity implements EntityOwnerInterface, such as the author of a node or
 * the uploader of a file. The edge has the `relation` Relation::OWNER. The
 * `field` is the owner field (the `owner` entity key, such as `uid` for nodes).
 * There is one edge per language when the owner field is translatable.
 *
 * ReferenceMap skips the owner field, so this edge is the only owner edge.
 */
#[AsEntityGraphListener(
    description: 'Links each entity to the user who owns it, such as the author of a node or the user who uploaded a file.',
    enabledByDefault: false,
)]
final class OwnerListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'owner';

    public function __construct(
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    #[AsEventListener(priority: 400)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        if (!$entity instanceof EntityOwnerInterface) {
            return;
        }
        $entityTypeId = $entity->getEntityTypeId();
        $key = $this->ids->hasKey($entityTypeId, 'owner') ? $this->ids->key($entityTypeId, 'owner') : null;
        $translatable = null !== $key && $entity->hasField($key) && $entity->getFieldDefinition($key)?->isTranslatable();

        foreach ($event->translations((bool) $translatable) as $langcode => $translation) {
            $owner = $translation instanceof EntityOwnerInterface ? $translation->getOwnerId() : null;
            if (null !== $owner) {
                $event->addEdge(
                    to: Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('user', $owner)),
                    relation: Bridge\Source\Edge\Relation::OWNER,
                    field: $key,
                    langcode: $langcode,
                );
            }
        }
    }
}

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
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links each entity to the config entity of the entity bundle.
 *
 * The bundles of an entity type are config entities, such as a node type, a
 * vocabulary or a media type. Each bundle is a node (DrupalConfigEntityNode),
 * whether or not an entity is of that bundle. There is an edge from each entity
 * to the bundle node, in every language. The `relation` is Relation::BUNDLE,
 * and the `field` is the bundle key of the entity type (`type`, `vid`,
 * `bundle`).
 *
 * An entity type whose bundles are not config entities, such as a user or a
 * file, has no bundle nodes.
 */
#[AsEntityGraphListener(
    description: 'Links each entity to its bundle, such as the content type of a node, the vocabulary of a taxonomy term or the media type of a media item.',
    enabledByDefault: false,
)]
final class BundleListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'bundle';

    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    #[AsEventListener]
    public function addBundles(Bridge\Source\Event\EntityTypeLoadingEvent $event): void
    {
        $bundleEntityTypeId = $this->entityTypeManager->getDefinition($event->entityTypeId)->getBundleEntityType();
        if (null === $bundleEntityTypeId) {
            return;
        }
        foreach ($this->entityTypeManager->getStorage($bundleEntityTypeId)->loadMultiple() as $bundle) {
            if ($bundle instanceof ConfigEntityInterface) {
                $node = Bridge\Node\DrupalConfigEntityNode::fromEntity($bundle);
                $event->addNode($node, $node->props());
            }
        }
    }

    #[AsEventListener(priority: 300)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entityTypeId = $event->entity->getEntityTypeId();
        $bundleEntityTypeId = $event->entity->getEntityType()->getBundleEntityType();
        if (null !== $bundleEntityTypeId) {
            $event->addEdge(
                to: Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of($bundleEntityTypeId, $event->entity->bundle())),
                relation: Bridge\Source\Edge\Relation::BUNDLE,
                field: $this->ids->key($entityTypeId, 'bundle'),
                langcode: Bridge\Source\Edge\EdgeSet::LANGCODE_ALL,
            );
        }
    }
}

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
use Dpi\Graph\Id;
use Drupal\Core\Entity\ContentEntityInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to the content entities that reference fields reference.
 *
 * The edge to each entity that a reference field (ReferenceMap::fields())
 * references uses the item `target_id` alone. The target is never loaded.
 *
 * The `relation` is Relation::REFERENCE, and the `field` is the reference
 * field. An item of a dynamic entity reference names the entity type in
 * `target_type`.
 */
#[AsEntityGraphListener(
    description: 'Links entities to what their reference fields point to, such as entity reference, file and image fields. Also covers Paragraphs, and fields that can point to any entity type, when their modules are installed.',
    integrations: [
        'entity_reference_revisions' => 'drupal/entity_reference_revisions',
        'dynamic_entity_reference' => 'drupal/dynamic_entity_reference',
    ],
)]
final class ReferenceFieldListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'reference-field';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
    ) {
    }

    #[AsEventListener(priority: 400)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        foreach ($this->references->fields($entity->getEntityTypeId(), $entity->bundle()) as $field) {
            foreach ($event->translations($field->translatable) as $langcode => $translation) {
                foreach (self::targets($translation, $field) as $to) {
                    $event->addEdge(
                        to: $to,
                        relation: Bridge\Source\Edge\Relation::REFERENCE,
                        field: $field->name,
                        langcode: $langcode,
                    );
                }
            }
        }
    }

    /**
     * @return \Generator<Id\NodeId>
     *   the node ids that the items of a field reference
     */
    private static function targets(ContentEntityInterface $entity, Bridge\Field\ReferenceField $field): \Generator
    {
        foreach ($entity->get($field->name) as $item) {
            $value = $item->getValue();
            if (!is_array($value)) {
                continue;
            }
            $target = $value['target_id'] ?? null;
            $type = $field->targetEntityTypeId($value);
            if (null !== $type && (is_int($target) || (is_string($target) && '' !== $target))) {
                yield Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of($type, $target));
            }
        }
    }
}

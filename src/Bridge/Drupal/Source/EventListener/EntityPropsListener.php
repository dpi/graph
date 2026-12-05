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
use Drupal\Core\Entity\EntityPublishedInterface;
use Drupal\file\FileInterface;
use Drupal\file\Plugin\Field\FieldType\FileFieldItemList;
use Drupal\media\MediaInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Adds the basic properties of an entity node.
 *
 * The properties are:
 * - `uuid`
 * - `label`
 * - `langcode` (the entity source language)
 * - `langcodes`, and whether each translation is published (`published_<langcode>`).
 *
 * A file node also has the `uri`.
 * A media node has the source field (self::SOURCE_FIELD), and whether the media source is a file
 * entity (self::MANAGED_FILE).
 */
#[AsEntityGraphListener(
    description: 'Records the label and languages of each entity, whether each translation is published, where each file is stored, and whether each media item is of a file the site stores.',
)]
final class EntityPropsListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'entity-props';

    /**
     * Whether the source field of a media item is a file or image field.
     *
     * The media is then of a file entity (the core Document, Image, Audio and
     * Video media types), wherever the file is stored. The property is false
     * for media of something elsewhere, such as remote video (oEmbed).
     *
     * Every media node has the prop.
     */
    public const MANAGED_FILE = 'managedFile';

    /**
     * The source field of a media item: the field that contains what the media
     * is of.
     *
     * The source field says which of the media edges (Relation::REFERENCE, with
     * the source field as `field`) is to the media file, beside the edge to the
     * media thumbnail.
     */
    public const SOURCE_FIELD = 'sourceField';

    #[AsEventListener]
    public function props(Bridge\Source\Event\CollectEntityPropsEvent $event): void
    {
        $entity = $event->node->entity;
        $uuid = $entity->uuid();
        if (null !== $uuid) {
            $event->set('uuid', $uuid);
        }
        $label = $entity->label();
        if (null !== $label && '' !== (string) $label) {
            $event->set('label', (string) $label);
        }
        $event->set('langcode', $entity->getUntranslated()->language()->getId());

        $langcodes = $entity->getTranslationLanguages()
                |> array_keys(...)
                |> (static fn ($x) => array_map(strval(...), $x));

        $event->set('langcodes', $langcodes);
        if ($entity instanceof EntityPublishedInterface) {
            foreach ($langcodes as $langcode) {
                $translation = $entity->getTranslation($langcode);
                $event->set('published_' . Bridge\Node\DrupalEntityNode::langKey($langcode), $translation->isPublished());
            }
        }
        if ($entity instanceof FileInterface && null !== $entity->getFileUri()) {
            $event->set('uri', $entity->getFileUri());
        }
        if ($entity instanceof MediaInterface) {
            $field = $entity->getSource()->getConfiguration()['source_field'] ?? null;
            if (is_string($field)) {
                $event->set(self::SOURCE_FIELD, $field);
            }
            $event->set(self::MANAGED_FILE, is_string($field) && $entity->hasField($field) && $entity->get($field) instanceof FileFieldItemList);
        }
    }
}

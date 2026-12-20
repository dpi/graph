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
 * Links entities to the media embedded in formatted text.
 *
 * The HTML of a formatted text field (ReferenceMap::textFields()) embeds media
 * with the core Media `<drupal-media>` element (HtmlEmbeds::MEDIA). Each embed
 * is an edge from the entity to the media (Relation::EMBED, with the text field
 * as `field`).
 *
 * An embed names the media by uuid. The ids are looked up in one query per
 * chunk, without loading the media (ResolvesUuidEmbeds).
 */
#[AsEntityGraphListener(
    description: 'Links entities to the media embedded in their formatted text.',
    modules: ['text', 'media'],
    extensions: ['dom'],
)]
final class MediaEmbedListener
{
    use ResolvesUuidEmbeds;

    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'media-embed';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    #[AsEventListener(priority: 100)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        foreach ($event->textHtml($this->references) as $text) {
            foreach (Bridge\Html\HtmlEmbeds::of($text->html, Bridge\Html\HtmlEmbeds::MEDIA) as $embed) {
                if (null !== $embed->uuid) {
                    $event->load->defer(new Bridge\Source\Embed\UuidEmbed(
                        from: $event->from,
                        entityType: $embed->entityType,
                        uuid: $embed->uuid,
                        field: $text->field->name,
                        langcode: $text->langcode,
                        default: $event->default,
                        latest: $event->latestIn($text->langcode),
                        past: $event->past,
                        forward: $event->forwardIn($text->langcode),
                    ));
                }
            }
        }
    }
}

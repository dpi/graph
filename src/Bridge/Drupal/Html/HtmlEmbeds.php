<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Html;

/**
 * Finds the entities that a fragment of HTML embeds.
 *
 * The HTML is read as the filters that render the embeds read the HTML.
 *
 * - `<drupal-media>` (the core Media "Embed media" filter, `media_embed`) needs
 *   `data-entity-type="media"` and a `data-entity-uuid`.
 * - `<drupal-entity>` (the Entity Embed filter, `entity_embed`) needs a
 *   `data-entity-type`, a `data-entity-uuid` or else a `data-entity-id`, and a
 *   `data-entity-embed-display` or `data-view-mode`.
 *
 * An element that either filter would skip is skipped here too. Each embed is
 * listed once, in the order first seen. The element selector (MEDIA, ENTITY)
 * limits the embeds to one element when asked.
 */
final class HtmlEmbeds
{
    /**
     * The core Media `<drupal-media>` element.
     */
    public const MEDIA = 'drupal-media[data-entity-type="media"][data-entity-uuid]';

    /**
     * The Entity Embed `<drupal-entity>` element.
     */
    public const ENTITY = 'drupal-entity[data-entity-type]:is([data-entity-uuid], [data-entity-id]):is([data-entity-embed-display], [data-view-mode])';

    /**
     * @param string $selector
     *   MEDIA, ENTITY, or both
     *
     * @return list<EmbeddedEntity>
     */
    public static function of(string $html, string $selector = self::MEDIA . ', ' . self::ENTITY): array
    {
        if (!str_contains($html, '<drupal-')) {
            return [];
        }
        $document = \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');

        $embeds = [];
        foreach ($document->querySelectorAll($selector) as $element) {
            $entityType = trim((string) $element->getAttribute('data-entity-type'));
            $uuid = trim((string) $element->getAttribute('data-entity-uuid'));
            // Entity Embed falls back to the id only when there is no uuid.
            // Media requires a uuid.
            $id = '' === $uuid && 'drupal-entity' === $element->localName ? trim((string) $element->getAttribute('data-entity-id')) : '';
            if ('' === $entityType || ('' === $uuid && '' === $id)) {
                continue;
            }
            $embed = new EmbeddedEntity($entityType, '' === $uuid ? null : $uuid, '' === $id ? null : $id);
            $embeds[$embed->key()] ??= $embed;
        }

        return array_values($embeds);
    }
}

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
 * Finds the URLs that a fragment of HTML embeds with an embed element.
 *
 * The HTML is read as the filters that render the embeds read the HTML.
 *
 * - `<drupal-url>` (the URL Embed filter, `url_embed`) has the URL in
 *   `data-embed-url`.
 * - `<oembed>` (the CKEditor Media Embed filter,
 *   `filter_ckeditor_media_embed`) has the URL in `url`.
 *
 * HTML entities are decoded, and the URL is not otherwise changed. Each URL is
 * listed once, in the order first seen.
 */
final class HtmlUrlEmbeds
{
    /**
     * Gets the URLs of the `<drupal-url>` elements.
     *
     * @return list<string>
     */
    public static function drupalUrl(string $html): array
    {
        return self::of($html, 'drupal-url', 'data-embed-url');
    }

    /**
     * Gets the URLs of the `<oembed>` elements.
     *
     * @return list<string>
     */
    public static function oembed(string $html): array
    {
        return self::of($html, 'oembed', 'url');
    }

    /**
     * @return list<string>
     */
    private static function of(string $html, string $element, string $attribute): array
    {
        if (!str_contains($html, '<' . $element)) {
            return [];
        }
        $document = \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');

        $urls = [];
        foreach ($document->querySelectorAll($element . '[' . $attribute . ']') as $embed) {
            $url = trim((string) $embed->getAttribute($attribute));
            if ('' !== $url) {
                $urls[$url] = true;
            }
        }

        return array_map(strval(...), array_keys($urls));
    }
}

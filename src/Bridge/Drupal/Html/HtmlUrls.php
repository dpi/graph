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
 * Finds the URLs that a fragment of HTML loads or links to, as written.
 *
 * The URLs come from `src` (`<img>`, `<source>`, `<video>`, `<audio>`,
 * `<track>`, `<embed>`, `<iframe>`), each candidate of `srcset` (`<img>`,
 * `<source>`), `poster` (`<video>`), `href` (`<a>`, `<area>`, `<link>`) and
 * `data` (`<object>`).
 *
 * HTML entities are decoded, and the URL is not otherwise changed. Each URL is
 * listed once, in the order first seen. Inline styles (`url(...)`) are not
 * read.
 */
final class HtmlUrls
{
    private const SELECTOR = '[src], [srcset], [poster], [href], object[data]';

    private const ATTRIBUTES = ['src', 'poster', 'href'];

    /**
     * @return list<string>
     */
    public static function of(string $html): array
    {
        if (!str_contains($html, '<')) {
            return [];
        }
        $document = \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');

        $urls = [];
        foreach ($document->querySelectorAll(self::SELECTOR) as $element) {
            foreach (self::ATTRIBUTES as $attribute) {
                $urls[] = $element->getAttribute($attribute);
            }
            if ('object' === $element->localName) {
                $urls[] = $element->getAttribute('data');
            }
            $srcset = $element->getAttribute('srcset');
            if (null !== $srcset) {
                array_push($urls, ...self::srcset($srcset));
            }
        }

        $unique = [];
        foreach ($urls as $url) {
            $url = null === $url ? '' : trim($url);
            if ('' !== $url) {
                $unique[$url] = true;
            }
        }

        return array_map('strval', array_keys($unique));
    }

    /**
     * Gets the URLs of a `srcset`, read as the HTML standard reads them.
     *
     * Each candidate is a URL, then the candidate descriptors (`2x`, `640w`) up
     * to a comma. The URL may contain commas, but does not end in one.
     *
     * @return list<string>
     */
    public static function srcset(string $srcset): array
    {
        $whitespace = " \t\n\r\f";
        $length = strlen($srcset);
        $urls = [];
        $at = 0;
        while (($at += strspn($srcset, $whitespace . ',', $at)) < $length) {
            $url = substr($srcset, $at, strcspn($srcset, $whitespace, $at));
            $at += strlen($url);
            $trimmed = rtrim($url, ',');
            if ($trimmed === $url) {
                // the candidate descriptors, up to the next comma outside
                // parentheses
                for ($depth = 0; $at < $length && (',' !== $srcset[$at] || $depth > 0); ++$at) {
                    $depth += match ($srcset[$at]) {
                        '(' => 1,
                        ')' => $depth > 0 ? -1 : 0,
                        default => 0,
                    };
                }
            }
            if ('' !== $trimmed) {
                $urls[] = $trimmed;
            }
        }

        return $urls;
    }
}

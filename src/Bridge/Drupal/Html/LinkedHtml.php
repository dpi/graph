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
 * HTML of an entity, with the details of the edges to the HTML links.
 *
 * Each link listener (LinkedUrlListener, LinkedFileListener,
 * LinkedRemoteListener) finds the links in the HTML (HtmlUrls). Then the
 * listener adds an edge from the entity to what each link leads to, such as a
 * page or a file. The edge gets the `relation`, `field`, `langcode` and `props`
 * of the LinkedHtml. The link listeners then read every kind of HTML the same
 * way, and only the HTML source decides what the edges mean.
 *
 * The HTML comes from one of these sources (CollectRevisionEvent::linkedHtml()):
 * - The output of a formatted text field. The relation is Relation::LINK, and
 *   `field` is the text field name.
 * - The HTML that the entity renders (CollectRevisionEvent::addRenderedHtml()).
 *   For example, the entity page (Relation::PAGE_LINK), or a view mode
 *   (Relation::VIEW_MODE_LINK, with the `viewMode` prop). The `field` is null.
 */
final readonly class LinkedHtml
{
    /**
     * @param string $relation
     *   what the edges to the HTML links mean, such as Relation::PAGE_LINK
     * @param string|null $field
     *   the text field that the HTML is the output of, or null for HTML that
     *   the entity renders
     * @param string $langcode
     *   the language of the HTML, or EdgeSet::LANGCODE_ALL
     * @param string $html
     *   the HTML to find the links in
     * @param array<string, string> $props
     *   more edge props (DrupalEntityReferenceEdge::$props)
     */
    public function __construct(
        public string $relation,
        public ?string $field,
        public string $langcode,
        public string $html,
        public array $props = [],
    ) {
    }
}

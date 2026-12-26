<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Edge;

/**
 * The `relation` of each edge that a Drupal source makes.
 *
 * The relation says what the edge means, from the `from` node to the `to` node.
 *
 * An edge that a field of the `from` entity contains also has the `field`. An
 * edge that no field contains has no `field`. A relation may have a separate
 * prop (ReferenceEdgeProps::LISTS): the `region` of a component, the `viewMode`
 * of a view mode link, the `component` of a formatter or widget.
 *
 * A relation is a non-empty, hyphenated name, such as `created-by`. A relation
 * cannot contain `,` or `:`. The `relation` edge prop separates relations with
 * `,`. Each `references` entry (References) separates the relation from the
 * field with `:`.
 */
final class Relation
{
    /**
     * An entity reference field to the referenced entity
     * (ReferenceFieldListener), with the `field`.
     */
    public const REFERENCE = 'reference';

    /**
     * A link to what the link leads to.
     *
     * The link is a link field, a link in formatted text (with the `field`), or
     * a menu link to the link target.
     */
    public const LINK = 'link';

    /**
     * A link in a rendering of the entity page (RenderedPageListener).
     */
    public const PAGE_LINK = 'page-link';

    /**
     * A link in a rendering of the entity in a view mode
     * (RenderedViewModesListener), with the `viewMode`.
     */
    public const VIEW_MODE_LINK = 'view-mode-link';

    /**
     * An entity embedded in formatted text (EntityEmbedListener,
     * MediaEmbedListener), with the `field`.
     */
    public const EMBED = 'embed';

    /**
     * A media entity to the remote resource the media shows
     * (RemoteMediaListener), with the media source `field`. Also an entity to
     * the video of a video embed field (VideoEmbedFieldListener) or of a
     * YouTube field (YoutubeFieldListener), with the `field`. Also an entity
     * to a URL that formatted text embeds (UrlEmbedListener,
     * CkeditorMediaEmbedListener), with the text field as `field`.
     */
    public const REMOTE_MEDIA = 'remote-media';

    /**
     * An entity to a section of the entity Layout Builder layout
     * (LayoutSectionListener), with the layout `field`.
     */
    public const SECTION = 'section';

    /**
     * A Layout Builder section to a block placed in the section (an inline or
     * reusable block), with the `region`.
     */
    public const COMPONENT = 'component';

    /**
     * An entity, or an entity display, to the bundle config entity
     * (BundleListener, EntityDisplayConfigListener).
     */
    public const BUNDLE = 'bundle';

    /**
     * An entity display to the view or form mode of the display
     * (EntityDisplayConfigListener).
     */
    public const DISPLAY_MODE = 'display-mode';

    /**
     * A view display to the formatter of a field that the display shows
     * (EntityDisplayConfigListener).
     *
     * The `component` is the field name.
     */
    public const FORMATTER = 'formatter';

    /**
     * A form display to the widget of a field that the display shows
     * (EntityDisplayConfigListener).
     *
     * The `component` is the field name.
     */
    public const WIDGET = 'widget';

    /**
     * A webform to a submission of the webform (WebformListener), with the `field` `webform_id`.
     */
    public const WEBFORM_SUBMISSION = 'webform-submission';

    /**
     * An entity to the entity owner (OwnerListener).
     */
    public const OWNER = 'owner';

    /**
     * An entity to who made the earliest revision of a translation
     * (AuthorshipListener).
     */
    public const CREATED_BY = 'created-by';

    /**
     * An entity to who made the latest revision of a translation
     * (AuthorshipListener).
     */
    public const LAST_MODIFIED_BY = 'last-modified-by';

    /**
     * An entity to someone who made a revision of a translation
     * (AuthorshipListener).
     */
    public const REVISED_BY = 'revised-by';

    /**
     * A file entity to the file on disk (EntityGraphSource), with the `field`
     * `uri`.
     */
    public const FILE = 'file';

    /**
     * A theme region to a block placed in the region (BlockGraphSource).
     */
    public const BLOCK = 'block';

    /**
     * A block to what the block plugin shows: a menu or block content
     * (BlockGraphSource).
     */
    public const BLOCK_PLUGIN = 'block-plugin';

    /**
     * A menu to a link at the top of the menu (MenuGraphSource).
     */
    public const MENU_LINK = 'menu-link';

    /**
     * A menu link to a link below the link in the menu (MenuGraphSource).
     */
    public const CHILD_LINK = 'child-link';

    /**
     * A URL of the page of an entity to the entity (CanonicalUrlListener).
     */
    public const CANONICAL = 'canonical';

    /**
     * A URL alias to the URL of the page that the alias is for
     * (PathAliasListener).
     */
    public const ALIAS = 'alias';

    /**
     * A redirect entity to the URL the redirect is from (RedirectListener),
     * with the `field` `redirect_source`.
     */
    public const REDIRECT_SOURCE = 'redirect-source';

    /**
     * A URL that a redirect is from, to where the redirect leads
     * (RedirectListener).
     */
    public const REDIRECT = 'redirect';

    /**
     * The root of a base URL to the front page (FrontPageListener).
     */
    public const FRONT_PAGE = 'front-page';

    /**
     * The front page to the URLs of the front page path in the site settings
     * (FrontPageListener).
     */
    public const FRONT_PAGE_PATH = 'front-page-path';

    /**
     * A link as written to the normalised node the link leads to
     * (CollectRevisionEvent::addLink()).
     */
    public const NORMALISED = 'normalised';
}

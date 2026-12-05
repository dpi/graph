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
use Dpi\Graph\Source;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to the files on disk that formatted text links to.
 *
 * The links are read from the HTML that the text format of a formatted text
 * field (ReferenceMap::textFields()) outputs (FormattedText). HtmlUrls finds
 * the URLs. Each URL that DrupalFileUrls knows as a file in one of the file
 * systems becomes the file node, with an edge from the entity (Relation::LINK,
 * with the text field as `field`). The file node is a FileNodeInterface, as in
 * FileSystemSource.
 *
 * Nothing looks for the file, so the file node has only the uri, and no
 * `present`. The `filesystem` source says whether the file exists. A link to
 * another site, or to a page, is not a file.
 *
 * When those features are on, the links of what the entity renders are read the
 * same way: the entity page (RenderedPageListener, Relation::PAGE_LINK), and
 * each view mode (RenderedViewModesListener, Relation::VIEW_MODE_LINK).
 */
#[AsEntityGraphListener(
    description: 'Links entities to the files their formatted text links to.',
    modules: ['text'],
    extensions: ['dom'],
)]
final class LinkedFileListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'linked-file';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Source\FileSystem\FileSystems $fileSystems,
        private readonly Bridge\File\DrupalFileUrls $fileUrls,
        private readonly Bridge\Html\FormattedText $formatted,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        foreach ($event->linkedHtml($this->references, $this->formatted) as $linked) {
            foreach (Bridge\Html\HtmlUrls::of($linked->html) as $url) {
                $uri = $this->fileUrls->uri($url);
                $file = null === $uri ? null : $this->fileSystems->node($uri);
                if (null !== $file) {
                    $event->addNode($file, $file->props());
                    $event->addEdge(
                        to: $file->id(),
                        relation: $linked->relation,
                        field: $linked->field,
                        langcode: $linked->langcode,
                        props: $linked->props,
                    );
                }
            }
        }
    }
}

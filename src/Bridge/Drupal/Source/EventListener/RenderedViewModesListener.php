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
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Renders each view mode of each entity, so the links in each mode are found.
 *
 * Each mode is rendered in isolation as the visitor of ROLES. The entity view
 * builder renders the entity through the renderer, as that user, then switches
 * back. The modes are `default`, and each view mode with a separate display for
 * the entity bundle. The modes are rendered in each language that reads the
 * entity (CollectRevisionEvent::translations()), in this revision. A revision
 * is not rendered in a language where the revision is only past, because an
 * entity can have many past revisions and rendering each one is slow.
 *
 * The HTML is added to the event (addRenderedHtml(), Relation::VIEW_MODE_LINK,
 * with the mode as the `viewMode`, such as `teaser`). The link listeners read
 * the links of the HTML as for a formatted text field. The links lead to a page
 * of the site (LinkedUrlListener), a file (LinkedFileListener), or a page or
 * video on another site (LinkedRemoteListener).
 *
 * A rendering is not a page, so there is no access to check. What the entity
 * outputs in a mode is rendered as is.
 */
#[AsEntityGraphListener(
    description: 'Renders each view mode of each entity as an anonymous visitor would get it, so the links, images and embeds each outputs are found as those in formatted text are, by the features that find pages of the site, files and remote pages.',
    extensions: ['dom'],
    enabledByDefault: false,
)]
final class RenderedViewModesListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'rendered-view-modes';

    /**
     * The roles of the visitor that the view modes are rendered for.
     */
    private const ROLES = [AccountInterface::ANONYMOUS_ROLE];

    private readonly Bridge\Url\Visitor $visitor;

    /**
     * @var array<string, list<string>>
     *   the view modes of each bundle, keyed by `entity_type:bundle`
     */
    private array $modes = [];

    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly EntityDisplayRepositoryInterface $displayRepository,
        private readonly RendererInterface $renderer,
        private readonly AccountSwitcherInterface $accounts,
    ) {
        $this->visitor = new Bridge\Url\Visitor(self::ROLES);
    }

    // Before the link listeners (200), which read the HTML.
    #[AsEventListener(priority: 250)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        if ((!$event->has(Bridge\Revision\RevisionState::Current) && !$event->has(Bridge\Revision\RevisionState::Future)) || !$this->entityTypeManager->hasHandler($entity->getEntityTypeId(), 'view_builder')) {
            return;
        }

        $account = $this->visitor->account();
        if (null !== $account) {
            $this->accounts->switchTo($account);
        }
        try {
            foreach ($this->modes($entity) as $mode) {
                foreach ($event->translations(true) as $langcode => $translation) {
                    $in = $event->statesIn($langcode);
                    $html = $in->has(Bridge\Revision\RevisionState::Current) || $in->has(Bridge\Revision\RevisionState::Future) ? $this->render($translation, $mode, $langcode) : null;
                    if (null !== $html) {
                        $event->addRenderedHtml(Bridge\Source\Edge\Relation::VIEW_MODE_LINK, $langcode, $html, ['viewMode' => $mode]);
                    }
                }
            }
        } finally {
            if (null !== $account) {
                $this->accounts->switchBack();
            }
        }
    }

    /**
     * Gets the view modes that an entity is rendered in.
     *
     * The modes are `default`, and each mode with a separate display for the
     * entity bundle.
     *
     * @return list<string>
     */
    private function modes(ContentEntityInterface $entity): array
    {
        return $this->modes[$entity->getEntityTypeId() . ':' . $entity->bundle()] ??= array_map('strval', array_keys($this->displayRepository->getViewModeOptionsByBundle($entity->getEntityTypeId(), $entity->bundle())));
    }

    /**
     * Renders an entity in a view mode and language.
     *
     * Returns null when the rendering fails.
     */
    private function render(ContentEntityInterface $entity, string $mode, string $langcode): ?string
    {
        try {
            $build = $this->entityTypeManager->getViewBuilder($entity->getEntityTypeId())->view($entity, $mode, Bridge\Source\Edge\EdgeSet::LANGCODE_ALL === $langcode ? null : $langcode);

            return (string) $this->renderer->renderInIsolation($build);
        } catch (\Exception) {
            return null;
        }
    }
}

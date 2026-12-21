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
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Renders the page of each entity, so the links on the page are found.
 *
 * The page is the `canonical` link template, rendered as the visitor of ROLES
 * sees the page. The page is requested from the Drupal kernel as a sub-request,
 * as the visitor, in a separate session. The page is rendered in each language
 * that reads the entity (CollectRevisionEvent::translations()), and only where
 * the revision is current (RevisionState::Current), since the current
 * revision is the revision the page shows.
 *
 * The page HTML is added to the event (addRenderedHtml(), Relation::PAGE_LINK).
 * The link listeners read the links of the page as for a formatted text field.
 * The links lead to a page of the site (LinkedUrlListener), a file
 * (LinkedFileListener), or a page or video on another site
 * (LinkedRemoteListener). The links come from `<a href>`, `<img src>` and the
 * other attributes that HtmlUrls reads.
 *
 * Only a page the visitor can see is read, and only a page answered with 200
 * and HTML. An error, a redirect, or a page that is not HTML is skipped.
 */
#[AsEntityGraphListener(
    description: 'Renders the page of each entity as an anonymous visitor sees it, so the links, images and embeds on the page are found as those in formatted text are, by the features that find pages of the site, files and remote pages.',
    extensions: ['dom'],
    enabledByDefault: false,
)]
final class RenderedPageListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'rendered-page';

    /**
     * The roles of the visitor that the page is rendered for.
     */
    private const ROLES = [AccountInterface::ANONYMOUS_ROLE];

    private readonly Bridge\Url\Visitor $visitor;

    public function __construct(
        private readonly HttpKernelInterface $kernel,
        private readonly RequestStack $requests,
        private readonly AccountSwitcherInterface $accounts,
        private readonly LanguageManagerInterface $languages,
    ) {
        $this->visitor = new Bridge\Url\Visitor(self::ROLES);
    }

    // Before the link listeners (200), which read the page HTML.
    #[AsEventListener(priority: 250)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        if (!$event->has(Bridge\Revision\RevisionState::Current) || !$event->entity->hasLinkTemplate('canonical')) {
            return;
        }
        foreach ($event->translations(true) as $langcode => $translation) {
            $html = $event->statesIn($langcode)->has(Bridge\Revision\RevisionState::Current) ? $this->render($translation, $langcode) : null;
            if (null !== $html) {
                $event->addRenderedHtml(Bridge\Source\Edge\Relation::PAGE_LINK, $langcode, $html);
            }
        }
    }

    /**
     * Renders the page of an entity in a language.
     *
     * Returns null when the visitor cannot see the page, or the page is not an
     * HTML page.
     */
    private function render(ContentEntityInterface $entity, string $langcode): ?string
    {
        try {
            $url = $entity->toUrl('canonical', Bridge\Source\Edge\EdgeSet::LANGCODE_ALL === $langcode ? [] : ['language' => $this->languages->getLanguage($langcode)]);
        } catch (\Exception) {
            return null;
        }
        if (!$url->isRouted() || !$this->visitor->canAccess($url)) {
            return null;
        }

        // The server of the current request, for the base path. No cookies, and
        // a separate session for this request.
        $request = Request::create(
            uri: $url->setAbsolute()->toString(true)->getGeneratedUrl(),
            server: $this->requests->getCurrentRequest()?->server->all() ?? [],
        );
        $request->setSession(new Session(new MockArraySessionStorage()));

        $account = $this->visitor->account();
        if (null !== $account) {
            $this->accounts->switchTo($account);
        }
        try {
            $response = $this->kernel->handle($request, HttpKernelInterface::SUB_REQUEST);
        } catch (\Exception) {
            return null;
        } finally {
            if (null !== $account) {
                $this->accounts->switchBack();
            }
        }

        $html = $response->getContent();

        return (
            200 === $response->getStatusCode()
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && is_string($html)
        ) ? $html : null;
    }
}

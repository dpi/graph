<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Url;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Url;

use function Safe\preg_replace;

/**
 * Finds where a link uri leads, as Drupal stores the uri.
 *
 * Drupal stores the uri in a link field, a redirect or a menu link. The uri
 * leads to the front page, a route path or a typed-in path, a URL of this site
 * or of another site, or nowhere.
 *
 * target() keeps a path as a path. nodes() puts the path on the first base URL,
 * with the path prefix of the language that the link is rendered in. nodes()
 * writes the path as the site writes what Drupal resolves the path to
 * (SiteUrls, InboundPaths).
 */
final class LinkUris
{
    /**
     * The routes that are not pages.
     */
    private const NO_PAGE = ['<nolink>', '<none>', '<button>'];

    public function __construct(
        private readonly SiteUrls $urls,
        private readonly Source\Remote\RemoteUrls $remoteUrls,
        private readonly ConfigFactoryInterface $configFactory,
    ) {
    }

    /**
     * Gets the front page, with the front page path in the site settings
     * (`system.site` `page.front`).
     */
    public function front(): Bridge\Node\FrontNode
    {
        $path = $this->configFactory->get('system.site')->get('page.front');

        return new Bridge\Node\FrontNode(is_string($path) ? $path : '');
    }

    /**
     * Gets where a uri leads.
     *
     * The uri leads to a path of the site (`/node/12`), one of the site URLs,
     * the site front page, something on another site, or nowhere (null).
     */
    public function target(string $uri): string|SiteUrl|Bridge\Node\FrontNode|Source\Remote\RemoteNode|null
    {
        $uri = trim($uri);
        if (str_starts_with($uri, 'route:')) {
            $route = explode(';', substr($uri, 6), 2)[0];
            if ('<front>' === $route) {
                return $this->front();
            }
            if (in_array($route, self::NO_PAGE, true)) {
                return null;
            }

            return self::routed($uri);
        }
        if (str_starts_with($uri, 'entity:')) {
            return self::routed($uri);
        }
        foreach (['internal:' => '', 'base:' => '/'] as $scheme => $root) {
            if (str_starts_with($uri, $scheme)) {
                return '/' . ltrim($root . preg_replace('/[?#].*$/s', '', substr($uri, strlen($scheme))), '/');
            }
        }
        if (1 !== preg_match('#^(https?:)?//#i', $uri)) {
            return null;
        }
        $url = $this->urls->parse($uri);
        if (null !== $url) {
            return $url;
        }
        $resource = $this->remoteUrls->resource($uri);

        return null === $resource ? null : Source\Remote\RemoteNode::of($resource);
    }

    /**
     * Gets the nodes that a link leads to as Drupal renders the link, in a
     * language.
     *
     * With EdgeSet::LANGCODE_ALL, gets the nodes in each language. A path is
     * put on the first base URL, with the prefix of each language. A site URL,
     * the front page or a remote resource is used as found.
     *
     * @return list<array{0: Node\LinkTargetInterface, 1: Props\NodePropsInterface, 2: string}>
     *   each node, the node props, and the node language
     */
    public function nodes(string $uri, string $langcode): array
    {
        $target = $this->target($uri);

        return match (true) {
            null === $target => [],
            is_string($target) => array_map(static fn (SiteUrl $url): array => self::withProps($url->node(), $url->langcode), $this->urls->first($target, $langcode)),
            $target instanceof SiteUrl => [self::withProps($target->node(), $langcode)],
            default => [self::withProps($target, $langcode)],
        };
    }

    /**
     * Gets a node with the node props and the node language.
     *
     * @return array{0: Node\LinkTargetInterface, 1: Props\NodePropsInterface, 2: string}
     */
    private static function withProps(Bridge\Node\UrlNode|Bridge\Node\FrontNode|Source\Remote\RemoteNode $node, string $langcode): array
    {
        return [$node, $node->props(), $langcode];
    }

    /**
     * Gets the path of a routed uri (`route:`, `entity:`).
     *
     * Returns null when Drupal cannot make a path for the uri.
     */
    private static function routed(string $uri): ?string
    {
        try {
            $url = Url::fromUri($uri);

            return $url->isRouted() ? '/' . $url->getInternalPath() : null;
        } catch (\Exception) {
            return null;
        }
    }
}

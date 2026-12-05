<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Node;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Support;

/**
 * A page of the site at one of the site base URLs, as a graph node (SiteUrls).
 *
 * The id is `drupal:url:hash`, with the hash of the absolute URL. So
 * `https://example.com/node/12` and `http://localhost/node/12` are two nodes.
 *
 * The node `type` is `url`. The `bundle` and the `base` are the base URL, and
 * `url` is the absolute URL. The `kind` is `locator`, since a link to a page
 * leads through the page URLs to the page. When known, `urlType` says whether
 * the URL is the page URL or an alias (UrlType).
 */
final readonly class UrlNode implements Node\LinkTargetInterface, \Stringable
{
    public const PREFIX = 'drupal:url:';

    /**
     * The `type` of a URL node, where an entity node has the entity type.
     */
    public const NODE_TYPE = 'url';

    public function __construct(
        public string $url,
        public string $base,
        public ?Bridge\Url\UrlType $urlType = null,
    ) {
    }

    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return str_starts_with($id, self::PREFIX);
    }

    /**
     * @throws \InvalidArgumentException
     *   when the stored node is not a URL node, or has no `url` and `base`
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        $url = Support\Value::string($props['url'] ?? null);
        $base = Support\Value::string($props['base'] ?? null);
        if (!self::applies($nodeId, $props) || '' === $url || '' === $base || self::for($url) !== $nodeId) {
            throw new \InvalidArgumentException(sprintf('A URL node is %shash, with its url and base, got "%s"', self::PREFIX, $id));
        }

        $urlType = $props['urlType'] ?? null;

        return new self(
            url: $url,
            base: $base,
            urlType: is_string($urlType) ? Bridge\Url\UrlType::tryFrom($urlType) : null,
        );
    }

    /**
     * Makes the node id of an absolute URL.
     */
    public static function for(string $url): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . substr(hash('sha256', $url), 0, 32));
    }

    public function id(): Id\NodeId
    {
        return self::for($this->url);
    }

    public function props(): Bridge\Props\UrlNodeProps
    {
        return Bridge\Props\UrlNodeProps::of([
            'type' => self::NODE_TYPE,
            'kind' => EntityKind::Locator->value,
            'bundle' => $this->base,
            'base' => $this->base,
            'url' => $this->url,
            ...null === $this->urlType ? [] : ['urlType' => $this->urlType->value],
        ]);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }
}

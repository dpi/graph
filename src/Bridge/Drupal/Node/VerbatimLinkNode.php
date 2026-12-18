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
 * A link as written, as a graph node beside the normalised node.
 *
 * The link is the uri of a link field or an `href` in text, such as
 * `https://www.example.com/foo#abc`. The normalised node the link leads to is a
 * RemoteNode, such as `https://www.example.com/foo`. The id is
 * `drupal:verbatim-link:hash`, with the hash of the link, so every entity that
 * writes a link the same way shares one node.
 *
 * The node that contains the link has an edge to both nodes. The verbatim link
 * has an edge to the normalised node (CollectRevisionEvent::addLink()). For now,
 * only links to other sites have verbatim nodes, and only links written
 * differently from the normalised node URL.
 *
 * The node `type` is `verbatim-link`. The `link` is the link as written, so the
 * graph can be queried by `link`. The `normalised` property is false, where a
 * remote node has `normalised` true. The `kind` is `locator`, since the link
 * leads on to the normalised node.
 */
final readonly class VerbatimLinkNode implements Node\NodeInterface, \Stringable
{
    public const PREFIX = 'drupal:verbatim-link:';

    public const NODE_TYPE = 'verbatim-link';

    public function __construct(
        public string $link,
    ) {
    }

    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        return str_starts_with($nodeId->value, self::PREFIX);
    }

    /**
     * @throws \InvalidArgumentException
     *   when the stored node is not a verbatim link node, or has no `link`
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $link = Support\Value::string($props['link'] ?? null);
        if (!self::applies($nodeId, $props) || '' === $link || self::for($link) !== $nodeId) {
            throw new \InvalidArgumentException(sprintf('A verbatim link node is %shash, with its link, got "%s"', self::PREFIX, $nodeId->value));
        }

        return new self(link: $link);
    }

    public static function for(string $link): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . substr(hash('sha256', $link), 0, 32));
    }

    public function id(): Id\NodeId
    {
        return self::for($this->link);
    }

    public function props(): Bridge\Props\VerbatimLinkNodeProps
    {
        return Bridge\Props\VerbatimLinkNodeProps::of([
            'type' => self::NODE_TYPE,
            'kind' => EntityKind::Locator->value,
            'link' => $this->link,
            'normalised' => false,
        ]);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }
}

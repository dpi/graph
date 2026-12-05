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
 * The site front page (`<front>`) as a graph node, one for the whole site.
 *
 * The id is `drupal:front`. The root of each base URL leads to the front page,
 * and so does the root of each language (`https://example.com/fr`). A link to
 * `<front>` (`route:<front>`) also leads to the front page. The front page
 * leads to the URLs of the front page path in the site settings (`system.site`
 * `page.front`, such as `/node/12`).
 *
 * The node `type` is `front` and the `kind` is `locator`, since a locator leads
 * on to the page. The `label` is "Front page", and the `path` is the front page
 * path.
 */
final readonly class FrontNode implements Node\LinkTargetInterface, \Stringable
{
    public const ID = 'drupal:front';

    /**
     * The `type` of the front page node, where an entity node has the entity
     * type.
     */
    public const NODE_TYPE = 'front';

    public function __construct(
        public string $path,
    ) {
    }

    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return self::ID === $id;
    }

    /**
     * @throws \InvalidArgumentException
     *   when the stored node is not the front page node
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        if (!self::applies($nodeId, $props)) {
            throw new \InvalidArgumentException(sprintf('The front page node is %s, got "%s"', self::ID, $id));
        }

        return new self(path: Support\Value::string($props['path'] ?? null));
    }

    public function id(): Id\NodeId
    {
        return Id\NodeId::of(self::ID);
    }

    public function props(): Bridge\Props\FrontNodeProps
    {
        return Bridge\Props\FrontNodeProps::of([
            'type' => self::NODE_TYPE,
            'kind' => EntityKind::Locator->value,
            'label' => 'Front page',
            'path' => $this->path,
        ]);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }
}

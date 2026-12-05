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

/**
 * A region of a theme as a graph node.
 *
 * The id is `drupal:region:theme:region`, such as `drupal:region:stark:footer`.
 * Blocks are placed in a region, and the region has an edge to each block in
 * the region.
 */
final class ThemeRegionNode implements Node\NodeInterface, \Stringable
{
    public const PREFIX = 'drupal:region:';

    /**
     * The `type` of a region node, where an entity node has the entity type.
     */
    public const NODE_TYPE = 'theme_region';

    private function __construct(
        public readonly string $theme,
        public readonly string $region,
    ) {
    }

    public static function of(string $theme, string $region): self
    {
        return new self(
            theme: $theme,
            region: $region,
        );
    }

    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return str_starts_with($id, self::PREFIX);
    }

    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        $parts = str_starts_with($id, self::PREFIX) ? explode(':', substr($id, strlen(self::PREFIX)), 2) : [];
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            throw new \InvalidArgumentException(sprintf('A region node is %stheme:region, got "%s"', self::PREFIX, $id));
        }

        return new self(
            theme: $parts[0],
            region: $parts[1],
        );
    }

    public function id(): Id\NodeId
    {
        return self::for($this->theme, $this->region);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }

    public static function for(string $theme, string $region): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $theme . ':' . $region);
    }

    public function props(?string $label = null): Bridge\Props\ThemeRegionNodeProps
    {
        $props = [
            'type' => self::NODE_TYPE,
            'kind' => EntityKind::Entity->value,
            'theme' => $this->theme,
            'region' => $this->region,
        ];
        if (null !== $label && '' !== $label) {
            $props['label'] = $label;
        }

        return Bridge\Props\ThemeRegionNodeProps::of($props);
    }
}

<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Remote;

use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Support;

/**
 * A resource on another site (RemoteResource) as a graph node, with the id
 * `remote:provider:id`, such as `remote:youtube:dQw4w9WgXcQ`.
 *
 * Every URL form of the resource gives the same node. The node properties are
 * `resourceType`, `provider`, `resourceId`, the canonical `url`, and
 * `normalised`.
 */
final readonly class RemoteNode implements Node\LinkTargetInterface, \Stringable
{
    public const PREFIX = 'remote:';

    /**
     * The node `resourceType` property.
     */
    public const RESOURCE_TYPE = 'remote';

    private function __construct(
        public RemoteResource $resource,
    ) {
    }

    public static function of(RemoteResource $resource): self
    {
        return new self(resource: $resource);
    }

    /**
     * Whether a stored node is a remote resource node.
     */
    public static function applies(Id\NodeId $id, Props\NodePropsInterface $props): bool
    {
        return str_starts_with($id->value, self::PREFIX);
    }

    /**
     * @throws \InvalidArgumentException
     *   when the stored node is not a remote resource node, or has no
     *   `provider`, `resourceId` or `url`
     */
    public static function fromStored(Id\NodeId $id, Props\NodePropsInterface $props): static
    {
        if (!self::applies($id, $props)) {
            throw new \InvalidArgumentException(sprintf('A remote node is %sprovider:id, got "%s"', self::PREFIX, $id->value));
        }
        $provider = Support\Value::string($props['provider'] ?? null);
        $resourceId = Support\Value::string($props['resourceId'] ?? null);
        $url = $props['url'] ?? null;
        if ('' === $provider || '' === $resourceId || !is_string($url) || self::PREFIX . $provider . ':' . $resourceId !== $id->value) {
            throw new \InvalidArgumentException(sprintf('The remote node "%s" has no provider, resourceId and url of its own', $id->value));
        }

        return new self(resource: new RemoteResource($provider, $resourceId, $url));
    }

    public function id(): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $this->resource->provider . ':' . $this->resource->id);
    }

    public function props(): Props\NodeProps
    {
        return Props\NodeProps::of([
            'resourceType' => self::RESOURCE_TYPE,
            'provider' => $this->resource->provider,
            'resourceId' => $this->resource->id,
            'url' => $this->resource->url,
            'normalised' => true,
        ]);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }
}

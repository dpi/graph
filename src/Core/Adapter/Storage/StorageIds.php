<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Storage;

use Dpi\Graph\Adapter\GraphAdapterInterface;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Props;

/**
 * Converts node and path ids between the API (NodeId and PathId objects) and
 * storage (strings, and properties as arrays). $property is the adapter id
 * property.
 *
 * A node id is stored as a qualified id: the property, `:`, then the value,
 * such as `id:LON` or `uuid:5e1…`. Adapters find and order nodes by qualified
 * id.
 *
 * @phpstan-import-type PropsArray from Props\PropsInterface
 */
final readonly class StorageIds
{
    /**
     * The default id property (see GraphAdapterInterface::withIdProperty()).
     */
    public const DEFAULT_PROPERTY = 'id';

    /**
     * The property that stores the qualified id, for adapters that store the id
     * with the node properties (like the Cypher adapters). AdapterGraphStore
     * does not allow this property in node props, and no NodeId can use this
     * property.
     */
    public const QUALIFIED_ID_PROPERTY = '_qualifiedId';

    /**
     * @throws \InvalidArgumentException
     *   when the property cannot hold an id (assertIdProperty())
     */
    public function __construct(
        public string $property = self::DEFAULT_PROPERTY,
    ) {
        self::assertIdProperty($property);
    }

    /**
     * Checks that a property can hold an id.
     *
     * The property cannot contain a colon, because a qualified id is split at
     * its first colon.
     *
     * @throws \InvalidArgumentException
     *   when the property is empty, contains a colon, or is
     *   QUALIFIED_ID_PROPERTY
     */
    public static function assertIdProperty(string $property): void
    {
        if ('' === $property || str_contains($property, ':')) {
            throw new \InvalidArgumentException(sprintf('"%s" cannot hold an id: an id property is not empty and has no colon', $property));
        }
        if (self::QUALIFIED_ID_PROPERTY === $property) {
            throw new \InvalidArgumentException(sprintf('An id cannot be in the property "%s": the store keeps the qualified id there', $property));
        }
    }

    /**
     * Returns the qualified id for a NodeId.
     *
     * @throws \InvalidArgumentException
     *   when the NodeId property cannot hold an id
     */
    public function qualified(Id\NodeId $id): string
    {
        if (null !== $id->property) {
            self::assertIdProperty($id->property);
        }

        return ($id->property ?? $this->property) . ':' . $id->value;
    }

    /**
     * Returns the qualified ids for the NodeIds, in order.
     *
     * @return list<string>
     */
    public function qualifiedList(Id\NodeId ...$ids): array
    {
        return array_map($this->qualified(...), array_values($ids));
    }

    /**
     * Returns the NodeId for a qualified id. When the qualified id uses the
     * adapter id property, the NodeId has no property.
     */
    public function id(string $qualified): Id\NodeId
    {
        [$property, $value] = self::split($qualified);

        return Id\NodeId::of($value, $property === $this->property ? null : $property);
    }

    /**
     * Splits a qualified id into the property and the value.
     *
     * @return array{0: string, 1: string}
     *
     * @throws \UnexpectedValueException
     *   when the string is not a qualified id
     */
    public static function split(string $qualified): array
    {
        $colon = strpos($qualified, ':');
        if (false === $colon || 0 === $colon) {
            throw new \UnexpectedValueException(sprintf('"%s" is not a qualified node id, property:value', $qualified));
        }

        return [substr($qualified, 0, $colon), substr($qualified, $colon + 1)];
    }

    /**
     * Returns a qualified id as a node property, [property => value]. Property
     * tests and PathFilter node conditions see the id in this form.
     *
     * @return array<string, string>
     */
    public static function idProps(string $qualified): array
    {
        [$property, $value] = self::split($qualified);

        return [$property => $value];
    }

    /**
     * Converts nodes to import, keyed by qualified id.
     *
     * @param iterable<Id\NodeId, Props\NodePropsInterface> $nodes
     *
     * @return \Generator<string, PropsArray>
     */
    public function nodes(iterable $nodes): \Generator
    {
        foreach ($nodes as $id => $props) {
            yield $this->qualified($id) => $props->toArray();
        }
    }

    /**
     * Converts edges to import, with the qualified ids of both edge nodes.
     *
     * @param iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *
     * @return \Generator<int, array{0: string, 1: string, 2: PropsArray}>
     */
    public function edges(iterable $edges): \Generator
    {
        foreach ($edges as $edge => $props) {
            yield [$this->qualified($edge->from->id()), $this->qualified($edge->to->id()), $props->toArray()];
        }
    }

    /**
     * Returns the Edge between two stored node ids.
     */
    public function edge(string $from, string $to): Edge\Edge
    {
        return Edge\Edge::of(new Node\Node($this->id($from)), new Node\Node($this->id($to)));
    }

    /**
     * Builds a saved path from stored data: the path id, the node ids, and the
     * path properties.
     *
     * @param list<string> $nodes
     *   qualified ids
     * @param array<string,mixed> $props
     *   without `id`
     */
    public function path(string $id, array $nodes, array $props): Path\PathWithProps
    {
        return new Path\PathWithProps(Id\PathId::of($id), array_map($this->id(...), $nodes), Props\Props::of($props));
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Edge;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;

/**
 * Merges the references between two nodes to one edge per direction.
 *
 * A node pair has one edge in each direction, and an edge stores one value
 * per property name. Two references from one node to another cannot each
 * store a `relation`. Instead, the references are merged into the one edge,
 * and the properties that can have several values are stored as lists:
 *
 * - `references` lists the relation, field, language and revisions of each
 *   reference (References)
 * - `relation`, `field`, `region`, `viewMode` and `component` list each value
 *   once, comma separated (ReferenceEdgeProps::LISTS)
 *
 * Only the `references` entries pair each relation with the field and
 * language. The other properties describe all the references together. The
 * `langcode` is the one language of every reference, or `*`. The `default`
 * and `latest` properties are true when any reference is in that revision.
 * `past` is written only when true: when any reference is in a past revision.
 * A filter on `past = true` skips an edge without the prop.
 *
 * EntityGraphLoad keeps one EdgeSet per origin. EdgeMerge merges the edges
 * of several origins between the same nodes, with the same rules.
 *
 * @implements \ArrayAccess<null, DrupalEntityReferenceEdge>
 */
final class EdgeSet implements \ArrayAccess, \Countable
{
    /**
     * The `langcode` of an edge in every language, such as an edge from a field
     * that is not translatable.
     */
    public const LANGCODE_ALL = '*';

    /**
     * @var Id\IdMap<Edge\Edge, array<string, DrupalEntityReferenceEdge>>
     *   the references of each edge, keyed "relation\0field\0langcode"
     */
    private Id\IdMap $edges;

    /**
     * @param list<string> $languages
     *   every language the site has. An edge in every language has the langcode
     *   `*`.
     */
    public function __construct(
        private readonly array $languages,
    ) {
        $this->edges = new Id\IdMap();
    }

    /**
     * @param null $offset
     * @param DrupalEntityReferenceEdge $value
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $id = $value->id();
        $references = $this->edges->get($id, []);
        $reference = $value->relation . "\0" . $value->field . "\0" . $value->langcode;
        $seen = $references[$reference] ?? null;
        $references[$reference] = null === $seen ? $value : new DrupalEntityReferenceEdge(
            from: $value->from,
            to: $value->to,
            relation: $value->relation,
            field: $value->field,
            langcode: $value->langcode,
            default: $seen->default || $value->default,
            latest: $seen->latest || $value->latest,
            origin: $value->origin,
            props: ReferenceEdgeProps::mergeLists($seen->props, $value->props),
            past: $seen->past || $value->past,
            forward: $seen->forward || $value->forward,
        );
        $this->edges[$id] = $references;
    }

    public function offsetExists(mixed $offset): bool
    {
        throw new \LogicException('Not implemented');
    }

    public function offsetGet(mixed $offset): mixed
    {
        throw new \LogicException('Not implemented');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('Not implemented');
    }

    public function count(): int
    {
        return count($this->edges);
    }

    /**
     * Gets each reference added, in the order added.
     *
     * A reference with the same relation, field and language as an earlier
     * reference is merged with the earlier reference.
     *
     * @return \Generator<int, DrupalEntityReferenceEdge>
     */
    public function added(): \Generator
    {
        foreach ($this->edges as $references) {
            yield from array_values($references);
        }
    }

    /**
     * @param (\Closure(Id\NodeId): bool)|null $exists
     *   checks whether a node exists. Edges to or from a node that does not
     *   exist are skipped.
     *
     * @return \Generator<Edge\Edge, ReferenceEdgeProps>
     *   the relation, field, langcode, past, default, latest, forward,
     *   references and other reference props of each edge
     */
    public function edges(?\Closure $exists = null): \Generator
    {
        foreach ($this->edges as $id => $references) {
            [$from, $to] = [$id->from->id(), $id->to->id()];
            if (null !== $exists && (!$exists($from) || !$exists($to))) {
                continue;
            }

            $relations = $fields = $langcodes = $props = [];
            $past = $default = $latest = $forward = false;
            foreach ($references as $reference) {
                $relations[$reference->relation] = true;
                if (null !== $reference->field) {
                    $fields[$reference->field] = true;
                }
                $langcodes[$reference->langcode] = true;
                $past = $past || $reference->past;
                $default = $default || $reference->default;
                $latest = $latest || $reference->latest;
                $forward = $forward || $reference->forward;
                $props = ReferenceEdgeProps::mergeLists($props, $reference->props);
            }

            yield $id => ReferenceEdgeProps::of([
                'relation' => implode(',', array_keys($relations)),
                ...[] === $fields ? [] : ['field' => implode(',', array_keys($fields))],
                'langcode' => $this->langcode(array_map('strval', array_keys($langcodes))),
                ...$past ? ['past' => true] : [],
                'default' => $default,
                'latest' => $latest,
                // Written only when a forward revision contains a reference.
                ...$forward ? ['forward' => true] : [],
                'references' => $this->references($references),
                ...$props,
            ]);
        }
    }

    /**
     * Gets the references of an edge (References), each relation and field with
     * the revisions the reference is in.
     *
     * A reference in each language the site has is in every language (`*`), as
     * for the edge langcode.
     *
     * @param array<string, DrupalEntityReferenceEdge> $references
     *
     * @return list<string>
     */
    private function references(array $references): array
    {
        /** @var array<string, array{0: DrupalEntityReferenceEdge, 1: list<string>}> $languages by "relation\0field\0revisions" */
        $languages = [];
        foreach ($references as $reference) {
            $key = $reference->relation . "\0" . $reference->field . "\0" . (int) $reference->past . (int) $reference->default . (int) $reference->latest;
            $languages[$key] ??= [$reference, []];
            $languages[$key][1][] = $reference->langcode;
        }

        $entries = [];
        foreach ($languages as [$reference, $langcodes]) {
            $every = in_array(self::LANGCODE_ALL, $langcodes, true) || ([] !== $this->languages && [] === array_diff($this->languages, $langcodes));
            foreach ($every ? [self::LANGCODE_ALL] : $langcodes as $langcode) {
                $entries[] = References::of($reference->relation, $reference->field, $langcode, $reference->default, $reference->latest, $reference->past);
            }
        }
        sort($entries);

        return $entries;
    }

    /**
     * @param list<string> $langcodes
     */
    private function langcode(array $langcodes): string
    {
        if (1 === count($langcodes)) {
            return [] !== $this->languages && [] === array_diff($this->languages, $langcodes) ? self::LANGCODE_ALL : $langcodes[0];
        }

        return self::LANGCODE_ALL;
    }
}

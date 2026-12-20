<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Edge;

use Dpi\Graph\Props;

/**
 * The properties of an edge that a Drupal source makes from references.
 *
 * EdgeSet and References::edge() make these edges. The properties are:
 *
 * - `relation`: what the edge means (Relation), comma separated when there are
 *   several
 * - `field`: the fields the edge came from, comma separated when there are
 *   several. None when no field contains the edge.
 * - `langcode`: the edge language, or EdgeSet::LANGCODE_ALL in every language
 * - `past`, `default`, `latest`: the revisions that contain the edge
 *   (RevisionState). `past` is written only when true.
 * - `forward`: true when a forward revision contains the edge. A forward
 *   revision is a latest revision newer than the default revision. `forward`
 *   is written only when true. An edge that is `default` and `latest` without
 *   `forward` is in one revision, which is both the default and the latest.
 * - `references`: the languages and revisions of each relation and field
 *   (References)
 * - a separate list for some relations: the `region` of a block in a section,
 *   the `viewMode` of a link in a view mode, the `component` of a formatter or
 *   widget of a display
 *
 * Read an edge back from the graph with of(), such as
 * `ReferenceEdgeProps::of($props)->relations`.
 */
final class ReferenceEdgeProps implements Props\EdgePropsInterface
{
    use Props\EdgePropsTrait;

    /**
     * The props that are lists, comma separated, and merged as lists (merge(),
     * mergeLists()).
     */
    public const LISTS = ['relation', 'field', 'region', 'viewMode', 'component'];

    /**
     * What the edge means, in order, each a Relation.
     *
     * Empty when the props have no `relation`.
     *
     * @var list<string>
     */
    public array $relations {
        get => $this->list('relation');
    }

    /**
     * The fields, in order.
     *
     * Empty when the props have no `field`.
     *
     * @var list<string>
     */
    public array $fields {
        get => $this->list('field');
    }

    /**
     * The regions of the section that contain the block (Relation::COMPONENT).
     *
     * Empty when the props have no `region`.
     *
     * @var list<string>
     */
    public array $regions {
        get => $this->list('region');
    }

    /**
     * The view modes whose rendering links to the target
     * (Relation::VIEW_MODE_LINK).
     *
     * Empty when the props have no `viewMode`.
     *
     * @var list<string>
     */
    public array $viewModes {
        get => $this->list('viewMode');
    }

    /**
     * The display components that use the formatter or widget
     * (Relation::FORMATTER, Relation::WIDGET).
     *
     * The components are field names. Empty when the props have no `component`.
     *
     * @var list<string>
     */
    public array $components {
        get => $this->list('component');
    }

    public ?string $langcode {
        get => $this->string('langcode');
    }

    /**
     * Checks whether the edge is in every language the site has
     * (EdgeSet::LANGCODE_ALL).
     */
    public bool $everyLanguage {
        get => EdgeSet::LANGCODE_ALL === $this->langcode;
    }

    /**
     * Checks whether a past revision contains the edge.
     */
    public bool $past {
        get => true === $this->bool('past');
    }

    /**
     * Checks whether a default revision contains the edge.
     */
    public bool $default {
        get => true === $this->bool('default');
    }

    /**
     * Checks whether a latest revision contains the edge.
     */
    public bool $latest {
        get => true === $this->bool('latest');
    }

    /**
     * Checks whether a forward revision, newer than the default revision,
     * contains the edge.
     */
    public bool $forward {
        get => true === $this->bool('forward');
    }

    /**
     * The languages and revisions of each relation and field
     * (References::of()).
     *
     * Empty when the props have no `references`.
     *
     * @var list<string>
     */
    public array $references {
        get => $this->strings('references') ?? [];
    }

    /**
     * Merges these props with the props of another edge between the same nodes.
     *
     * The props are merged as EdgeSet merges references:
     *
     * - `relation`, `field` and the other LISTS contain each value once
     *   (mergeLists())
     * - `langcode` is the one language when both edges are in that language, or
     *   else `*`
     * - `past`, `default`, `latest` and `forward` are true when either edge is
     * - `references` contains each relation, field and language once
     *   (References::merge())
     *
     * For any other prop, the value of the other edge wins.
     */
    public function merge(Props\EdgePropsInterface $more): self
    {
        $more = self::of($more);
        $merged = [...$this->toArray(), ...$more->toArray(), ...self::mergeLists($this->toArray(), $more->toArray())];
        if (null !== $this->langcode && null !== $more->langcode && $this->langcode !== $more->langcode) {
            $merged['langcode'] = EdgeSet::LANGCODE_ALL;
        }
        if (is_array($this['references']) && is_array($more['references'])) {
            $merged['references'] = References::merge($this['references'], $more['references']);
        }
        foreach (['past', 'default', 'latest', 'forward'] as $flag) {
            if ($this->has($flag) && $more->has($flag)) {
                $merged[$flag] = true === $this[$flag] || true === $more[$flag];
            }
        }

        return new self(values: $merged);
    }

    /**
     * Merges the LISTS of two edges as the LISTS of one edge.
     *
     * Each prop of either edge contains each value once, in order, comma
     * separated. The result contains only the LISTS that either edge has.
     *
     * @param array<mixed> $props
     * @param array<mixed> $more
     *
     * @return array<string, string>
     */
    public static function mergeLists(array $props, array $more): array
    {
        $merged = [];
        foreach (self::LISTS as $key) {
            $values = [...self::split($props[$key] ?? null), ...self::split($more[$key] ?? null)];
            if ([] !== $values) {
                $merged[$key] = implode(',', array_unique($values));
            }
        }

        return $merged;
    }

    /**
     * Gets the values of a list prop.
     *
     * @return list<string>
     */
    private function list(string $key): array
    {
        return self::split($this->string($key));
    }

    /**
     * @return list<string>
     */
    private static function split(mixed $value): array
    {
        return is_string($value) ? array_filter(explode(',', $value), static fn (string $item): bool => '' !== $item) |> array_values(...) : [];
    }
}

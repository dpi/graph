<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Edge;

/**
 * The `references` of an edge: what the edge is made of.
 *
 * There is one entry per relation, field and language, each with the revisions
 * that contain the reference. An entry is `relation:field:langcode:revisions`.
 * The field is empty for a relation that no field contains. The revisions are
 * `default`, `latest`, `default+latest`, or `none` for a disabled reference.
 *
 * The store keeps one edge per pair of nodes. The edge `relation`, `field`,
 * `langcode`, `default` and `latest` describe the whole pair. For example, an
 * edge that is `created-by` in French and `owner` in English has the `langcode`
 * `*`. The `references` property keeps which relation is in which language and
 * revision (`created-by::fr:default+latest`, `owner:uid:en:default+latest`).
 * Each relation, field and language is listed once, sorted. Filters cannot
 * query a list, so filters use the properties of the whole pair.
 *
 * @internal
 */
final class References
{
    /**
     * Formats one reference as an entry of `references`.
     */
    public static function of(string $relation, ?string $field, string $langcode, bool $default, bool $latest): string
    {
        return $relation . ':' . $field . ':' . $langcode . ':' . self::revisions($default, $latest);
    }

    /**
     * Makes the properties of an edge of one reference.
     *
     * @param string $relation
     *   what the edge means, such as Relation::REFERENCE
     * @param string|null $field
     *   the field of the `from` node that contains the reference, or null for
     *   an edge that no field contains
     */
    public static function edge(string $relation, ?string $field, string $langcode, bool $default = true, bool $latest = true): ReferenceEdgeProps
    {
        return ReferenceEdgeProps::of([
            'relation' => $relation,
            ...null === $field ? [] : ['field' => $field],
            'langcode' => $langcode,
            'default' => $default,
            'latest' => $latest,
            'references' => [self::of($relation, $field, $langcode, $default, $latest)],
        ]);
    }

    /**
     * Merges the references of several edges as the references of one edge.
     *
     * Each relation, field and language is listed once, in the revisions where
     * any edge contains the reference.
     *
     * @param list<mixed> ...$lists
     *
     * @return list<string>
     */
    public static function merge(array ...$lists): array
    {
        /** @var array<string, array{0: bool, 1: bool}> $merged by "relation:field:langcode" */
        $merged = [];
        foreach ($lists as $list) {
            foreach ($list as $entry) {
                $at = is_string($entry) ? strrpos($entry, ':') : false;
                if (!is_string($entry) || false === $at) {
                    continue;
                }
                $key = substr($entry, 0, $at);
                $revisions = explode('+', substr($entry, $at + 1));
                [$default, $latest] = $merged[$key] ?? [false, false];
                $merged[$key] = [$default || in_array('default', $revisions, true), $latest || in_array('latest', $revisions, true)];
            }
        }
        ksort($merged);

        $references = [];
        foreach ($merged as $key => [$default, $latest]) {
            $references[] = $key . ':' . self::revisions($default, $latest);
        }

        return $references;
    }

    private static function revisions(bool $default, bool $latest): string
    {
        $revisions = array_keys(array_filter(['default' => $default, 'latest' => $latest]));

        return [] === $revisions ? 'none' : implode('+', $revisions);
    }
}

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
 * each revision state that contains the reference (RevisionState), joined by
 * `+` in the order `past`, `default`, `latest`, such as `default+latest` or
 * `past+default`. The revisions are `none` for a disabled reference.
 *
 * The store keeps one edge per pair of nodes. The edge `relation`, `field`,
 * `langcode`, `past`, `default` and `latest` describe the whole pair. For
 * example, an edge that is `created-by` in French and `owner` in English has
 * the `langcode` `*`. The `references` property keeps which relation is in
 * which language and revision (`created-by::fr:default+latest`,
 * `owner:uid:en:default+latest`). Each relation, field and language is listed
 * once, sorted. Filters cannot query a list, so filters use the properties of
 * the whole pair.
 *
 * @internal
 */
final class References
{
    /**
     * Formats one reference as an entry of `references`.
     */
    public static function of(string $relation, ?string $field, string $langcode, bool $default, bool $latest, bool $past = false): string
    {
        return $relation . ':' . $field . ':' . $langcode . ':' . self::revisions($past, $default, $latest);
    }

    /**
     * Makes the properties of an edge of one reference.
     *
     * By default, the reference is in the default and latest revisions and in
     * no past revision. This suits a reference that has no revisions, such as
     * an edge of a menu.
     *
     * @param string $relation
     *   what the edge means, such as Relation::REFERENCE
     * @param string|null $field
     *   the field of the `from` node that contains the reference, or null for
     *   an edge that no field contains
     */
    public static function edge(string $relation, ?string $field, string $langcode, bool $default = true, bool $latest = true, bool $past = false): ReferenceEdgeProps
    {
        return ReferenceEdgeProps::of([
            'relation' => $relation,
            ...null === $field ? [] : ['field' => $field],
            'langcode' => $langcode,
            ...$past ? ['past' => true] : [],
            'default' => $default,
            'latest' => $latest,
            'references' => [self::of($relation, $field, $langcode, $default, $latest, $past)],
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
        /** @var array<string, array{0: bool, 1: bool, 2: bool}> $merged past, default and latest, by "relation:field:langcode" */
        $merged = [];
        foreach ($lists as $list) {
            foreach ($list as $entry) {
                $at = is_string($entry) ? strrpos($entry, ':') : false;
                if (!is_string($entry) || false === $at) {
                    continue;
                }
                $key = substr($entry, 0, $at);
                $revisions = explode('+', substr($entry, $at + 1));
                [$past, $default, $latest] = $merged[$key] ?? [false, false, false];
                $merged[$key] = [
                    $past || in_array('past', $revisions, true),
                    $default || in_array('default', $revisions, true),
                    $latest || in_array('latest', $revisions, true),
                ];
            }
        }
        ksort($merged);

        $references = [];
        foreach ($merged as $key => [$past, $default, $latest]) {
            $references[] = $key . ':' . self::revisions($past, $default, $latest);
        }

        return $references;
    }

    private static function revisions(bool $past, bool $default, bool $latest): string
    {
        $revisions = ['past' => $past, 'default' => $default, 'latest' => $latest] |> array_filter(...) |> array_keys(...);

        return [] === $revisions ? 'none' : implode('+', $revisions);
    }
}

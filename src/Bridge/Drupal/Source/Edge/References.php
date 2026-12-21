<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Edge;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * The `references` of an edge: what the edge is made of.
 *
 * There is one entry per relation, field and language, each with the revisions
 * that contain the reference. An entry is `relation:field:langcode:revisions`.
 * The field is empty for a relation that no field contains. The revisions are
 * each revision state that contains the reference (RevisionState), joined by
 * `+` in the order `past`, `current`, `future`, such as `past+current`. The
 * revisions are `none` for a disabled reference.
 *
 * The store keeps one edge per pair of nodes. The edge `relation`, `field`,
 * `langcode`, `past`, `current` and `future` describe the whole pair. For
 * example, an edge that is `created-by` in French and `owner` in English has
 * the `langcode` `*`. The `references` property keeps which relation is in
 * which language and revision (`created-by::fr:current`,
 * `owner:uid:en:current`). Each relation, field and language is listed once,
 * sorted. Filters cannot query a list, so filters use the properties of the
 * whole pair.
 *
 * @internal
 */
final class References
{
    /**
     * The revisions of a disabled reference, which is in no revision state.
     */
    private const NONE = 'none';

    /**
     * Formats one reference as an entry of `references`.
     *
     * @param Bridge\Revision\RevisionStates $in
     *   the revision states of the revisions that contain the reference
     */
    public static function of(string $relation, ?string $field, string $langcode, Bridge\Revision\RevisionStates $in): string
    {
        return $relation . ':' . $field . ':' . $langcode . ':' . self::revisions($in);
    }

    /**
     * Makes the properties of an edge of one reference.
     *
     * By default, the reference is current. This suits a reference that has
     * no revisions, such as an edge of a menu.
     *
     * @param string $relation
     *   what the edge means, such as Relation::REFERENCE
     * @param string|null $field
     *   the field of the `from` node that contains the reference, or null for
     *   an edge that no field contains
     * @param Bridge\Revision\RevisionStates|null $in
     *   the revision states of the revisions that contain the reference, or
     *   null for current
     */
    public static function edge(string $relation, ?string $field, string $langcode, ?Bridge\Revision\RevisionStates $in = null): ReferenceEdgeProps
    {
        $in ??= Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current);

        return ReferenceEdgeProps::of([
            'relation' => $relation,
            ...null === $field ? [] : ['field' => $field],
            'langcode' => $langcode,
            ...self::flags($in),
            'references' => [self::of($relation, $field, $langcode, $in)],
        ]);
    }

    /**
     * Gets the edge props that say which revision states contain an edge.
     *
     * `current` is always written. `past` and `future` are written only when
     * true.
     *
     * @return array{current: bool, past?: true, future?: true}
     */
    public static function flags(Bridge\Revision\RevisionStates $in): array
    {
        return [
            ...$in->has(Bridge\Revision\RevisionState::Past) ? ['past' => true] : [],
            'current' => $in->has(Bridge\Revision\RevisionState::Current),
            ...$in->has(Bridge\Revision\RevisionState::Future) ? ['future' => true] : [],
        ];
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
        /** @var array<string, Bridge\Revision\RevisionStates> $merged by "relation:field:langcode" */
        $merged = [];
        foreach ($lists as $list) {
            foreach ($list as $entry) {
                $at = is_string($entry) ? strrpos($entry, ':') : false;
                if (!is_string($entry) || false === $at) {
                    continue;
                }
                $key = substr($entry, 0, $at);
                $in = explode('+', substr($entry, $at + 1)) |> Bridge\Revision\RevisionStates::fromValues(...);
                $merged[$key] = ($merged[$key] ?? Bridge\Revision\RevisionStates::none())->with($in);
            }
        }
        ksort($merged);

        $references = [];
        foreach ($merged as $key => $in) {
            $references[] = $key . ':' . self::revisions($in);
        }

        return $references;
    }

    private static function revisions(Bridge\Revision\RevisionStates $in): string
    {
        return $in->isEmpty() ? self::NONE : implode('+', $in->values());
    }
}

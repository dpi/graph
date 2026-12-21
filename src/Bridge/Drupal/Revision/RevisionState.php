<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Revision;

use Dpi\Graph\Filter;

/**
 * Names the states of the revisions of an entity that contain a reference.
 *
 * A revision is in one state in each language. The states say what a visitor
 * of the site sees, so the default revision is current in a language only
 * when the translation is published. An entity type without a published flag
 * is always published.
 *
 * The value of a state is stored outside the code, so the enum is backed and
 * a value must never change. The value is the name of a boolean edge prop
 * (prop()), so a search of one state needs one condition, such as
 * `current = true`. The value is also stored in the entity settings and in the
 * reachability settings, and is the `revision` query of a Graph tab URL.
 */
enum RevisionState: string
{
    /**
     * A revision that the site no longer shows.
     *
     * For example, an older revision, a draft that a newer draft replaced, or
     * the revision that unpublished an entity.
     */
    case Past = 'past';

    /**
     * The revision that the site shows.
     */
    case Current = 'current';

    /**
     * A revision that the site does not show yet.
     *
     * For example, a draft newer than the revision that the site shows, or the
     * newest revision of an entity that was never published.
     */
    case Future = 'future';

    /**
     * Gets the name of the boolean edge prop of this state, such as `current`.
     *
     * The prop is true when a revision in this state contains the reference.
     */
    public function prop(): string
    {
        return $this->value;
    }

    /**
     * Gets the edge condition of this state, such as `current = true`.
     */
    public function condition(): Filter\Condition
    {
        return Filter\Condition::eq($this->prop(), true);
    }

    /**
     * Gets the bit of the state: past 1, current 2, future 4.
     *
     * RevisionStates::bits() stores a set of states as the sum of these bits.
     *
     * @return 1|2|4
     */
    public function bit(): int
    {
        return match ($this) {
            self::Past => 1,
            self::Current => 2,
            self::Future => 4,
        };
    }
}

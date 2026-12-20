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
 * Names the revisions of an entity that contain a reference.
 *
 * The value of a state is stored outside the code, so the enum is backed and
 * a value must never change. The value is the name of a boolean edge prop
 * (prop()), so a search of one state needs one condition, such as
 * `default = true`. The value is also stored in the entity settings and in the
 * reachability settings, and is the `revision` query of a Graph tab URL.
 */
enum RevisionState: string
{
    /**
     * Any revision that is not the default or the latest revision.
     *
     * For example, an older revision, or a draft that a newer draft replaced.
     */
    case Past = 'past';

    /**
     * The default revision, which the site shows.
     */
    case Default = 'default';

    /**
     * The latest revision.
     *
     * The latest revision is the default revision when the entity has no
     * forward revision (a draft newer than the default revision).
     */
    case Latest = 'latest';

    /**
     * Gets the name of the boolean edge prop of this state, such as `default`.
     *
     * The prop is true when a revision in this state contains the reference.
     */
    public function prop(): string
    {
        return $this->value;
    }

    /**
     * Gets the edge condition of this state, such as `default = true`.
     */
    public function condition(): Filter\Condition
    {
        return Filter\Condition::eq($this->prop(), true);
    }

    /**
     * Gets the bit of the state: past 1, default 2, latest 4.
     *
     * RevisionStates::bits() stores a set of states as the sum of these bits.
     *
     * @return 1|2|4
     */
    public function bit(): int
    {
        return match ($this) {
            self::Past => 1,
            self::Default => 2,
            self::Latest => 4,
        };
    }
}

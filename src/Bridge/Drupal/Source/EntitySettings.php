<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * The settings of EntityGraphSource for one namespace of a connection.
 *
 * The entity settings say which revision states the graph records. The
 * current state is always recorded.
 */
final readonly class EntitySettings implements SourceSettingsInterface
{
    /**
     * The revision states that the graph records.
     */
    public Bridge\Revision\RevisionStates $revisions;

    /**
     * The current state is recorded whether or not $revisions has the
     * current state.
     *
     * @param Bridge\Revision\RevisionStates|null $revisions
     *   the revision states to record. When null, the current and future
     *   states are recorded. Past revisions are recorded only when
     *   $revisions has the past state, because every past revision of an
     *   entity is then loaded each time the entity is collected.
     */
    public function __construct(?Bridge\Revision\RevisionStates $revisions = null)
    {
        $revisions ??= Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future);
        $this->revisions = $revisions->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current));
    }

    /**
     * Checks whether the graph records a revision state.
     */
    public function records(Bridge\Revision\RevisionState $state): bool
    {
        return $this->revisions->has($state);
    }
}

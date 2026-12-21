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
 * The settings say which revision states the graph records. The current
 * state is always recorded.
 *
 * The container stores the settings of each namespace in
 * EntitySettingsByNamespace.
 */
final readonly class EntitySettings
{
    /**
     * The key of the revision states in toArray().
     */
    public const REVISIONS = 'revisions';

    private function __construct(
        public Bridge\Revision\RevisionStates $revisions,
    ) {
    }

    /**
     * Makes the settings.
     *
     * The current state is recorded whether or not $revisions has the
     * current state.
     *
     * @param Bridge\Revision\RevisionStates|null $revisions
     *   the revision states to record. When null, the current and future
     *   states are recorded. Past revisions are recorded only when
     *   $revisions has the past state, because every past revision of an
     *   entity is then loaded each time the entity is collected.
     */
    public static function of(?Bridge\Revision\RevisionStates $revisions = null): self
    {
        $revisions ??= Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future);

        return new self(revisions: $revisions->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current)));
    }

    /**
     * Makes the settings from the array of toArray().
     *
     * When the `revisions` key is missing, the current and future states are
     * recorded.
     *
     * @param array<mixed> $settings
     */
    public static function fromArray(array $settings): self
    {
        $revisions = $settings[self::REVISIONS] ?? null;

        return self::of(is_iterable($revisions) ? Bridge\Revision\RevisionStates::fromValues($revisions) : null);
    }

    /**
     * Checks whether the graph records a revision state.
     */
    public function records(Bridge\Revision\RevisionState $state): bool
    {
        return $this->revisions->has($state);
    }

    /**
     * Gets the settings as an array, to store in the container.
     *
     * @return array{revisions: list<string>}
     */
    public function toArray(): array
    {
        return [self::REVISIONS => $this->revisions->values()];
    }
}

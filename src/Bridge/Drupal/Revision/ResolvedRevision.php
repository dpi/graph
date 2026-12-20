<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Revision;

/**
 * The revision states of one revision, and the languages in which the
 * revision is latest.
 *
 * A past or default revision is past or default in every language. A revision
 * can be latest in some languages only, because each translation has a latest
 * revision. For example, a French draft is still the latest French revision
 * after a newer English draft is saved. A language is a langcode.
 * EdgeSet::LANGCODE_ALL stands for the fields that are not translatable.
 *
 * A revision is forward in a language when the revision is latest in that
 * language and newer than the default revision. The default revision of an
 * entity without a draft is latest, and is not forward in any language.
 */
final readonly class ResolvedRevision
{
    /**
     * @param list<string>|null $latest
     *   the languages in which the revision is latest, or null for every
     *   language. Empty for a revision that is not latest.
     * @param list<string>|null $forward
     *   the languages in which the revision is forward, or null for every
     *   language
     */
    private function __construct(
        public RevisionStates $states,
        private ?array $latest,
        private ?array $forward,
    ) {
    }

    /**
     * Makes a revision with these states.
     *
     * @param list<string>|null $latest
     * @param list<string>|null $forward
     */
    public static function of(RevisionStates $states, ?array $latest = null, ?array $forward = []): self
    {
        $isLatest = $states->has(RevisionState::Latest);

        return new self(
            states: $states,
            latest: $isLatest ? $latest : [],
            forward: $isLatest ? $forward : [],
        );
    }

    /**
     * Makes a revision without a state.
     */
    public static function none(): self
    {
        return self::of(RevisionStates::none());
    }

    public function has(RevisionState $state): bool
    {
        return $this->states->has($state);
    }

    public function isEmpty(): bool
    {
        return $this->states->isEmpty();
    }

    /**
     * Checks whether the revision is latest in a language.
     *
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     */
    public function latestIn(string $langcode): bool
    {
        return $this->has(RevisionState::Latest) && (null === $this->latest || in_array($langcode, $this->latest, true));
    }

    /**
     * Checks whether the revision is forward in a language.
     *
     * A forward revision is latest, and newer than the default revision.
     *
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     */
    public function forwardIn(string $langcode): bool
    {
        return $this->has(RevisionState::Latest) && (null === $this->forward || in_array($langcode, $this->forward, true));
    }

    /**
     * Makes a revision with the states and languages of both this revision and
     * the other revision.
     */
    #[\NoDiscard]
    public function with(self $other): self
    {
        return self::of(
            states: $this->states->with($other->states),
            latest: self::languages($this->latest, $other->latest),
            forward: self::languages($this->forward, $other->forward),
        );
    }

    /**
     * Makes a revision with only the states that are also in $recorded.
     */
    #[\NoDiscard]
    public function intersect(RevisionStates $recorded): self
    {
        return self::of(
            states: $this->states->intersect($recorded),
            latest: $this->latest,
            forward: $this->forward,
        );
    }

    /**
     * @param list<string>|null $languages
     * @param list<string>|null $more
     *
     * @return list<string>|null
     */
    private static function languages(?array $languages, ?array $more): ?array
    {
        return null === $languages || null === $more ? null : [...$languages, ...$more] |> array_unique(...) |> array_values(...);
    }
}

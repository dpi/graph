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
 * The revision states of one revision, in each language.
 *
 * A revision can have a different state in each language, because each
 * translation is published separately and has a newest revision. For example,
 * the default revision is current in English, where the translation is
 * published, and future in French, where the translation was never published.
 * A language is a langcode. EdgeSet::LANGCODE_ALL stands for the fields that
 * are not translatable.
 *
 * A revision of an entity has one state in a language. A revision of an
 * embedded entity, such as a paragraph, gets the states of every host
 * revision that references the revision, so the revision can have several
 * states in a language.
 */
final readonly class ResolvedRevision
{
    /**
     * @param RevisionStates $states
     *   the states in every language that is not a key of $languages
     * @param array<string, RevisionStates> $languages
     *   langcode, or EdgeSet::LANGCODE_ALL => the states in the language
     */
    private function __construct(
        private RevisionStates $states,
        private array $languages,
    ) {
    }

    /**
     * Makes a revision with these states.
     *
     * A language with the same states as $states is not kept, because in()
     * gets $states for that language anyway. So a revision with the same
     * states in every language keeps no languages.
     *
     * @param RevisionStates $states
     *   the states in every language that is not a key of $languages
     * @param array<string, RevisionStates> $languages
     *   langcode, or EdgeSet::LANGCODE_ALL => the states in the language
     */
    public static function of(RevisionStates $states, array $languages = []): self
    {
        return new self(
            states: $states,
            languages: [] === $languages ? [] : array_filter($languages, static fn (RevisionStates $in): bool => $in !== $states),
        );
    }

    /**
     * Makes a revision without a state.
     */
    public static function none(): self
    {
        return self::of(RevisionStates::none());
    }

    /**
     * Checks whether the revision is in a state in one or more languages.
     */
    public function has(RevisionState $state): bool
    {
        return $this->states->has($state) || array_any($this->languages, static fn (RevisionStates $states): bool => $states->has($state));
    }

    /**
     * Checks whether the revision has no state in any language.
     */
    public function isEmpty(): bool
    {
        return $this->states->isEmpty() && array_all($this->languages, static fn (RevisionStates $states): bool => $states->isEmpty());
    }

    /**
     * Gets the states of the revision in a language.
     *
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL
     */
    public function in(string $langcode): RevisionStates
    {
        return $this->languages[$langcode] ?? $this->states;
    }

    /**
     * Makes a revision with the states of both this revision and the other
     * revision, in each language.
     */
    #[\NoDiscard]
    public function with(self $other): self
    {
        $languages = [];
        foreach (array_keys($this->languages + $other->languages) as $langcode) {
            $languages[$langcode] = $this->in($langcode)->with($other->in($langcode));
        }

        return self::of(
            states: $this->states->with($other->states),
            languages: $languages,
        );
    }

    /**
     * Makes a revision with only the states that are also in $recorded.
     *
     * Returns this revision when every state is in $recorded.
     */
    #[\NoDiscard]
    public function intersect(RevisionStates $recorded): self
    {
        $states = $this->states->intersect($recorded);
        $languages = array_map(static fn (RevisionStates $in): RevisionStates => $in->intersect($recorded), $this->languages);

        return $states === $this->states && $languages === $this->languages ? $this : self::of(
            states: $states,
            languages: $languages,
        );
    }
}

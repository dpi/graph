<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Revision;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * The revisions of one entity that decide the revision states of the entity.
 *
 * The default revision and the newest revision of each language have a state
 * in each language (states()). RevisionResolver explains the states. Every
 * other revision of the entity is past, and is not listed here.
 *
 * The newest revision of a language is the newest revision that changed the
 * translation, when newer than the default revision. Otherwise the default
 * revision is the newest revision of the language. For example, an entity has
 * a French draft and then a newer English draft. The French draft is the
 * newest French revision, and the English draft is the newest English
 * revision. A newest revision has no state in the other languages.
 *
 * A revision id that is an int is newer than a smaller revision id. A revision
 * id that is a string is newer than every different revision id.
 *
 * @internal
 */
final readonly class EntityRevisions
{
    /**
     * @param int|string $latest
     *   the newest revision of the entity
     * @param array<string, int|string> $newest
     *   langcode => the newest revision that changed the translation. Empty
     *   when not known. Every language then has the newest revision of the
     *   entity.
     * @param array<string, bool>|null $published
     *   langcode => whether the translation is published in the default
     *   revision. Null for an entity type without a published flag.
     * @param array<string, int|string> $lastPublished
     *   langcode => the newest revision in which the translation is published.
     *   A translation that was never published has no entry.
     * @param array<string, list<int|string>> $unpublished
     *   langcode => the revisions that changed the translation and did not
     *   publish the translation. The revisions older than the last published
     *   revision are optional.
     */
    private function __construct(
        private int|string $default,
        private int|string $latest,
        private array $newest,
        private ?array $published,
        private array $lastPublished,
        private array $unpublished,
    ) {
    }

    /**
     * Makes the revisions of an entity.
     *
     * @param array<string, bool>|null $published
     * @param array<string, int|string> $newest
     * @param array<string, int|string> $lastPublished
     * @param array<string, list<int|string>> $unpublished
     */
    public static function of(int|string $default, int|string $latest, ?array $published, array $newest = [], array $lastPublished = [], array $unpublished = []): self
    {
        return new self(
            default: $default,
            latest: $latest,
            newest: $newest,
            published: $published,
            lastPublished: $lastPublished,
            unpublished: $unpublished,
        );
    }

    /**
     * Makes the one revision of an entity of an entity type without revisions.
     *
     * The entity id is used as the revision id. Nothing says whether a
     * translation was ever published, so a translation that is not published
     * is future (states()).
     *
     * @param array<string, bool>|null $published
     */
    public static function unrevisioned(int|string $id, ?array $published): self
    {
        return self::of(default: $id, latest: $id, published: $published);
    }

    /**
     * Gets the states of the default revision, in each language.
     */
    public function ofDefault(): ResolvedRevision
    {
        return $this->resolved(array_first($this->statesByRevision()) ?? [], isDefault: true);
    }

    /**
     * Gets the states of the default revision and of the newest revision of
     * each language.
     *
     * @return array<int|string, ResolvedRevision>
     *   revision id => the states of the revision. The default revision is
     *   first.
     */
    public function states(): array
    {
        $byRevision = $this->statesByRevision();
        $default = array_key_first($byRevision);
        $states = [];
        foreach ($byRevision as $revisionId => $languages) {
            $states[$revisionId] = $this->resolved($languages, isDefault: $revisionId === $default);
        }

        return $states;
    }

    /**
     * Finds the state of each revision in each language.
     *
     * @return array<int|string, array<string, RevisionStates>>
     *   revision id => langcode, or EdgeSet::LANGCODE_ALL => the state. The
     *   default revision is first.
     */
    private function statesByRevision(): array
    {
        $in = [$this->default => []];
        foreach ($this->newestByLanguage() as $langcode => $newest) {
            $langcode = (string) $langcode;
            $published = $this->isPublished($langcode);
            $in[$newest][$langcode] = RevisionStates::of(match (true) {
                // The site shows the default revision of a published
                // translation. A newer revision is not shown yet.
                $published => $newest === $this->default ? RevisionState::Current : RevisionState::Future,
                $this->isUnpublishedByNewest($langcode) => RevisionState::Past,
                default => RevisionState::Future,
            });
            if ($newest !== $this->default) {
                $in[$this->default][$langcode] = RevisionStates::of($published ? RevisionState::Current : RevisionState::Past);
            }
        }

        return $in;
    }

    /**
     * Makes the states of a revision from the state in each language.
     *
     * A language that is not listed in $languages gets the state of the fields
     * that are not translatable, for the default revision, and for every
     * revision when the newest revision of each language is not known. A
     * newest revision of some languages has no state in the other languages.
     *
     * @param array<string, RevisionStates> $languages
     */
    private function resolved(array $languages, bool $isDefault): ResolvedRevision
    {
        $everyLanguage = $languages[Bridge\Source\Edge\EdgeSet::LANGCODE_ALL] ?? RevisionStates::none();

        return ResolvedRevision::of($isDefault || !$this->knowsNewestByLanguage() ? $everyLanguage : RevisionStates::none(), $languages);
    }

    /**
     * Checks whether the newest revision of each language is known.
     *
     * An entity without a newer revision has the default revision in every
     * language.
     */
    private function knowsNewestByLanguage(): bool
    {
        return $this->default === $this->latest || [] !== $this->newest;
    }

    /**
     * Gets the newest revision of each language.
     *
     * The languages are the translations of the default revision, and the
     * languages that a newer revision changed. When the newest revision of
     * each language is not known, only EdgeSet::LANGCODE_ALL is listed.
     *
     * @return array<int|string, int|string>
     *   langcode => revision id. EdgeSet::LANGCODE_ALL is first, with the
     *   newest revision of the entity. PHP changes a numeric langcode to an
     *   int key.
     */
    private function newestByLanguage(): array
    {
        $newest = [Bridge\Source\Edge\EdgeSet::LANGCODE_ALL => $this->latest];
        if (!$this->knowsNewestByLanguage()) {
            return $newest;
        }
        foreach (array_keys(($this->published ?? []) + $this->newest) as $langcode) {
            $changed = $this->newest[$langcode] ?? $this->default;
            $newest[$langcode] = self::isNewer($changed, than: $this->default) ? $changed : $this->default;
        }

        return $newest;
    }

    /**
     * Checks whether a translation is published in the default revision.
     *
     * The fields that are not translatable (EdgeSet::LANGCODE_ALL) are
     * published when any translation is published.
     */
    private function isPublished(string $langcode): bool
    {
        return match (true) {
            null === $this->published => true,
            Bridge\Source\Edge\EdgeSet::LANGCODE_ALL === $langcode => in_array(true, $this->published, true),
            default => $this->published[$langcode] ?? false,
        };
    }

    /**
     * Checks whether the newest revision of a language that is not published
     * is the revision that unpublished the translation.
     *
     * The translation was published before, and no more than one revision
     * changed the translation since. That one revision unpublished the
     * translation. For example, an editor archives a page. A second revision
     * since means that the translation was changed again.
     *
     * The fields that are not translatable (EdgeSet::LANGCODE_ALL) use the
     * revisions of every translation.
     */
    private function isUnpublishedByNewest(string $langcode): bool
    {
        $everyLanguage = Bridge\Source\Edge\EdgeSet::LANGCODE_ALL === $langcode;
        $last = $everyLanguage ? self::newest(array_values($this->lastPublished)) : $this->lastPublished[$langcode] ?? null;
        // A revision newer than the default revision can publish the
        // translation. The translation is then not shown yet.
        if (null === $last || self::isNewer($last, than: $this->default)) {
            return false;
        }
        $unpublished = $everyLanguage
            ? array_merge([], ...array_values($this->unpublished)) |> array_unique(...)
            : $this->unpublished[$langcode] ?? [];
        $since = array_filter($unpublished, static fn (int|string $revisionId): bool => self::isNewer($revisionId, than: $last));

        return count($since) <= 1;
    }

    /**
     * Gets the newest of some revisions of the entity, or null for none.
     *
     * @param list<int|string> $revisionIds
     */
    private static function newest(array $revisionIds): int|string|null
    {
        $newest = null;
        foreach ($revisionIds as $revisionId) {
            if (null === $newest || self::isNewer($revisionId, than: $newest)) {
                $newest = $revisionId;
            }
        }

        return $newest;
    }

    private static function isNewer(int|string $revisionId, int|string $than): bool
    {
        return is_int($revisionId) && is_int($than) ? $revisionId > $than : $revisionId !== $than;
    }
}

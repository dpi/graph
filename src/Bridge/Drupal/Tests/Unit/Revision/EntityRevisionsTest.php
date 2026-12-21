<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Revision;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Revision\EntityRevisions::class)]
final class EntityRevisionsTest extends TestCase
{
    /**
     * Tests that the default revision of a published entity is current.
     */
    public function testPublished(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(default: 3, latest: 3, published: ['en' => true]);

        self::assertSame([3 => ['*' => 'current', 'en' => 'current', 'fr' => 'current']], self::states($revisions));
        self::assertEquals($revisions->states()[3], $revisions->ofDefault());
    }

    /**
     * Tests that an entity type without a published flag is published.
     */
    public function testNoPublishedFlag(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(default: 3, latest: 4, published: null);

        self::assertSame(
            [3 => ['*' => 'current', 'en' => 'current', 'fr' => 'current'], 4 => ['*' => 'future', 'en' => 'future', 'fr' => 'future']],
            self::states($revisions),
        );
    }

    /**
     * Tests that a newer revision of a published entity is future.
     *
     * The newest revision of each language is not known, so the newer
     * revision is future in every language.
     */
    public function testDraft(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(default: 3, latest: 4, published: ['en' => true]);

        self::assertSame(
            [3 => ['*' => 'current', 'en' => 'current', 'fr' => 'current'], 4 => ['*' => 'future', 'en' => 'future', 'fr' => 'future']],
            self::states($revisions),
        );
    }

    /**
     * Tests that each language has a newest revision.
     *
     * The entity has a French draft and then a newer English draft. A third
     * language has no draft.
     */
    public function testDraftByLanguage(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(
            default: 3,
            latest: 5,
            published: ['en' => true, 'fr' => true, 'de' => true],
            newest: ['en' => 5, 'fr' => 4, 'de' => 2],
        );

        self::assertSame(
            [
                3 => ['*' => 'current', 'en' => 'current', 'fr' => 'current', 'de' => 'current'],
                5 => ['*' => 'future', 'en' => 'future', 'fr' => '', 'de' => ''],
                4 => ['*' => '', 'en' => '', 'fr' => 'future', 'de' => ''],
            ],
            self::states($revisions, ['*', 'en', 'fr', 'de']),
        );
    }

    /**
     * Tests that a draft of a language without a translation in the default
     * revision is future, and that the default revision is past in that
     * language.
     */
    public function testDraftOfNewLanguage(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(default: 3, latest: 4, published: ['en' => true], newest: ['en' => 3, 'fr' => 4]);

        self::assertSame(
            [3 => ['*' => 'current', 'en' => 'current', 'fr' => 'past'], 4 => ['*' => 'future', 'en' => '', 'fr' => 'future']],
            self::states($revisions),
        );
    }

    /**
     * Tests that an entity that was never published is future.
     */
    public function testNeverPublished(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(default: 3, latest: 3, published: ['en' => false], unpublished: ['en' => [1, 2, 3]]);

        self::assertSame([3 => ['*' => 'future', 'en' => 'future', 'fr' => 'future']], self::states($revisions));
    }

    /**
     * Tests that the newest revision is past when that revision unpublished
     * the translation.
     *
     * The unpublished revisions from before the translation was last published
     * do not count.
     */
    public function testUnpublishedByNewest(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(
            default: 4,
            latest: 4,
            published: ['en' => false],
            lastPublished: ['en' => 3],
            unpublished: ['en' => [1, 2, 4]],
        );
        self::assertSame([4 => ['*' => 'past', 'en' => 'past', 'fr' => 'past']], self::states($revisions));

        // The published flag was changed without a new revision that changed
        // the translation.
        $inPlace = Bridge\Revision\EntityRevisions::of(default: 4, latest: 4, published: ['en' => false], lastPublished: ['en' => 3]);
        self::assertSame([4 => ['*' => 'past', 'en' => 'past', 'fr' => 'past']], self::states($inPlace));
    }

    /**
     * Tests that the newest revision is future when a revision changed the
     * translation again after the translation was unpublished.
     */
    public function testChangedSinceUnpublished(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(
            default: 5,
            latest: 5,
            published: ['en' => false],
            lastPublished: ['en' => 3],
            unpublished: ['en' => [4, 5]],
        );
        self::assertSame([5 => ['*' => 'future', 'en' => 'future', 'fr' => 'future']], self::states($revisions));

        // The newer revision is not the default revision.
        $draft = Bridge\Revision\EntityRevisions::of(
            default: 4,
            latest: 5,
            published: ['en' => false],
            newest: ['en' => 5],
            lastPublished: ['en' => 3],
            unpublished: ['en' => [4, 5]],
        );
        self::assertSame(
            [4 => ['*' => 'past', 'en' => 'past', 'fr' => 'past'], 5 => ['*' => 'future', 'en' => 'future', 'fr' => '']],
            self::states($draft),
        );
    }

    /**
     * Tests that an unpublished entity is future when a revision newer than
     * the default revision publishes the entity.
     */
    public function testPublishedByNewerRevision(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(
            default: 4,
            latest: 5,
            published: ['en' => false],
            newest: ['en' => 5],
            lastPublished: ['en' => 5],
            unpublished: ['en' => [4]],
        );

        self::assertSame(
            [4 => ['*' => 'past', 'en' => 'past', 'fr' => 'past'], 5 => ['*' => 'future', 'en' => 'future', 'fr' => '']],
            self::states($revisions),
        );
    }

    /**
     * Tests that each translation has a state.
     *
     * English is published. French was never published. A revision
     * unpublished German. The fields that are not translatable are current,
     * because one translation is published.
     */
    public function testTranslations(): void
    {
        $revisions = Bridge\Revision\EntityRevisions::of(
            default: 4,
            latest: 4,
            published: ['en' => true, 'fr' => false, 'de' => false],
            lastPublished: ['en' => 4, 'de' => 3],
            unpublished: ['fr' => [2, 3, 4], 'de' => [4]],
        );

        self::assertSame(
            [4 => ['*' => 'current', 'en' => 'current', 'fr' => 'future', 'de' => 'past', 'es' => 'current']],
            self::states($revisions, ['*', 'en', 'fr', 'de', 'es']),
        );
    }

    /**
     * Tests that the fields that are not translatable use the revisions of
     * every translation, when no translation is published.
     */
    public function testNoTranslationPublished(): void
    {
        // Revision 3 unpublished English, and revision 4 unpublished French.
        // So two revisions changed the entity since revision 2, the newest
        // published revision of any translation.
        $changed = Bridge\Revision\EntityRevisions::of(
            default: 4,
            latest: 4,
            published: ['en' => false, 'fr' => false],
            lastPublished: ['en' => 2, 'fr' => 3],
            unpublished: ['en' => [3], 'fr' => [4]],
        );
        self::assertSame([4 => ['*' => 'past', 'en' => 'past', 'fr' => 'past']], self::states($changed));

        // Revision 3 added a French translation that was never published.
        $added = Bridge\Revision\EntityRevisions::of(
            default: 3,
            latest: 3,
            published: ['en' => false, 'fr' => false],
            lastPublished: ['en' => 1],
            unpublished: ['en' => [2], 'fr' => [3]],
        );
        self::assertSame([3 => ['*' => 'future', 'en' => 'past', 'fr' => 'future']], self::states($added));

        // One revision unpublished both translations.
        $both = Bridge\Revision\EntityRevisions::of(
            default: 2,
            latest: 2,
            published: ['en' => false, 'fr' => false],
            lastPublished: ['en' => 1, 'fr' => 1],
            unpublished: ['en' => [2], 'fr' => [2]],
        );
        self::assertSame([2 => ['*' => 'past', 'en' => 'past', 'fr' => 'past']], self::states($both));
    }

    /**
     * Tests an entity of an entity type without revisions.
     *
     * A translation that is not published is future. An entity id that is a
     * numeric string is the same array key as the int.
     */
    public function testUnrevisioned(): void
    {
        $entity = Bridge\Revision\EntityRevisions::unrevisioned('12', ['en' => true, 'fr' => false]);
        self::assertSame([12 => ['*' => 'current', 'en' => 'current', 'fr' => 'future']], self::states($entity));
        self::assertSame(['current'], $entity->ofDefault()->in('de')->values());

        $unpublished = Bridge\Revision\EntityRevisions::unrevisioned('front', ['und' => false]);
        self::assertSame(['front' => ['*' => 'future', 'en' => 'future', 'fr' => 'future']], self::states($unpublished));

        $noFlag = Bridge\Revision\EntityRevisions::unrevisioned('front', null);
        self::assertSame(['current'], $noFlag->ofDefault()->in('en')->values());
    }

    /**
     * Tests that a revision id that is a string is newer than every different
     * revision id.
     */
    public function testStringRevisionIds(): void
    {
        $draft = Bridge\Revision\EntityRevisions::of(default: 'b', latest: 'c', published: ['en' => true, 'fr' => true], newest: ['en' => 'c', 'fr' => 'b']);
        self::assertSame(
            ['b' => ['*' => 'current', 'en' => 'current', 'fr' => 'current'], 'c' => ['*' => 'future', 'en' => 'future', 'fr' => '']],
            self::states($draft),
        );

        // The last published revision is a different revision id, so that
        // revision counts as newer than the default revision. The unpublished
        // entity is then future, and never past.
        $unpublished = Bridge\Revision\EntityRevisions::of(
            default: 'b',
            latest: 'b',
            published: ['en' => false],
            lastPublished: ['en' => 'a'],
            unpublished: ['en' => ['b']],
        );
        self::assertSame(['b' => ['*' => 'future', 'en' => 'future', 'fr' => 'future']], self::states($unpublished));
    }

    /**
     * Gets the state of each revision in some languages, as the values of the
     * states.
     *
     * @param list<string> $langcodes
     *
     * @return array<int|string, array<string, string>>
     *   revision id => langcode => the states, joined by a comma
     */
    private static function states(Bridge\Revision\EntityRevisions $revisions, array $langcodes = ['*', 'en', 'fr']): array
    {
        return array_map(
            static fn (Bridge\Revision\ResolvedRevision $in): array => array_combine($langcodes, array_map(static fn (string $langcode): string => implode(',', $in->in($langcode)->values()), $langcodes)),
            $revisions->states(),
        );
    }
}

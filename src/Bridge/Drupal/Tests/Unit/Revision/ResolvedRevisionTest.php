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

#[CoversClass(Bridge\Revision\ResolvedRevision::class)]
final class ResolvedRevisionTest extends TestCase
{
    /**
     * Tests that a revision without languages has the same states in every
     * language.
     */
    public function testEveryLanguage(): void
    {
        $revision = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current));

        self::assertTrue($revision->has(Bridge\Revision\RevisionState::Current));
        self::assertFalse($revision->has(Bridge\Revision\RevisionState::Future));
        self::assertSame(['current'], $revision->in('fr')->values());
        self::assertSame(['current'], $revision->in('*')->values());
        self::assertFalse($revision->isEmpty());
        self::assertTrue(Bridge\Revision\ResolvedRevision::none()->isEmpty());
    }

    /**
     * Tests that a revision has the states of a language only in that
     * language.
     */
    public function testLanguages(): void
    {
        $draft = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::none(), ['fr' => Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)]);

        self::assertSame(['future'], $draft->in('fr')->values());
        self::assertTrue($draft->in('en')->isEmpty());
        self::assertTrue($draft->in('*')->isEmpty());
        self::assertTrue($draft->has(Bridge\Revision\RevisionState::Future));
        self::assertFalse($draft->isEmpty());

        // The default revision of an entity with a French translation that was
        // never published.
        $default = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current), ['fr' => Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)]);
        self::assertSame(['current'], $default->in('en')->values());
        self::assertSame(['future'], $default->in('fr')->values());
    }

    /**
     * Tests that with() has the states of both revisions in each language.
     *
     * A paragraph revision that the current revision and a draft of a host
     * both reference is current, and future in the languages of the draft.
     */
    public function testWith(): void
    {
        $current = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current));
        $future = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future);
        $draft = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::none(), ['en' => $future, '*' => $future]);
        $french = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::none(), ['fr' => $future]);

        $both = $current->with($draft);
        self::assertSame(['current', 'future'], $both->in('en')->values());
        self::assertSame(['current', 'future'], $both->in('*')->values());
        self::assertSame(['current'], $both->in('fr')->values());

        $all = $both->with($french);
        self::assertSame(['current', 'future'], $all->in('fr')->values());
        self::assertSame(['current'], $all->in('de')->values());

        // A language of one revision gets the states that the other revision
        // has in every language.
        $past = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past));
        self::assertSame(['past', 'future'], $french->with($past)->in('fr')->values());
        self::assertSame(['past'], $french->with($past)->in('en')->values());
    }

    /**
     * Tests that a state the graph does not record is dropped in every
     * language.
     */
    public function testIntersect(): void
    {
        $revision = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current), ['fr' => Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)]);
        $current = $revision->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current));

        self::assertSame(['current'], $current->in('en')->values());
        self::assertTrue($current->in('fr')->isEmpty());
        self::assertFalse($current->has(Bridge\Revision\RevisionState::Future));
        self::assertTrue($revision->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past))->isEmpty());
    }

    /**
     * Tests that a language with the states of every language is not kept.
     */
    public function testSameStates(): void
    {
        $current = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current);
        $future = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future);

        self::assertEquals(Bridge\Revision\ResolvedRevision::of($current), Bridge\Revision\ResolvedRevision::of($current, ['en' => $current, '*' => $current]));
        self::assertEquals(Bridge\Revision\ResolvedRevision::of($current, ['fr' => $future]), Bridge\Revision\ResolvedRevision::of($current, ['en' => $current, 'fr' => $future]));

        // The draft adds nothing to the languages of a revision that is
        // current and future in every language.
        $both = Bridge\Revision\ResolvedRevision::of($current->with($future));
        self::assertEquals($both, $both->with(Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::none(), ['fr' => $future])));
    }

    /**
     * Tests that intersect() makes no revision when every state is recorded.
     */
    public function testIntersectUnchanged(): void
    {
        $revision = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current), ['fr' => Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)]);

        self::assertSame($revision, $revision->intersect(Bridge\Revision\RevisionStates::all()));
        self::assertSame($revision, $revision->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future)));
        self::assertNotSame($revision, $revision->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current)));
    }
}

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
     * The default revision with no draft is latest in every language, and
     * forward in none.
     */
    public function testNoDraft(): void
    {
        $revision = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default, Bridge\Revision\RevisionState::Latest));

        self::assertTrue($revision->has(Bridge\Revision\RevisionState::Default));
        self::assertTrue($revision->latestIn('fr'));
        self::assertTrue($revision->latestIn('*'));
        self::assertFalse($revision->forwardIn('fr'));
        self::assertFalse($revision->isEmpty());
        self::assertTrue(Bridge\Revision\ResolvedRevision::none()->isEmpty());
    }

    /**
     * A revision is latest and forward only in the languages named.
     */
    public function testLanguages(): void
    {
        $draft = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Latest), latest: ['fr'], forward: ['fr']);

        self::assertTrue($draft->latestIn('fr'));
        self::assertTrue($draft->forwardIn('fr'));
        self::assertFalse($draft->latestIn('en'));
        self::assertFalse($draft->forwardIn('en'));
        self::assertFalse($draft->latestIn('*'));
    }

    /**
     * A revision that is not latest is latest and forward in no language.
     */
    public function testNotLatest(): void
    {
        $past = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past), latest: null, forward: null);

        self::assertFalse($past->latestIn('en'));
        self::assertFalse($past->forwardIn('en'));
    }

    /**
     * A revision that the default revision and a draft of a host both
     * reference is default, and forward in the languages of the draft.
     */
    public function testWith(): void
    {
        $default = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default));
        $draft = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Latest), latest: ['en', '*'], forward: ['en', '*']);
        $french = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Latest), latest: ['fr'], forward: ['fr']);

        $both = $default->with($draft);
        self::assertSame(['default', 'latest'], $both->states->values());
        self::assertTrue($both->forwardIn('en'));
        self::assertFalse($both->latestIn('fr'));

        $all = $both->with($french);
        self::assertTrue($all->latestIn('fr'));
        self::assertTrue($all->forwardIn('fr'));

        // A revision latest in every language stays so.
        $every = $french->with(Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default, Bridge\Revision\RevisionState::Latest)));
        self::assertTrue($every->latestIn('de'));
        self::assertTrue($every->forwardIn('fr'));
        self::assertFalse($every->forwardIn('de'));
    }

    /**
     * A state the graph does not record is dropped, with its languages.
     */
    public function testIntersect(): void
    {
        $draft = Bridge\Revision\ResolvedRevision::of(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default, Bridge\Revision\RevisionState::Latest), forward: null);
        $default = $draft->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default));

        self::assertSame(['default'], $default->states->values());
        self::assertFalse($default->latestIn('en'));
        self::assertFalse($default->forwardIn('en'));
        self::assertTrue($draft->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past))->isEmpty());
    }
}

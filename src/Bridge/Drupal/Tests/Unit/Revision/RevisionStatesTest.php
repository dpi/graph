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
use Dpi\Graph\Filter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Revision\RevisionStates::class)]
#[CoversClass(Bridge\Revision\RevisionState::class)]
#[CoversClass(Bridge\Revision\Perspective::class)]
#[CoversClass(Bridge\Source\EntitySettings::class)]
final class RevisionStatesTest extends TestCase
{
    /**
     * The states are kept in order, past to future, without repeats.
     */
    public function testStates(): void
    {
        $states = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future, Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Future);

        self::assertSame([Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Future], [...$states]);
        self::assertSame(['past', 'future'], $states->values());
        self::assertCount(2, $states);
        self::assertFalse($states->has(Bridge\Revision\RevisionState::Current));
        self::assertTrue(Bridge\Revision\RevisionStates::none()->isEmpty());
        self::assertSame(['past', 'current', 'future'], Bridge\Revision\RevisionStates::all()->values());
        self::assertSame(['current', 'future'], Bridge\Revision\RevisionStates::fromValues(['future', 'nonsense', 1, 'current'])->values());
        self::assertSame(['past', 'current', 'future'], $states->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current))->values());
        self::assertSame(['future'], $states->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future))->values());
    }

    /**
     * Each set is made once, however the set is made.
     */
    public function testShared(): void
    {
        $states = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Future);

        self::assertSame($states, Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future, Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Future));
        self::assertSame($states, Bridge\Revision\RevisionStates::fromValues(['future', 'past']));
        self::assertSame($states, Bridge\Revision\RevisionStates::fromBits(5 | 8));
        self::assertSame($states, Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past)->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)));
        self::assertSame($states, Bridge\Revision\RevisionStates::all()->intersect($states));
        self::assertSame($states, Bridge\Revision\RevisionStates::fromEdge(Bridge\Source\Edge\ReferenceEdgeProps::of(['past' => true, 'current' => false, 'future' => true])));
        self::assertSame(Bridge\Revision\RevisionStates::none(), $states->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current)));
    }

    /**
     * A perspective follows the edges of its revision state, and of its language or every language.
     */
    public function testPerspective(): void
    {
        $past = Bridge\Revision\Perspective::of(Bridge\Revision\RevisionState::Past);
        self::assertTrue($past->filter()->edgeMatches(['past' => true, 'current' => false]));
        self::assertFalse($past->filter()->edgeMatches(['current' => true, 'future' => true]), 'No past marker: not past');
        self::assertTrue(Bridge\Revision\Perspective::of()->filter()->edgeMatches(['current' => true]));
        self::assertEquals([Filter\Condition::eq('future', true)], Bridge\Revision\Perspective::of(Bridge\Revision\RevisionState::Future)->conditions());

        $french = Bridge\Revision\Perspective::of(langcode: 'fr')->filter();
        self::assertTrue($french->edgeMatches(['current' => true, 'langcode' => 'fr']));
        self::assertTrue($french->edgeMatches(['current' => true, 'langcode' => Bridge\Source\Edge\EdgeSet::LANGCODE_ALL]));
        self::assertFalse($french->edgeMatches(['current' => true, 'langcode' => 'en']));
    }

    /**
     * Entity settings always record the current state, and record past revisions only when told to.
     */
    public function testEntitySettings(): void
    {
        self::assertSame(['revisions' => ['current', 'future']], Bridge\Source\EntitySettings::of()->toArray());
        self::assertSame(['revisions' => ['current', 'future']], Bridge\Source\EntitySettings::fromArray([])->toArray(), 'Missing: current and future');
        self::assertSame(['revisions' => ['past', 'current', 'future']], Bridge\Source\EntitySettings::of(Bridge\Revision\RevisionStates::all())->toArray());
        $settings = Bridge\Source\EntitySettings::fromArray(['revisions' => ['future']]);
        self::assertSame(['revisions' => ['current', 'future']], $settings->toArray());
        self::assertTrue($settings->records(Bridge\Revision\RevisionState::Current));
        self::assertFalse($settings->records(Bridge\Revision\RevisionState::Past));
        self::assertSame(['revisions' => ['current']], Bridge\Source\EntitySettings::fromArray(['revisions' => []])->toArray());
    }

    /**
     * An edge is in each state whose prop is true, and an edge without the props is current.
     */
    public function testFromEdge(): void
    {
        $edge = static fn (array $props): Bridge\Source\Edge\ReferenceEdgeProps => Bridge\Source\Edge\ReferenceEdgeProps::of($props);

        self::assertSame(['current'], Bridge\Revision\RevisionStates::fromEdge($edge(['current' => true]))->values());
        self::assertSame(['current', 'future'], Bridge\Revision\RevisionStates::fromEdge($edge(['current' => true, 'future' => true]))->values(), 'The current revision and a draft');
        self::assertSame(['future'], Bridge\Revision\RevisionStates::fromEdge($edge(['current' => false, 'future' => true]))->values(), 'Only a draft');
        self::assertSame(['past', 'current'], Bridge\Revision\RevisionStates::fromEdge($edge(['past' => true, 'current' => true]))->values());
        self::assertTrue(Bridge\Revision\RevisionStates::fromEdge($edge(['current' => false]))->isEmpty(), 'A disabled reference');
        self::assertSame(['current'], Bridge\Revision\RevisionStates::fromEdge($edge(['relation' => 'link']))->values(), 'Not of a revision');
    }

    /**
     * The edge alternatives match the edges that fromEdge() reads in one of the states.
     */
    public function testEdgeAlternatives(): void
    {
        self::assertSame([[]], Bridge\Revision\RevisionStates::all()->edgeAlternatives(), 'Every state: every edge');
        self::assertSame([], Bridge\Revision\RevisionStates::none()->edgeAlternatives());
        self::assertEquals(
            [[Filter\Condition::ne('current', false)], [Filter\Condition::eq('future', true)]],
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future)->edgeAlternatives(),
        );

        $edges = [
            'only the current revision' => ['current' => true],
            'the current revision and a draft' => ['current' => true, 'future' => true],
            'only a draft' => ['current' => false, 'future' => true],
            'only a past revision' => ['past' => true, 'current' => false],
            'a past and the current revision' => ['past' => true, 'current' => true],
            'a past revision and a draft' => ['past' => true, 'current' => false, 'future' => true],
            'a disabled reference' => ['current' => false],
            'not of a revision' => ['relation' => 'file-usage'],
        ];
        $sets = [
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Current),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Future),
        ];
        foreach ($sets as $states) {
            foreach ($edges as $label => $props) {
                $expected = !Bridge\Revision\RevisionStates::fromEdge(Bridge\Source\Edge\ReferenceEdgeProps::of($props))->intersect($states)->isEmpty();
                $matches = array_any($states->edgeAlternatives(), static fn (array $conditions): bool => Filter\Condition::all($conditions, $props));
                self::assertSame($expected, $matches, implode('+', $states->values()) . ': ' . $label);
            }
        }
    }

    /**
     * A set as bits, one per state, and back.
     */
    public function testBits(): void
    {
        self::assertSame(0, Bridge\Revision\RevisionStates::none()->bits());
        self::assertSame(7, Bridge\Revision\RevisionStates::all()->bits());
        self::assertSame(6, Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future)->bits());
        self::assertSame(['past', 'future'], Bridge\Revision\RevisionStates::fromBits(5)->values());
        self::assertSame(['current'], Bridge\Revision\RevisionStates::fromBits(2 | 8)->values(), 'Other bits skipped');
    }
}

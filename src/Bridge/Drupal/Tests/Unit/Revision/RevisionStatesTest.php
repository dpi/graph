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
     * The states are kept in order, past to latest, without repeats.
     */
    public function testStates(): void
    {
        $states = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Latest, Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Latest);

        self::assertSame([Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Latest], [...$states]);
        self::assertSame(['past', 'latest'], $states->values());
        self::assertCount(2, $states);
        self::assertFalse($states->has(Bridge\Revision\RevisionState::Default));
        self::assertTrue(Bridge\Revision\RevisionStates::none()->isEmpty());
        self::assertSame(['past', 'default', 'latest'], Bridge\Revision\RevisionStates::all()->values());
        self::assertSame(['default', 'latest'], Bridge\Revision\RevisionStates::fromValues(['latest', 'nonsense', 1, 'default'])->values());
        self::assertSame(['past', 'default', 'latest'], $states->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default))->values());
        self::assertSame(['latest'], $states->intersect(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default, Bridge\Revision\RevisionState::Latest))->values());
    }

    /**
     * A perspective follows the edges of its revision state, and of its language or every language.
     */
    public function testPerspective(): void
    {
        $past = Bridge\Revision\Perspective::of(Bridge\Revision\RevisionState::Past);
        self::assertTrue($past->filter()->edgeMatches(['past' => true, 'default' => false]));
        self::assertFalse($past->filter()->edgeMatches(['default' => true, 'latest' => true]), 'No past marker: not past');
        self::assertTrue(Bridge\Revision\Perspective::of()->filter()->edgeMatches(['default' => true]));
        self::assertEquals([Filter\Condition::eq('latest', true)], Bridge\Revision\Perspective::of(Bridge\Revision\RevisionState::Latest)->conditions());

        $french = Bridge\Revision\Perspective::of(langcode: 'fr')->filter();
        self::assertTrue($french->edgeMatches(['default' => true, 'langcode' => 'fr']));
        self::assertTrue($french->edgeMatches(['default' => true, 'langcode' => Bridge\Source\Edge\EdgeSet::LANGCODE_ALL]));
        self::assertFalse($french->edgeMatches(['default' => true, 'langcode' => 'en']));
    }

    /**
     * Entity settings always record the default revision, and record past revisions only when told to.
     */
    public function testEntitySettings(): void
    {
        self::assertSame(['revisions' => ['default', 'latest']], Bridge\Source\EntitySettings::of()->toArray());
        self::assertSame(['revisions' => ['default', 'latest']], Bridge\Source\EntitySettings::fromArray([])->toArray(), 'Missing: default and latest');
        self::assertSame(['revisions' => ['past', 'default', 'latest']], Bridge\Source\EntitySettings::of(Bridge\Revision\RevisionStates::all())->toArray());
        $settings = Bridge\Source\EntitySettings::fromArray(['revisions' => ['latest']]);
        self::assertSame(['revisions' => ['default', 'latest']], $settings->toArray());
        self::assertTrue($settings->records(Bridge\Revision\RevisionState::Default));
        self::assertFalse($settings->records(Bridge\Revision\RevisionState::Past));
        self::assertSame(['revisions' => ['default']], Bridge\Source\EntitySettings::fromArray(['revisions' => []])->toArray());
    }

    /**
     * An edge that is default and latest without forward is in one revision, so the set has default only.
     */
    public function testFromEdge(): void
    {
        $edge = static fn (array $props): Bridge\Source\Edge\ReferenceEdgeProps => Bridge\Source\Edge\ReferenceEdgeProps::of($props);

        self::assertSame(['default'], Bridge\Revision\RevisionStates::fromEdge($edge(['default' => true, 'latest' => true]))->values(), 'One revision, both');
        self::assertSame(['default', 'latest'], Bridge\Revision\RevisionStates::fromEdge($edge(['default' => true, 'latest' => true, 'forward' => true]))->values(), 'The default and a draft');
        self::assertSame(['latest'], Bridge\Revision\RevisionStates::fromEdge($edge(['default' => false, 'latest' => true, 'forward' => true]))->values(), 'Only a draft');
        self::assertSame(['past', 'default'], Bridge\Revision\RevisionStates::fromEdge($edge(['past' => true, 'default' => true, 'latest' => true]))->values());
        self::assertTrue(Bridge\Revision\RevisionStates::fromEdge($edge(['default' => false, 'latest' => false]))->isEmpty(), 'A disabled reference');
        self::assertSame(['default'], Bridge\Revision\RevisionStates::fromEdge($edge(['relation' => 'link']))->values(), 'Not of a revision');
    }

    /**
     * The edge alternatives match the edges that fromEdge() reads in one of the states.
     */
    public function testEdgeAlternatives(): void
    {
        self::assertSame([[]], Bridge\Revision\RevisionStates::all()->edgeAlternatives(), 'Every state: every edge');
        self::assertSame([], Bridge\Revision\RevisionStates::none()->edgeAlternatives());
        self::assertEquals(
            [[Filter\Condition::ne('default', false)], [Filter\Condition::eq('forward', true)]],
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default, Bridge\Revision\RevisionState::Latest)->edgeAlternatives(),
        );

        $edges = [
            'one revision, default and latest' => ['default' => true, 'latest' => true],
            'the default revision and a draft' => ['default' => true, 'latest' => true, 'forward' => true],
            'only a draft' => ['default' => false, 'latest' => true, 'forward' => true],
            'removed by a draft' => ['default' => true, 'latest' => false],
            'only a past revision' => ['past' => true, 'default' => false, 'latest' => false],
            'a past and the default revision' => ['past' => true, 'default' => true, 'latest' => true],
            'a past revision and a draft' => ['past' => true, 'default' => false, 'latest' => true, 'forward' => true],
            'a disabled reference' => ['default' => false, 'latest' => false],
            'not of a revision' => ['relation' => 'file-usage'],
        ];
        $sets = [
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Latest),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Default),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default, Bridge\Revision\RevisionState::Latest),
            Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Latest),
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
        self::assertSame(6, Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default, Bridge\Revision\RevisionState::Latest)->bits());
        self::assertSame(['past', 'latest'], Bridge\Revision\RevisionStates::fromBits(5)->values());
        self::assertSame(['default'], Bridge\Revision\RevisionStates::fromBits(2 | 8)->values(), 'Other bits skipped');
    }
}

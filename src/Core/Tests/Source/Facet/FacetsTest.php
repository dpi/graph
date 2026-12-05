<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\Facet;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use PHPUnit\Framework\TestCase;

final class FacetsTest extends TestCase
{
    public function testWith(): void
    {
        $review = self::facet(['type' => 'post', 'category' => 'review'], 'Review');
        $facets = (new Source\Facet\Facets(self::facet(['type' => 'file'], 'File')))->with(self::facet(['type' => 'post'], 'Post'), new Source\Facet\Facets($review));

        self::assertSame(['File', 'Post', 'Review'], self::labels($facets));
        self::assertCount(3, $facets);
        self::assertSame($review, $facets->last());
        self::assertTrue((new Source\Facet\Facets())->isEmpty());
        self::assertNull((new Source\Facet\Facets())->first());
    }

    public function testOf(): void
    {
        $review = self::facet(['type' => 'post', 'category' => 'review'], 'Review');
        $facets = Source\Facet\Facets::of(self::facet(['type' => 'file'], 'File'), new Source\Facet\Facets($review), self::facet(['type' => 'post'], 'Post'));

        self::assertSame(['File', 'Review', 'Post'], self::labels($facets));
        self::assertTrue(Source\Facet\Facets::of()->isEmpty());
    }

    public function testMerge(): void
    {
        $facets = new Source\Facet\Facets(
            self::facet(['type' => 'url'], 'Site URL', self::facet(['type' => 'url', 'host' => 'https://a.example'], 'a')),
            self::facet(['type' => 'front'], 'Front page'),
            self::facet(['type' => 'url'], 'Another label', self::facet(['type' => 'url', 'host' => 'https://a.example'], 'a'), self::facet(['type' => 'url', 'host' => 'https://b.example'], 'b')),
        );
        $merged = $facets->merged();

        // The first facet label, in the first suggested order, with the child
        // facets of both, each once.
        self::assertSame(['Site URL', 'Front page'], self::labels($merged));
        self::assertSame(['a', 'b'], self::labels($merged->first()->children ?? new Source\Facet\Facets()));
    }

    public function testSort(): void
    {
        $facets = new Source\Facet\Facets(self::facet(['type' => 'b'], 'remote'), self::facet(['type' => 'a'], 'Content'), self::facet(['type' => 'c'], 'File 10'), self::facet(['type' => 'd'], 'File 9'));

        self::assertSame(['Content', 'File 9', 'File 10', 'remote'], self::labels($facets->sorted()));
    }

    public function testTrail(): void
    {
        $facets = self::content();

        self::assertSame(['Post', 'News'], self::labels($facets->trail(['type' => 'post', 'category' => 'news', 'id' => 1])));
        self::assertSame(['Post'], self::labels($facets->trail(['type' => 'post', 'category' => 'event'])));
        self::assertTrue($facets->trail(['type' => 'user'])->isEmpty());
    }

    public function testPropsObject(): void
    {
        $facets = self::content();
        $props = Props\NodeProps::of(['type' => 'post', 'category' => 'news']);

        self::assertSame(['Post', 'News'], self::labels($facets->trail($props)));
        self::assertSame('Post', $facets->matching($props)?->label());
    }

    public function testFind(): void
    {
        $facets = self::content();

        self::assertSame(['Post', 'News'], self::labels($facets->find(Filter\Selector::ofProps(['category' => 'news', 'type' => 'post']))));
        self::assertSame(['Post'], self::labels($facets->find(Filter\Selector::ofProps(['type' => 'post']))));
        // A selector narrower than every facet matches no facet.
        self::assertTrue($facets->find(Filter\Selector::ofProps(['type' => 'post', 'category' => 'news', 'id' => 1]))->isEmpty());
    }

    private static function content(): Source\Facet\Facets
    {
        return new Source\Facet\Facets(
            self::facet(['type' => 'file'], 'File'),
            self::facet(['type' => 'post'], 'Post', self::facet(['type' => 'post', 'category' => 'review'], 'Review'), self::facet(['type' => 'post', 'category' => 'news'], 'News')),
        );
    }

    /**
     * @param array<string, string> $props
     */
    private static function facet(array $props, string $label, Source\Facet\Facet ...$children): Source\Facet\Facet
    {
        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps($props),
            label: $label,
            children: new Source\Facet\Facets(...$children),
        );
    }

    /**
     * @return list<string>
     */
    private static function labels(Source\Facet\Facets $facets): array
    {
        return array_map(static fn (Source\Facet\Facet $facet): string => $facet->label(), $facets->toArray());
    }
}

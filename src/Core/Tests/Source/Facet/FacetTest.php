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
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source\Facet\Facet::class)]
final class FacetTest extends TestCase
{
    public function testLabels(): void
    {
        $selector = Filter\Selector::ofProps(['type' => 'file']);

        self::assertSame('File', (new Source\Facet\Facet($selector, 'File'))->label());
        self::assertSame('File', (new Source\Facet\Facet($selector, 'File'))->pluralLabel(), 'Falls back to the label');
        self::assertSame('Files', (new Source\Facet\Facet($selector, 'File', 'Files'))->pluralLabel());
    }
}

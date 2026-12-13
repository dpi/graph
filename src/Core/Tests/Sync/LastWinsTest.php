<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Sync;

use Dpi\Graph\Props;
use Dpi\Graph\Sync;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Sync\LastWins::class)]
final class LastWinsTest extends TestCase
{
    /**
     * Later properties replace earlier properties of the same name.
     */
    public function testMerge(): void
    {
        $merge = new Sync\LastWins();

        self::assertSame(['a' => 1, 'b' => 3, 'c' => 4], $merge->node(Props\NodeProps::of(['a' => 1, 'b' => 2]), Props\NodeProps::of(['b' => 3, 'c' => 4]))->toArray());
        self::assertSame(['km' => 2], $merge->edge(Props\EdgeProps::of(['km' => 1]), Props\EdgeProps::of(['km' => 2]))->toArray());
    }
}

<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Props;

use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Safe\json_encode;

#[CoversClass(Props\Props::class)]
#[CoversClass(Props\NodeProps::class)]
#[CoversClass(Props\EdgeProps::class)]
#[CoversClass(Source\FileSystem\FileNodeProps::class)]
#[CoversTrait(Props\PropsTrait::class)]
final class PropsTest extends TestCase
{
    public function testOf(): void
    {
        $props = Props\Props::of(['a' => 1]);

        self::assertSame($props, Props\Props::of($props));
        self::assertSame(['a' => 1], Props\Props::of(['a' => 1])->toArray());

        $this->expectException(\InvalidArgumentException::class);
        Props\Props::of(['a' => null]);
    }

    public function testTypedRead(): void
    {
        $props = Props\Props::of(['name' => 'London', 'size' => 7, 'open' => false, 'tags' => ['a']]);

        self::assertSame('London', $props->string('name'));
        self::assertSame(7, $props->int('size'));
        self::assertFalse($props->bool('open'));

        self::assertNull($props->string('size'), 'An int is not a string');
        self::assertNull($props->int('name'));
        self::assertNull($props->bool('size'));
        self::assertNull($props->string('tags'));
        self::assertNull($props->string('missing'));
    }

    public function testEqualsKeyOrder(): void
    {
        $props = Props\Props::of(['a' => 1, 'b' => [1, 2]]);
        $reordered = Props\Props::of(['b' => [1, 2], 'a' => 1]);

        self::assertTrue($props->equals($reordered));
        self::assertSame($props->hash(), $reordered->hash());

        foreach ([['a' => 1], ['a' => 1, 'b' => [2, 1]], ['a' => '1', 'b' => [1, 2]], ['a' => 1, 'b' => [1, 2], 'c' => true]] as $other) {
            self::assertFalse($props->equals(Props\Props::of($other)), json_encode($other));
            self::assertNotSame($props->hash(), Props\Props::of($other)->hash());
        }
    }

    /**
     * @return iterable<string, array{0: \Closure(): mixed}>
     */
    public static function invalidProps(): iterable
    {
        yield 'a list' => [static fn () => Props\Props::of([1, 2])];
        yield 'a key that is no name' => [static fn () => Props\Props::of(['a b' => 1])];
        yield 'a nested value' => [static fn () => Props\Props::of(['a' => ['b' => 1]])];
        yield 'a list of mixed types' => [static fn () => Props\Props::of(['a' => [1, 'x']])];
        yield 'null' => [static fn () => Props\Props::of(['a' => null])];
        yield 'a node\'s qualified id' => [static fn () => Props\NodeProps::of(['_qualifiedId' => 'id:A'])];
        yield 'an edge\'s from' => [static fn () => Props\EdgeProps::of(['from' => 'A'])];
        yield 'an edge\'s to, added' => [static fn () => Props\EdgeProps::of()->with(['to' => 'B'])];
        yield 'an edge\'s from, as of()' => [static fn () => Props\EdgeProps::of(Props\Props::of(['from' => 'A']))];
        yield 'a key the caller reserves' => [static fn () => Props\Props::of(['id' => 'x'])->assertNotReserved('id')];
        yield 'a key that is no name, checked alone' => [static fn () => Props\Props::assertKey('a-b')];
    }

    /**
     * @param \Closure(): mixed $make
     */
    #[DataProvider('invalidProps')]
    public function testInvalidProps(\Closure $make): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $make();
    }

    public function testConstructor(): void
    {
        foreach ([Props\Props::class, Props\NodeProps::class, Props\EdgeProps::class, Source\FileSystem\FileNodeProps::class] as $class) {
            self::assertTrue((new \ReflectionMethod($class, '__construct'))->isPrivate(), $class);
        }
        self::assertSame([], Props\NodeProps::of()->toArray());
    }

    public function testReservedKeys(): void
    {
        self::assertSame(['from' => 'A', 'to' => 'B'], Props\NodeProps::of(['from' => 'A', 'to' => 'B'])->toArray());
        self::assertSame(['_qualifiedId' => 'x', 'id' => 'y'], Props\EdgeProps::of(['_qualifiedId' => 'x', 'id' => 'y'])->toArray());
        self::assertSame(['from' => 'A'], Props\Props::of(['from' => 'A'])->toArray());
    }

    public function testWithWithoutClass(): void
    {
        $edge = Props\EdgeProps::of(['a' => 1]);

        self::assertInstanceOf(Props\EdgeProps::class, $edge->with(['b' => 2]));
        self::assertInstanceOf(Props\EdgeProps::class, $edge->without('a'));
        self::assertSame($edge, Props\EdgeProps::of($edge));
        self::assertInstanceOf(Props\NodeProps::class, Props\NodeProps::of($edge));
        self::assertSame(['a' => 1, 'b' => 2], $edge->with(Props\Props::of(['b' => 2]))->toArray());
    }

    public function testEqualsClass(): void
    {
        $node = Props\NodeProps::of(['a' => 1]);
        $file = Source\FileSystem\FileNodeProps::of(['a' => 1]);

        self::assertTrue($node->equals($file));
        self::assertTrue($file->equals(Props\Props::of(['a' => 1])));
        self::assertSame($node->hash(), $file->hash());
    }

    public function testNumbersListsWeights(): void
    {
        $props = Props\EdgeProps::of(['km' => 2.5, 'stops' => 3, 'loss' => -1, 'name' => '7', 'tags' => ['a', 'b'], 'ids' => [1, 2], 'none' => []]);

        self::assertSame(2.5, $props->number('km'));
        self::assertSame(3, $props->number('stops'));
        self::assertNull($props->number('name'), 'A numeric string is not a number');
        self::assertSame(['a', 'b'], $props->strings('tags'));
        self::assertSame([], $props->strings('none'));
        self::assertNull($props->strings('ids'));
        self::assertNull($props->strings('name'));

        self::assertSame(2.5, $props->weight('km'));
        self::assertSame(3, $props->weight('stops'));
        self::assertNull($props->weight('loss'), 'A negative weight is no weight');
        self::assertNull($props->weight('name'));
        self::assertNull($props->weight('missing'));
    }

    public function testOrigins(): void
    {
        $props = Props\NodeProps::of(['a' => 1]);
        self::assertNull($props->origins());
        self::assertFalse($props->hasOrigin(Id\NodeId::of('X')));

        $derived = $props->withOrigins([Id\NodeId::of('Y'), 'X', Id\NodeId::of('Y')]);
        self::assertSame(['a' => 1, 'origins' => ['X', 'Y']], $derived->toArray());
        self::assertSame([Id\NodeId::of('X'), Id\NodeId::of('Y')], $derived->origins());
        self::assertTrue($derived->hasOrigin(Id\NodeId::of('X')));
        self::assertTrue(Props\EdgeProps::of()->withOrigins(['Z'])->hasOrigin(Id\NodeId::of('Z')));
    }

    public function testFileNodeProps(): void
    {
        $uri = new Source\FileSystem\FileUri('uploads', '2026/hero.jpg');

        $linked = Source\FileSystem\FileNodeProps::forFile('local', $uri);
        self::assertSame(['fileSystem' => 'local', 'scheme' => 'uploads', 'path' => '2026/hero.jpg', 'uri' => 'uploads://2026/hero.jpg', 'directory' => '2026'], $linked->toArray());
        self::assertSame('uploads://2026/hero.jpg', (string) $linked->uri);
        self::assertNull($linked->present, 'Only a file system makes a file present');
        self::assertNull($linked->size);
        self::assertSame('2026', $linked->directory);
        self::assertSame('', Source\FileSystem\FileNodeProps::forFile('local', new Source\FileSystem\FileUri('uploads', 'hero.jpg'))->directory, 'A file at the root of its scheme');

        $found = Source\FileSystem\FileNodeProps::forFile('local', $uri, new Source\FileSystem\FileInfo($uri, 12, 1_700_000_000));
        self::assertTrue($found->present);
        self::assertSame(12, $found->size);
        self::assertSame(1_700_000_000, $found->modified);

        self::assertNull(Source\FileSystem\FileNodeProps::of(['scheme' => 'uploads'])->uri, 'No path, no uri');
    }
}

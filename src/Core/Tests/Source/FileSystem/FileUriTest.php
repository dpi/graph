<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\FileSystem;

use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source\FileSystem\FileUri::class)]
final class FileUriTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function paths(): iterable
    {
        yield 'plain' => ['2026/hero.jpg', '2026/hero.jpg'];
        yield 'slashes' => ['/2026//hero.jpg/', '2026/hero.jpg'];
        yield 'backslashes' => ['2026\hero.jpg', '2026/hero.jpg'];
        yield 'dot segments' => ['./2026/./hero.jpg', '2026/hero.jpg'];
    }

    #[DataProvider('paths')]
    public function testNormalise(string $path, string $normalised): void
    {
        self::assertSame($normalised, Source\FileSystem\FileUri::normalise($path));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function invalidPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'only slashes and dots' => ['/./'];
        yield 'climbing out' => ['2026/../../settings.php'];
        yield 'climbing out with backslashes' => ['..\settings.php'];
        yield 'a NUL byte' => ["hero.jpg\0.php"];
    }

    #[DataProvider('invalidPaths')]
    public function testNormaliseInvalid(string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Source\FileSystem\FileUri::normalise($path);
    }

    public function testParse(): void
    {
        $uri = Source\FileSystem\FileUri::parse('uploads://2026//hero.jpg');

        self::assertSame('uploads', $uri->scheme);
        self::assertSame('2026/hero.jpg', $uri->path);
        self::assertSame('2026', $uri->directory());
        self::assertSame('uploads://2026/hero.jpg', (string) $uri);
    }

    public function testParseNoScheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Source\FileSystem\FileUri::parse('2026/hero.jpg');
    }

    public function testInvalidScheme(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Source\FileSystem\FileUri('1uploads', 'hero.jpg');
    }

    public function testDirectoryAtRoot(): void
    {
        self::assertSame('', (new Source\FileSystem\FileUri('uploads', 'hero.jpg'))->directory());
    }
}

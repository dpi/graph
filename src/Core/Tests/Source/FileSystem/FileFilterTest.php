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
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FileFilterTest extends TestCase
{
    public function testNoPatterns(): void
    {
        $filter = new Source\FileSystem\FileFilter();

        self::assertTrue($filter->includes('hero.jpg'));
        self::assertTrue($filter->includes('2026/10/report.pdf'));
        self::assertTrue($filter->enters('2026'));
        self::assertSame([], iterator_to_array($filter));
    }

    /**
     * @return iterable<string, array{0: Source\FileSystem\FileFilter, 1: string, 2: bool}>
     */
    public static function files(): iterable
    {
        $exclude = new Source\FileSystem\FileFilter(exclude: ['cache', '.htaccess']);
        yield 'an excluded file' => [$exclude, '.htaccess', false];
        yield 'in an excluded directory' => [$exclude, 'cache/thumbnail/hero.jpg', false];
        yield 'a name an excluded directory starts' => [$exclude, 'cached.pdf', true];
        yield 'an excluded name deeper down' => [$exclude, '2026/cache/hero.jpg', true];
        yield 'in an excluded directory that is a number' => [new Source\FileSystem\FileFilter(exclude: ['2026']), '2026/10/hero.jpg', false];

        $include = new Source\FileSystem\FileFilter(include: ['documents']);
        yield 'in an included directory' => [$include, 'documents/report.pdf', true];
        yield 'outside the included directories' => [$include, 'hero.jpg', false];

        $both = new Source\FileSystem\FileFilter(include: ['documents'], exclude: ['documents/drafts']);
        yield 'excluded inside an included directory' => [$both, 'documents/drafts/report.pdf', false];
        $nested = new Source\FileSystem\FileFilter(exclude: ['documents'], include: ['documents/uploads']);
        yield 'a path included inside an excluded directory' => [$nested, 'documents/uploads/report.pdf', true];
        yield 'beside the included directory' => [$nested, 'documents/report.pdf', false];
        yield 'in both lists' => [new Source\FileSystem\FileFilter(include: ['hero.jpg'], exclude: ['hero.jpg']), 'hero.jpg', false];

        $globs = new Source\FileSystem\FileFilter(exclude: ['*.php', '*.css.gz', '*/cache', 'tmp-?', 'build/[ab]*']);
        yield 'a suffix at the root' => [$globs, 'index.php', false];
        yield 'a suffix deeper down' => [$globs, 'a/b/index.php', false];
        yield 'a suffix of two dots' => [$globs, 'css/css_abc.css.gz', false];
        yield 'the last part of a suffix' => [$globs, 'archive.gz', true];
        yield 'a suffix in another case' => [$globs, 'INDEX.PHP', true];
        yield 'a directory below the root' => [$globs, '2026/cache/hero.jpg', false];
        yield 'not the directory at the root' => [$globs, 'cache/hero.jpg', true];
        yield 'one character' => [$globs, 'tmp-1/hero.jpg', false];
        yield 'two characters' => [$globs, 'tmp-12/hero.jpg', true];
        yield 'a class' => [$globs, 'build/app/hero.jpg', false];
        yield 'not in the class' => [$globs, 'build/zip/hero.jpg', true];

        $caseless = new Source\FileSystem\FileFilter(exclude: ['*.php', 'Cache'], caseSensitive: false);
        yield 'a suffix in any case' => [$caseless, 'INDEX.PHP', false];
        yield 'a path in any case' => [$caseless, 'cache/hero.jpg', false];

        $pdfs = new Source\FileSystem\FileFilter(include: ['*.pdf', 'documents/*.txt'], exclude: ['drafts', 'secret*.pdf']);
        yield 'a wildcard include' => [$pdfs, '2026/report.pdf', true];
        yield 'not a wildcard include' => [$pdfs, 'hero.jpg', false];
        yield 'a wildcard include in a directory' => [$pdfs, 'documents/a/notes.txt', true];
        yield 'a wildcard include in an excluded directory' => [$pdfs, 'drafts/report.pdf', false];
        yield 'excluded at the same level' => [$pdfs, 'secret-plans.pdf', false];

        $pathAndSuffix = new Source\FileSystem\FileFilter(include: ['documents'], exclude: ['*.php']);
        yield 'an excluded suffix in an included directory' => [$pathAndSuffix, 'documents/index.php', false];
        yield 'an included path of an excluded suffix' => [new Source\FileSystem\FileFilter(include: ['index.php'], exclude: ['*.php']), 'index.php', false];
    }

    #[DataProvider('files')]
    public function testIncludes(Source\FileSystem\FileFilter $filter, string $path, bool $included): void
    {
        self::assertSame($included, $filter->includes($path));
    }

    public function testEntersDirectory(): void
    {
        $filter = new Source\FileSystem\FileFilter(include: ['a/b/c'], exclude: ['x']);
        self::assertTrue($filter->enters('a'), 'An included path is inside');
        self::assertTrue($filter->enters('a/b/c/d'));
        self::assertFalse($filter->enters('a/z'));
        self::assertFalse($filter->enters('x'));

        self::assertTrue((new Source\FileSystem\FileFilter(exclude: ['x'], include: ['x/y']))->enters('x'), 'An included path inside an excluded directory');
        self::assertTrue((new Source\FileSystem\FileFilter(include: ['2026/10']))->enters('2026'), 'A directory that is a number');

        $globs = new Source\FileSystem\FileFilter(include: ['*.pdf'], exclude: ['drafts']);
        self::assertTrue($globs->enters('2026'), 'Any directory may hold a match of a wildcard include');
        self::assertFalse($globs->enters('drafts'), 'A wildcard include does not bring back an excluded directory');
    }

    public function testIterator(): void
    {
        $filter = new Source\FileSystem\FileFilter(include: ['/documents/', '*.pdf', '2026'], exclude: ['cache', '*.pdf']);

        self::assertSame([['documents', true], ['*.pdf', false], ['2026', true], ['cache', false]], self::pairs($filter));
    }

    public function testPatternTraversal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Source\FileSystem\FileFilter(exclude: ['../etc']);
    }

    public function testEmptyPattern(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Source\FileSystem\FileFilter(exclude: ['/']);
    }

    public function testLocalFileSystem(): void
    {
        vfsStream::setup('root', null, [
            'documents' => ['report.pdf' => 'r', 'drafts' => ['draft.pdf' => 'd'], 'index.php' => '<?php'],
            'hero.jpg' => 'h',
        ]);
        $fileSystem = new Source\FileSystem\LocalFileSystem('uploads', vfsStream::url('root'), new Source\FileSystem\FileIds('salt'), new Source\FileSystem\FileFilter(
            include: ['documents'],
            exclude: ['documents/drafts', '*.php'],
        ));

        $paths = [];
        foreach ($fileSystem->files() as $file) {
            $paths[] = $file->uri->path;
        }

        self::assertSame(['documents/report.pdf'], $paths);
    }

    /**
     * @return list<array{string, bool}>
     *   each pattern and whether the pattern includes, in filter order, with
     *   string keys
     */
    private static function pairs(Source\FileSystem\FileFilter $filter): array
    {
        $pairs = [];
        foreach ($filter as $pattern => $included) {
            $pairs[] = [$pattern, $included];
        }

        return $pairs;
    }
}

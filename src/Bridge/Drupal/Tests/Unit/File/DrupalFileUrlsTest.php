<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\File;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\File\DrupalFileUrls::class)]
final class DrupalFileUrlsTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string|null}>
     */
    public static function urls(): iterable
    {
        yield 'a path' => ['/sites/default/files/2026/hero.jpg', 'public://2026/hero.jpg'];
        yield 'a private path' => ['/system/files/contracts/signed.pdf', 'private://contracts/signed.pdf'];
        yield 'on the site' => ['https://example.com/sites/default/files/hero.jpg', 'public://hero.jpg'];
        yield 'on the site, another protocol' => ['http://EXAMPLE.com/sites/default/files/hero.jpg', 'public://hero.jpg'];
        yield 'protocol relative' => ['//example.com/sites/default/files/hero.jpg', 'public://hero.jpg'];
        yield 'query and fragment' => ['/sites/default/files/report.pdf?v=2#page=3', 'public://report.pdf'];
        yield 'encoded' => ['/sites/default/files/caf%C3%A9%20menu.pdf', 'public://café menu.pdf'];
        yield 'a stream uri' => ['public://2026/hero.jpg', 'public://2026/hero.jpg'];
        yield 'a derivative is its own file' => ['/sites/default/files/styles/thumbnail/public/hero.jpg?itok=abc', 'public://styles/thumbnail/public/hero.jpg'];

        yield 'another host' => ['https://elsewhere.com/sites/default/files/hero.jpg', null];
        yield 'another port' => ['https://example.com:8080/sites/default/files/hero.jpg', null];
        yield 'a page' => ['/node/12', null];
        yield 'relative' => ['sites/default/files/hero.jpg', null];
        yield 'a prefix alone' => ['/sites/default/files/', null];
        yield 'climbing out' => ['/sites/default/files/../settings.php', null];
        yield 'a scheme with no file system' => ['temporary://hero.jpg', null];
        yield 'mail' => ['mailto:someone@example.com', null];
        yield 'a fragment' => ['#top', null];
        yield 'nonsense' => ['http:///', null];

        // Cases from Drupal core security tests (UrlHelperTest,
        // FilterHtmlImageSecureTest, DownloadTest).
        yield 'a default port' => ['https://example.com:443/sites/default/files/hero.jpg', 'public://hero.jpg'];
        yield 'an encoded question mark' => ['/sites/default/files/what%3F.pdf', 'public://what?.pdf'];
        yield 'an encoded hash' => ['/sites/default/files/c%23.pdf', 'public://c#.pdf'];
        yield 'a backslash before the user' => ['http://www.example.ca\@example.com/sites/default/files/hero.jpg', null];
        yield 'backslashes as protocol relative' => ['\\\\elsewhere.com/sites/default/files/hero.jpg', null];
        yield 'a leading NUL byte' => ["\x00//elsewhere.com/sites/default/files/hero.jpg", null];
        yield 'a leading newline' => ["\n//elsewhere.com/sites/default/files/hero.jpg", null];
        yield 'another user host' => ['https://example.com@elsewhere.com/sites/default/files/hero.jpg', null];
        yield 'javascript' => ['javascript://example.com/sites/default/files/hero.jpg', null];
        yield 'ftp' => ['ftp://example.com/sites/default/files/hero.jpg', null];
        yield 'climbing out to a page' => ['/sites/default/files/../../../user/logout', null];
        yield 'climbing out, encoded' => ['/sites/default/files/%2e%2e/settings.php', null];
        yield 'climbing out, encoded slash' => ['/sites/default/files/..%2fsettings.php', null];
        yield 'climbing out of a stream uri' => ['public://../settings.php', null];
        yield 'a dot segment inside' => ['/sites/default/files/2026/../hero.jpg', 'public://hero.jpg'];
        yield 'an encoded NUL byte' => ['/sites/default/files/hero.jpg%00.php', null];
    }

    /**
     * Finds the file that a URL points to.
     */
    #[DataProvider('urls')]
    public function testFileOfUrl(string $url, ?string $uri): void
    {
        $urls = Bridge\File\DrupalFileUrls::fromUrls([
            'public' => 'https://example.com/sites/default/files/',
            'private' => 'https://example.com/system/files/',
        ]);

        self::assertSame($uri, null === ($found = $urls->uri($url)) ? null : (string) $found);
    }

    /**
     * The longer prefix wins.
     */
    public function testLongerPrefix(): void
    {
        $urls = Bridge\File\DrupalFileUrls::fromUrls([
            'public' => 'https://example.com/files',
            'private' => 'https://example.com/files/private',
        ]);

        self::assertSame('private://a.pdf', (string) $urls->uri('/files/private/a.pdf'));
        self::assertSame('public://a.pdf', (string) $urls->uri('/files/a.pdf'));
    }
}

<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Url;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Url\SiteUrls::class)]
#[CoversClass(Bridge\Url\SiteUrl::class)]
final class SiteUrlsTest extends TestCase
{
    private const BASES = ['https://Example.com:443', 'http://localhost/', 'http://localhost:8080/drupal/', 'https://example.com/'];

    private const EDGE_CASE_BASES = ['https://www.example.com/', 'http://intranet.example.test:8080/site/'];

    /**
     * The bases are written one way, each once.
     */
    public function testBases(): void
    {
        $urls = Bridge\Url\SiteUrls::fromUrls([...self::BASES, 'ftp://example.com/', 'not a url']);

        self::assertSame(['https://example.com/', 'http://localhost/', 'http://localhost:8080/drupal/'], $urls->bases());
    }

    /**
     * @return iterable<string, array{0: string, 1: string|null}>
     */
    public static function links(): iterable
    {
        yield 'root relative, on the first base' => ['/about-us', 'https://example.com/about-us'];
        yield 'absolute' => ['http://localhost/node/12', 'http://localhost/node/12'];
        yield 'another case and default port' => ['HTTP://LOCALHOST:80/node/12', 'http://localhost/node/12'];
        yield 'under a base path' => ['http://localhost:8080/drupal/node/12', 'http://localhost:8080/drupal/node/12'];
        yield 'protocol relative, on its host' => ['//localhost/about-us', 'http://localhost/about-us'];
        yield 'query, fragment and trailing slash dropped' => ['/about-us/?utm_source=x#team', 'https://example.com/about-us'];
        yield 'decoded, slashes collapsed' => ['/caf%C3%A9//menu', 'https://example.com/café/menu'];
        yield 'the root' => ['https://example.com', 'https://example.com/'];
        yield 'a base path alone' => ['http://localhost:8080/drupal', 'http://localhost:8080/drupal/'];

        yield 'another scheme of a base' => ['http://example.com/about-us', null];
        yield 'another site' => ['https://elsewhere.com/about-us', null];
        yield 'another port' => ['http://localhost:9000/about-us', null];
        yield 'outside a base path' => ['http://localhost:8080/elsewhere', null];
        yield 'relative' => ['about-us', null];
        yield 'mail' => ['mailto:someone@example.com', null];
        yield 'a fragment' => ['#top', null];
    }

    /**
     * The URL of an internal link.
     */
    #[DataProvider('links')]
    public function testInternalLink(string $link, ?string $url): void
    {
        self::assertSame($url, Bridge\Url\SiteUrls::fromUrls(self::BASES)->parse($link)?->url);
    }

    /**
     * A page has a URL on each base.
     */
    public function testEachBase(): void
    {
        $urls = Bridge\Url\SiteUrls::fromUrls(['https://example.com/', 'http://localhost:8080/drupal/']);

        self::assertEquals([
            new Bridge\Url\SiteUrl('https://example.com/', '*', 'https://example.com/node/12'),
            new Bridge\Url\SiteUrl('http://localhost:8080/drupal/', '*', 'http://localhost:8080/drupal/node/12'),
        ], $urls->urls('/node/12', 'en'));
    }

    /**
     * The URLs of a language have the language prefix.
     */
    public function testLanguagePrefix(): void
    {
        $urls = Bridge\Url\SiteUrls::fromUrls(['https://example.com/', 'http://localhost/'], ['en' => '', 'fr' => 'fr']);

        self::assertSame(['https://example.com/fr/a-propos', 'http://localhost/fr/a-propos'], array_map(static fn (Bridge\Url\SiteUrl $url): string => $url->url, $urls->urls('/a-propos', 'fr')));
        self::assertSame(['https://example.com/about'], array_map(static fn (Bridge\Url\SiteUrl $url): string => $url->url, array_slice($urls->urls('about', 'en'), 0, 1)));
        // A path in no language is at the prefix of every language.
        self::assertEquals([
            new Bridge\Url\SiteUrl('https://example.com/', 'en', 'https://example.com/old'),
            new Bridge\Url\SiteUrl('https://example.com/', 'fr', 'https://example.com/fr/old'),
        ], array_slice($urls->urls('/old', 'und'), 0, 2));
        self::assertSame('http://localhost/fr/node/12', $urls->on('http://localhost/', 'fr', '/node/12')->url);
    }

    /**
     * A URL is one node per base.
     */
    public function testNodePerBase(): void
    {
        $urls = Bridge\Url\SiteUrls::fromUrls(['https://example.com/', 'http://localhost/']);
        [$site, $local] = $urls->urls('/node/12');

        self::assertSame($urls->parse('/node/12')?->node()->id(), $site->node()->id());
        self::assertNotSame($site->node()->id(), $local->node()->id());
        self::assertSame(
            ['type' => 'url', 'kind' => Bridge\Node\EntityKind::Locator->value, 'bundle' => 'http://localhost/', 'base' => 'http://localhost/', 'url' => 'http://localhost/node/12'],
            $local->node()->props()->toArray(),
        );
        self::assertEquals($local->node(), Bridge\Node\UrlNode::fromStored($local->node()->id(), $local->node()->props()));
    }

    /**
     * Every path is written as the site writes the path (InboundPaths).
     *
     * A link path is in the language of the link prefix, or of no prefix. The
     * path of a page, an alias or a redirect is in the language of the URL.
     */
    public function testPathAsWritten(): void
    {
        $asked = [];
        $resolve = static function (string $path, string $langcode) use (&$asked): string {
            $asked[] = "{$langcode} {$path}";

            return strtolower($path);
        };
        $urls = Bridge\Url\SiteUrls::fromUrls(['https://example.com/', 'http://localhost/drupal/'], ['en' => '', 'fr' => 'fr'], $resolve);

        self::assertSame('https://example.com/about-us', $urls->parse('/About-Us/')?->url);
        self::assertSame('https://example.com/fr/a-propos', $urls->parse('https://example.com/fr/A-Propos')?->url);
        self::assertSame('http://localhost/drupal/node/12', $urls->parse('//LOCALHOST/drupal/Node/12')?->url);
        self::assertSame('https://example.com/', $urls->parse('/')?->url);

        self::assertSame(['https://example.com/fr/old'], array_map(static fn (Bridge\Url\SiteUrl $url): string => $url->url, $urls->first('/Old', 'fr')));
        self::assertSame('http://localhost/drupal/old', $urls->on('http://localhost/drupal/', 'en', 'Old/')->url);
        self::assertSame(['https://example.com/old', 'https://example.com/fr/old'], array_map(static fn (Bridge\Url\SiteUrl $url): string => $url->url, array_slice($urls->urls('/Old'), 0, 2)));
        self::assertSame(['en /About-Us', 'fr /A-Propos', 'en /Node/12', 'fr /Old', 'fr /Old', 'en /Old'], array_slice($asked, 0, 6), 'Each in its language');
    }

    /**
     * The edge cases that link checkers have met over the years.
     *
     * The link checkers are W3C Link Checker, LinkChecker, lychee,
     * html-proofer, muffet and broken-link-checker.
     *
     * Each case is pinned as handled now. Where the handling differs from a
     * browser or the URL standard, a `Gap:` comment says so. Only reserved
     * names are used: `example.com`, `.org`, `.net`, `.test`, `.example`,
     * 192.0.2.0/24 and 2001:db8::/32.
     *
     * @return iterable<string, array{0: string, 1: string|null}>
     */
    public static function edgeCases(): iterable
    {
        yield 'scheme and host in upper case' => ['HTTPS://WWW.EXAMPLE.COM/About', 'https://www.example.com/About'];
        yield 'protocol relative in upper case' => ['//WWW.EXAMPLE.COM/x', 'https://www.example.com/x'];
        yield 'an empty port' => ['https://www.example.com:/x', 'https://www.example.com/x'];
        yield 'user info' => ['https://user:secret@www.example.com/about', 'https://www.example.com/about'];
        yield 'whitespace around' => [' /about ', 'https://www.example.com/about'];
        yield 'query and fragment on the root' => ['https://www.example.com?page=2#top', 'https://www.example.com/'];
        yield 'percent encoding in either case' => ['/%c3%a9t%C3%A9', 'https://www.example.com/été'];
        yield 'an encoded unreserved character' => ['/%7Euser', 'https://www.example.com/~user'];
        yield 'an encoded space' => ['/about%20us', 'https://www.example.com/about us'];
        yield 'a plus in a path is a plus' => ['/about+us', 'https://www.example.com/about+us'];
        yield 'a bad escape left as it is' => ['/%zz', 'https://www.example.com/%zz'];
        yield 'paths keep their case' => ['/A/B', 'https://www.example.com/A/B'];
        yield 'index.html is a page of its own' => ['/index.html', 'https://www.example.com/index.html'];
        yield 'a base path without its slash' => ['http://intranet.example.test:8080/site', 'http://intranet.example.test:8080/site/'];
        // Gap: an encoded slash is a character of a segment, not a separator.
        // Once decoded, `/a%2Fb` and `/a/b` are the same.
        yield 'an encoded slash' => ['/a%2Fb', 'https://www.example.com/a/b'];
        // As a browser parses a link: dot segments are resolved, encoded or
        // not. A tab or newline is dropped. `\` is read as `/`, so `/\host` is
        // protocol relative, to another host.
        yield 'dot segments' => ['https://www.example.com/a/../b', 'https://www.example.com/b'];
        yield 'a dot segment' => ['/a/./b', 'https://www.example.com/a/b'];
        yield 'encoded dot segments' => ['/a/%2E%2E/b', 'https://www.example.com/b'];
        yield 'a newline inside' => ["/ab\nout", 'https://www.example.com/about'];
        yield 'a tab inside' => ["/ab\tout", 'https://www.example.com/about'];
        yield 'a backslash after the slash' => ['/\\evil.example', null];
        yield 'backslashes for slashes' => ['\\\\www.example.com\\about', 'https://www.example.com/about'];
        // On a page of the scheme, a link of the scheme without `//` is
        // relative to the page, so is a path of the site.
        yield 'one slash after the scheme' => ['https:/www.example.com/x', 'https://www.example.com/www.example.com/x'];
        yield 'no slashes after the scheme' => ['https:www.example.com/x', 'https://www.example.com/www.example.com/x'];

        yield 'a trailing dot on the host, fully qualified, is the same host' => ['https://www.example.com./about', 'https://www.example.com/about'];

        yield 'without www' => ['https://example.com/about', null];
        yield 'a base path is case sensitive' => ['http://intranet.example.test:8080/SITE/x', null];
        yield 'a base path is whole segments' => ['http://intranet.example.test:8080/siteother', null];
        yield 'an IP address that is no base' => ['http://[2001:db8::1]/x', null];
        yield 'a query alone' => ['?page=2', null];
    }

    /**
     * The page of an internal link.
     */
    #[DataProvider('edgeCases')]
    public function testEdgeCase(string $link, ?string $url): void
    {
        self::assertSame($url, Bridge\Url\SiteUrls::fromUrls(self::EDGE_CASE_BASES)->parse($link)?->url);
    }
}

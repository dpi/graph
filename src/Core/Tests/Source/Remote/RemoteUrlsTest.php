<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\Remote;

use ClearUrls;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every YouTube and Vimeo URL form gives the video and one canonical URL.
 *
 * Any other page gives the page URL in one standard form.
 */
final class RemoteUrlsTest extends TestCase
{
    private const YOUTUBE = ['youtube', 'dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'];

    private const VIMEO = ['vimeo', '76979871', 'https://vimeo.com/76979871'];

    private const VIMEO_UNLISTED = ['vimeo', '76979871:8272103f6e', 'https://vimeo.com/76979871/8272103f6e'];

    /**
     * @return iterable<string, array{0: string, 1: array{0: string, 1: string, 2: string}}>
     */
    public static function videos(): iterable
    {
        yield 'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtube without www' => ['https://youtube.com/watch?v=dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtube http, upper case host' => ['http://WWW.YouTube.com/watch?v=dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtube mobile, time, share id' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ&t=42s&si=abc', self::YOUTUBE];
        yield 'youtube in a playlist, v later' => ['https://www.youtube.com/watch?list=PL123&index=2&v=dQw4w9WgXcQ&pp=x', self::YOUTUBE];
        yield 'youtube music' => ['https://music.youtube.com/watch?v=dQw4w9WgXcQ&feature=share', self::YOUTUBE];
        yield 'youtu.be' => ['https://youtu.be/dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtu.be with share id and fragment' => ['https://youtu.be/dQw4w9WgXcQ?si=xyz#t=10', self::YOUTUBE];
        yield 'youtube embed' => ['https://www.youtube.com/embed/dQw4w9WgXcQ?autoplay=1', self::YOUTUBE];
        yield 'youtube embed, no scheme' => ['//www.youtube.com/embed/dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtube no cookie' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtube shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ?feature=share', self::YOUTUBE];
        yield 'youtube live' => ['https://www.youtube.com/live/dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtube v' => ['https://www.youtube.com/v/dQw4w9WgXcQ', self::YOUTUBE];
        yield 'youtube trailing slash' => ['https://www.youtube.com/embed/dQw4w9WgXcQ/', self::YOUTUBE];
        yield 'vimeo' => ['https://vimeo.com/76979871', self::VIMEO];
        yield 'vimeo www, query, fragment' => ['https://www.vimeo.com/76979871?share=copy#t=30s', self::VIMEO];
        yield 'vimeo player' => ['https://player.vimeo.com/video/76979871?badge=0&autopause=0', self::VIMEO];
        yield 'vimeo channel' => ['https://vimeo.com/channels/staffpicks/76979871', self::VIMEO];
        yield 'vimeo group' => ['https://vimeo.com/groups/shortfilms/videos/76979871', self::VIMEO];
        yield 'vimeo album' => ['https://vimeo.com/album/2222222/video/76979871', self::VIMEO];
        yield 'vimeo showcase' => ['https://vimeo.com/showcase/2222222/video/76979871', self::VIMEO];
        yield 'vimeo unlisted' => ['https://vimeo.com/76979871/8272103f6e', self::VIMEO_UNLISTED];
        yield 'vimeo unlisted in the player' => ['https://player.vimeo.com/video/76979871?h=8272103f6e&badge=0', self::VIMEO_UNLISTED];
    }

    /**
     * @param array{0: string, 1: string, 2: string} $expected
     *   provider, id, canonical URL
     */
    #[DataProvider('videos')]
    public function testVideo(string $url, array $expected): void
    {
        $resource = (new Source\Remote\RemoteUrls())->providerResource($url);

        self::assertNotNull($resource);
        self::assertSame($expected, [$resource->provider, $resource->id, $resource->url]);
        self::assertEquals($resource, (new Source\Remote\RemoteUrls())->resource($url));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function notVideos(): iterable
    {
        yield 'youtube channel' => ['https://www.youtube.com/@RickAstleyYT'];
        yield 'youtube channel by id' => ['https://www.youtube.com/channel/UCuAXFkgsw1L7xaCfnd5JJOw'];
        yield 'youtube playlist' => ['https://www.youtube.com/playlist?list=PL123'];
        yield 'youtube watch without a video' => ['https://www.youtube.com/watch?list=PL123'];
        yield 'youtube id too short' => ['https://youtu.be/dQw4w9WgXc'];
        yield 'youtube id with a bad character' => ['https://youtu.be/dQw4w9WgXc!'];
        yield 'youtube on another host' => ['https://notyoutube.com/watch?v=dQw4w9WgXcQ'];
        yield 'youtube subdomain' => ['https://evil.youtube.com.example.org/watch?v=dQw4w9WgXcQ'];
        yield 'vimeo profile' => ['https://vimeo.com/user12345'];
        yield 'vimeo channel' => ['https://vimeo.com/channels/staffpicks'];
        yield 'vimeo showcase' => ['https://vimeo.com/showcase/2222222'];
        yield 'vimeo home' => ['https://vimeo.com/'];
        yield 'another site' => ['https://example.com/watch?v=dQw4w9WgXcQ'];
        yield 'not http' => ['ftp://youtu.be/dQw4w9WgXcQ'];
        yield 'a path' => ['/node/1'];
        yield 'no URL' => ['youtube'];
    }

    #[DataProvider('notVideos')]
    public function testNotVideo(string $url): void
    {
        self::assertNull((new Source\Remote\RemoteUrls())->providerResource($url));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function pages(): iterable
    {
        yield 'as written' => ['https://example.com/a/b', 'https://example.com/a/b'];
        yield 'http, www, upper case host, trailing slash' => ['http://WWW.Example.com/a/b/', 'https://www.example.com/a/b'];
        yield 'home' => ['https://www.example.com', 'https://www.example.com/'];
        yield 'default port, fragment' => ['https://example.com:443/a#top', 'https://example.com/a'];
        yield 'another port' => ['https://example.com:8443/a', 'https://example.com:8443/a'];
        yield 'tracking dropped, the rest sorted' => ['https://example.com/a?utm_source=x&b=2&fbclid=y&a=1&utm_medium=z&gclid=q', 'https://example.com/a?a=1&b=2'];
        yield 'parameters kept as written' => ['https://example.com/search?q=a%20b&lang=en', 'https://example.com/search?lang=en&q=a%20b'];
        yield 'no scheme' => ['//example.com/a', 'https://example.com/a'];
    }

    #[DataProvider('pages')]
    public function testPage(string $url, string $canonical): void
    {
        $resource = self::urls()->resource($url);

        self::assertNotNull($resource);
        self::assertSame('web', $resource->provider);
        self::assertSame($canonical, $resource->url);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $resource->id);
        self::assertNull(self::urls()->providerResource($url), 'No provider knows it');
    }

    public function testId(): void
    {
        $urls = self::urls();

        self::assertSame($urls->resource('https://www.example.com/a?b=1&utm_source=x')?->id, $urls->resource('http://WWW.example.com/a/?b=1')?->id);
        self::assertNotSame($urls->resource('https://example.com/a')?->id, $urls->resource('https://www.example.com/a')?->id, 'www. is another host');
        self::assertNotSame($urls->resource('https://example.com/a')?->id, $urls->resource('https://example.com/b')?->id);
        self::assertNull($urls->resource('/node/1'));
    }

    public function testNode(): void
    {
        $urls = new Source\Remote\RemoteUrls();
        $node = Source\Remote\RemoteNode::of($urls->providerResource('https://youtu.be/dQw4w9WgXcQ?si=abc') ?? self::fail('A video'));

        self::assertSame('remote:youtube:dQw4w9WgXcQ', $node->id()->value);
        self::assertSame($node->id(), Source\Remote\RemoteNode::of($urls->providerResource('https://m.youtube.com/watch?v=dQw4w9WgXcQ') ?? self::fail('A video'))->id());
        self::assertSame(['resourceType' => Source\Remote\RemoteNode::RESOURCE_TYPE, 'provider' => 'youtube', 'resourceId' => 'dQw4w9WgXcQ', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'normalised' => true], $node->props()->toArray());
        self::assertSame('remote:vimeo:76979871:8272103f6e', Source\Remote\RemoteNode::of($urls->providerResource('https://vimeo.com/76979871/8272103f6e') ?? self::fail('A video'))->id()->value);
    }

    public function testNodeFromProps(): void
    {
        $node = Source\Remote\RemoteNode::of(new Source\Remote\RemoteResource('vimeo', '76979871', 'https://vimeo.com/76979871'));

        $stored = Source\Remote\RemoteNode::fromStored($node->id(), $node->props());

        self::assertEquals($node, $stored);
        self::assertTrue(Source\Remote\RemoteNode::applies(Id\NodeId::of('remote:web:0123'), Props\NodeProps::of()));
        self::assertFalse(Source\Remote\RemoteNode::applies(Id\NodeId::of('file:local:uploads:0123'), Props\NodeProps::of()));
    }

    public function testStoredNodeProps(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Source\Remote\RemoteNode::fromStored(Id\NodeId::of('remote:youtube:dQw4w9WgXcQ'), Props\NodeProps::of(['provider' => 'youtube', 'resourceId' => 'other', 'url' => 'https://example.com']));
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
        yield 'scheme in upper case' => ['HTTP://example.org/x', 'https://example.org/x'];
        yield 'host in upper case, path keeps its case' => ['https://EXAMPLE.ORG/Path', 'https://example.org/Path'];
        yield 'a trailing dot on the host' => ['https://example.org./x', 'https://example.org/x'];
        yield 'user info' => ['https://user:secret@example.org/x', 'https://example.org/x'];
        yield 'www is kept' => ['https://www.example.org/x', 'https://www.example.org/x'];
        yield 'www twice is kept' => ['https://www.www.example.org/x', 'https://www.www.example.org/x'];
        yield 'another subdomain is kept' => ['https://www2.example.org/x', 'https://www2.example.org/x'];
        yield 'an IPv4 address' => ['https://192.0.2.10/x', 'https://192.0.2.10/x'];
        yield 'an IPv6 address and port' => ['https://[2001:db8::1]:8443/x', 'https://[2001:db8::1]:8443/x'];
        yield 'an empty query' => ['https://example.org/x?', 'https://example.org/x'];
        yield 'an empty pair' => ['https://example.org/x?&', 'https://example.org/x'];
        yield 'repeated keys keep their order' => ['https://example.org/x?b=1&a=2&b=0', 'https://example.org/x?a=2&b=1&b=0'];
        yield 'a plus in a query is as written' => ['https://example.org/x?q=a+b', 'https://example.org/x?q=a+b'];
        yield 'tracking keys in upper case' => ['https://example.org/x?UTM_SOURCE=y&b=1', 'https://example.org/x?b=1'];
        yield 'an encoded tracking key' => ['https://example.org/x?%75tm_source=y&b=1', 'https://example.org/x?b=1'];
        yield 'other keys are not tracking' => ['https://example.org/x?ref=feed&sessionid=1', 'https://example.org/x?ref=feed&sessionid=1'];
        yield 'tracking keys of one site' => ['https://www.instagram.com/p/abc/?igshid=1&hl=en', 'https://www.instagram.com/p/abc?hl=en'];
        yield 'the same keys on another site' => ['https://example.org/p/abc/?igshid=1&hl=en', 'https://example.org/p/abc?hl=en&igshid=1'];
        yield 'referral keys of one site are kept' => ['https://www.amazon.com/dp/B000000000?tag=shop-20&qid=1', 'https://www.amazon.com/dp/B000000000?tag=shop-20'];
        yield 'a site excepted from the rules of every site' => ['https://gitlab.com/a/b?utm_source=x&utm_source2=y&gbraid=z', 'https://gitlab.com/a/b?gbraid=z&utm_source=x&utm_source2=y'];
        yield 'click ids of every site' => ['https://example.org/x?gbraid=1&wbraid=2&msclkid=3&mc_eid=4&_ga=5&b=1', 'https://example.org/x?b=1'];
        // Gap: the cleaner does not read a URL with a host that is not ASCII.
        yield 'tracking keys on an internationalised host' => ['https://bücher.example/a?utm_source=1&b=2', 'https://bücher.example/a?b=2&utm_source=1'];
        // Gap: a redirector is not followed to the URL in the query, and keeps
        // every parameter.
        yield 'a redirector' => ['https://www.google.com/url?q=https://example.org/&ved=abc', 'https://www.google.com/url?q=https://example.org/&ved=abc'];
        yield 'percent encoding, upper case' => ['https://example.org/caf%c3%a9', 'https://example.org/caf%C3%A9'];
        yield 'unicode, encoded' => ['https://example.org/café', 'https://example.org/caf%C3%A9'];
        yield 'a space, encoded' => ['https://example.org/a b', 'https://example.org/a%20b'];
        yield 'an unreserved character, decoded' => ['https://example.org/%7Euser', 'https://example.org/~user'];
        yield 'a plus in a path, encoded' => ['https://example.org/a+b', 'https://example.org/a%2Bb'];
        yield 'an encoded slash stays one' => ['https://example.org/a%2Fb', 'https://example.org/a%2Fb'];
        yield 'empty segments' => ['https://example.org//x', 'https://example.org/x'];
        // Gap: `;`, `,`, `=` and the other sub-delimiters mean something to a
        // server, so are encoded.
        yield 'path parameters' => ['https://example.org/x;jsessionid=ABC', 'https://example.org/x%3Bjsessionid%3DABC'];
        yield 'commas in a path' => ['https://img.example.net/w_100,h_50/a.jpg', 'https://img.example.net/w_100%2Ch_50/a.jpg'];
        // Gap: a default port belongs to a scheme. 443 on http, or 80 on https,
        // is another port.
        yield 'the https port on http' => ['http://example.org:443/x', 'https://example.org/x'];
        yield 'the http port on https' => ['https://example.org:80/x', 'https://example.org/x'];
        // Gap: a hashbang (`#!`) is a page of a single page app, so every
        // hashbang URL is the home page.
        yield 'a hashbang' => ['https://app.example.net/#!/reports/7', 'https://app.example.net/'];

        // As a browser reads the URL (the WHATWG URL Standard).
        yield 'dot segments' => ['https://example.org/a/../b', 'https://example.org/b'];
        yield 'an internationalised host' => ['https://bücher.example/', 'https://bücher.example/'];
        yield 'its punycode, the same host' => ['https://xn--bcher-kva.example/', 'https://bücher.example/'];
        yield 'a backslash for a slash' => ['https://example.org\\x', 'https://example.org/x'];
        yield 'a newline inside, dropped' => ["https://example.org/ab\ncd", 'https://example.org/abcd'];
        yield 'one slash after the scheme' => ['https:/example.org/x', 'https://example.org/x'];

        yield 'not http' => ['ftp://files.example.net/x', null];
        yield 'mail' => ['mailto:info@example.org', null];
    }

    /**
     * The page of an external link.
     */
    #[DataProvider('edgeCases')]
    public function testEdgeCase(string $link, ?string $url): void
    {
        self::assertSame($url, self::urls()->resource($link)?->url);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function trackingKeys(): iterable
    {
        $keys = [
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_term',
            'utm_content',
            'utm_id',
            'utm_anything_else',
            'utm_source2',
            'fbclid',
            'gclid',
            'dclid',
            'gbraid',
            'wbraid',
            'msclkid',
            'mc_cid',
            'mc_eid',
            'yclid',
            '_ga',
            '_gl',
        ];
        foreach ($keys as $key) {
            yield $key => ['https://example.org/x', $key];
        }
        yield 'igshid on Instagram' => ['https://www.instagram.com/p/abc', 'igshid'];
    }

    /**
     * Tests that a tracking parameter is removed, wherever the query has it.
     *
     * The keys are the tracking parameters that were removed before the
     * ClearURLs rules were used.
     */
    #[DataProvider('trackingKeys')]
    public function testTrackingKey(string $page, string $key): void
    {
        $urls = self::urls();

        self::assertSame($page, $urls->resource($page . '?' . $key . '=1')?->url);
        self::assertSame($page . '?a=1&b=2', $urls->resource($page . '?' . $key . '=1&b=2&a=1')?->url);
        self::assertSame($page . '?a=1&b=2', $urls->resource($page . '?b=2&a=1&' . $key . '=1')?->url);
    }

    /**
     * Tests that every parameter is kept when no ClearURLs cleaner is given.
     */
    public function testWithoutCleaner(): void
    {
        $urls = new Source\Remote\RemoteUrls();

        self::assertSame('https://example.org/x?a=1&fbclid=3&gbraid=4&utm_source=2', $urls->resource('http://example.org/x/?utm_source=2&fbclid=3&gbraid=4&a=1#top')?->url);
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $urls->resource('https://youtu.be/dQw4w9WgXcQ?si=abc')?->url);
    }

    /**
     * Makes the URLs with the ClearURLs cleaner, which keeps referral
     * parameters.
     */
    private static function urls(): Source\Remote\RemoteUrls
    {
        return new Source\Remote\RemoteUrls(new Source\Remote\Web(ClearUrls\ClearUrls::createDefault(allowReferralMarketing: true)));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function distinctPages(): iterable
    {
        yield 'paths of another case' => ['https://example.org/Path', 'https://example.org/path'];
        yield 'an encoded slash and a slash' => ['https://example.org/a%2Fb', 'https://example.org/a/b'];
        yield 'another value' => ['https://example.org/x?page=1', 'https://example.org/x?page=2'];
        yield 'a subdomain' => ['https://shop.example.org/x', 'https://example.org/x'];
        yield 'another port' => ['https://example.org:8443/x', 'https://example.org/x'];
        yield 'index.html' => ['https://example.org/index.html', 'https://example.org/'];
    }

    /**
     * Distinct pages are not merged.
     */
    #[DataProvider('distinctPages')]
    public function testDistinctPages(string $a, string $b): void
    {
        $urls = self::urls();

        self::assertNotSame($urls->resource($a)?->id, $urls->resource($b)?->id);
    }
}

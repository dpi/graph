<?php

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\Remote;

use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every YouTube and Vimeo URL form of a video gives the video and one canonical
 * URL.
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
        yield 'http, www, upper case host, trailing slash' => ['http://WWW.Example.com/a/b/', 'https://example.com/a/b'];
        yield 'home' => ['https://www.example.com', 'https://example.com/'];
        yield 'default port, fragment' => ['https://example.com:443/a#top', 'https://example.com/a'];
        yield 'another port' => ['https://example.com:8443/a', 'https://example.com:8443/a'];
        yield 'tracking dropped, the rest sorted' => ['https://example.com/a?utm_source=x&b=2&fbclid=y&a=1&utm_medium=z&gclid=q', 'https://example.com/a?a=1&b=2'];
        yield 'parameters kept as written' => ['https://example.com/search?q=a%20b&lang=en', 'https://example.com/search?lang=en&q=a%20b'];
        yield 'no scheme' => ['//example.com/a', 'https://example.com/a'];
    }

    #[DataProvider('pages')]
    public function testPage(string $url, string $canonical): void
    {
        $resource = (new Source\Remote\RemoteUrls())->resource($url);

        self::assertNotNull($resource);
        self::assertSame('web', $resource->provider);
        self::assertSame($canonical, $resource->url);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $resource->id);
        self::assertNull((new Source\Remote\RemoteUrls())->providerResource($url), 'No provider knows it');
    }

    public function testId(): void
    {
        $urls = new Source\Remote\RemoteUrls();

        self::assertSame($urls->resource('https://example.com/a?b=1&utm_source=x')?->id, $urls->resource('http://www.example.com/a/?b=1')?->id);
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
}

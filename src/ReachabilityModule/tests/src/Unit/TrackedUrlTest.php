<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Unit;

use Dpi\Graph\Source\Remote\RemoteResource;
use Dpi\Graph\Source\Remote\RemoteUrls;
use Drupal\reachability\Url\TrackedUrl;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the tracked URL of a remote resource.
 */
#[Attributes\CoversClass(TrackedUrl::class)]
#[Attributes\Group('reachability')]
final class TrackedUrlTest extends TestCase {

  /**
   * Tests the URL, hash, host and provider of remote resources.
   *
   * The host is lower case, keeps `www.`, and has no port.
   */
  #[Attributes\DataProvider('providerResource')]
  public function testFromResource(string $link, string $url, string $host, string $provider): void {
    $resource = (new RemoteUrls())->resource($link);
    self::assertNotNull($resource);
    $tracked = TrackedUrl::fromResource($resource);
    self::assertNotNull($tracked);
    self::assertSame($url, $tracked->url);
    self::assertSame(\hash('sha256', $url), $tracked->hash);
    self::assertSame($host, $tracked->host);
    self::assertSame($provider, $tracked->provider);
  }

  /**
   * @return iterable<string, array{string, string, string, string}>
   *   The link as written, the canonical URL, the host and the provider.
   */
  public static function providerResource(): iterable {
    yield 'web' => ['http://WWW.Example.com/foo/?utm_source=x&b=2&a=1#top', 'https://www.example.com/foo?a=1&b=2', 'www.example.com', 'web'];
    yield 'web with a port' => ['https://sub.example.org:8443/bar', 'https://sub.example.org:8443/bar', 'sub.example.org', 'web'];
    yield 'web with an IDN host' => ['https://www.Bücher.example/', 'https://www.bücher.example/', 'www.bücher.example', 'web'];
    yield 'youtube' => ['https://youtu.be/dQw4w9WgXcQ?si=abc', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'www.youtube.com', 'youtube'];
    yield 'vimeo' => ['https://player.vimeo.com/video/76979871', 'https://vimeo.com/76979871', 'vimeo.com', 'vimeo'];
  }

  /**
   * Tests a resource whose URL is not an http or https URL.
   */
  public function testFromResourceNotHttp(): void {
    self::assertNull(TrackedUrl::fromResource(new RemoteResource('web', 'abc', 'mailto:someone@example.com')));
  }

  /**
   * Tests reading a row of the URL table.
   */
  public function testFromRow(): void {
    $tracked = TrackedUrl::fromRow([
      'url' => 'https://example.com/foo',
      'url_hash' => 'abc',
      'host' => 'example.com',
      'provider' => 'web',
      'created' => 1,
    ]);
    self::assertSame('https://example.com/foo', $tracked->url);
    self::assertSame('abc', $tracked->hash);
    self::assertSame('example.com', $tracked->host);
    self::assertSame('web', $tracked->provider);

    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('The URL row has no host.');
    TrackedUrl::fromRow(['url' => 'https://example.com/foo', 'url_hash' => 'abc', 'host' => '', 'provider' => 'web']);
  }

}

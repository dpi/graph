<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Unit;

use Drupal\reachability\Fetch\FetchRedirects;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the URLs that a fetch was redirected to.
 */
#[Attributes\CoversClass(FetchRedirects::class)]
#[Attributes\Group('reachability')]
final class FetchRedirectsTest extends TestCase {

  /**
   * Tests that the stored value reads back as the same URLs, in order, with the last URL as the final URL.
   */
  public function testRoundTrip(): void {
    $redirects = FetchRedirects::of((static function (): \Generator {
      yield 'https://example.com/b';
      yield 'https://example.com/ü?a=1&b=2';
    })());
    self::assertSame('["https://example.com/b","https://example.com/ü?a=1&b=2"]', $redirects->toStored());
    self::assertEquals($redirects, FetchRedirects::fromStored($redirects->toStored()));
    self::assertSame(['https://example.com/b', 'https://example.com/ü?a=1&b=2'], \iterator_to_array($redirects));
    self::assertCount(2, $redirects);
    self::assertFalse($redirects->isEmpty());
    self::assertSame('https://example.com/ü?a=1&b=2', $redirects->finalUrl());
  }

  /**
   * Tests that a fetch without a redirect has no final URL, and stores NULL.
   */
  public function testNone(): void {
    foreach ([FetchRedirects::none(), FetchRedirects::of([]), FetchRedirects::fromStored(NULL)] as $redirects) {
      self::assertTrue($redirects->isEmpty());
      self::assertCount(0, $redirects);
      self::assertNull($redirects->finalUrl());
      self::assertNull($redirects->toStored());
    }
  }

  /**
   * Tests that a stored value that is not a JSON list of text gives no redirects.
   */
  #[Attributes\TestWith([''])]
  #[Attributes\TestWith(['not json'])]
  #[Attributes\TestWith(['"https://example.com/b"'])]
  #[Attributes\TestWith(['{"a":"https://example.com/b"}'])]
  #[Attributes\TestWith(['null'])]
  #[Attributes\TestWith(['[]'])]
  #[Attributes\TestWith(['[1, null, ["https://example.com/b"]]'])]
  public function testInvalidStored(string $stored): void {
    self::assertTrue(FetchRedirects::fromStored($stored)->isEmpty());
  }

  /**
   * Tests that an entry of a stored list that is not text is skipped, and the order of the other entries is kept.
   */
  public function testMixedStored(): void {
    $redirects = FetchRedirects::fromStored('[1, "https://example.com/b", null, "https://example.com/c"]');
    self::assertSame(['https://example.com/b', 'https://example.com/c'], \iterator_to_array($redirects));
    self::assertSame('https://example.com/c', $redirects->finalUrl());
  }

}

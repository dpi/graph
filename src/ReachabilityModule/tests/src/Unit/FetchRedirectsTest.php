<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Unit;

use Drupal\reachability\Fetch\FetchRedirect;
use Drupal\reachability\Fetch\FetchRedirects;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the redirects that a fetch followed.
 */
#[Attributes\CoversClass(FetchRedirect::class)]
#[Attributes\CoversClass(FetchRedirects::class)]
#[Attributes\Group('reachability')]
final class FetchRedirectsTest extends TestCase {

  /**
   * Tests that the stored value reads back as the same redirects, in order, with the last URL as the final URL.
   *
   * The first redirect has a status and a time. The second redirect has neither, so the stored value has only the
   * URL of the second redirect. The time is stored to the millisecond.
   */
  public function testRoundTrip(): void {
    $time = \DateTimeImmutable::createFromTimestamp(1767225600.25);
    $redirects = FetchRedirects::of((static function () use ($time): \Generator {
      yield FetchRedirect::of('https://example.com/b', 301, $time);
      yield FetchRedirect::of('https://example.com/ü?a=1&b=2');
    })());
    self::assertSame('[{"url":"https://example.com/b","status":301,"time":1767225600250},{"url":"https://example.com/ü?a=1&b=2"}]', $redirects->toStored());
    self::assertEquals($redirects, FetchRedirects::fromStored($redirects->toStored()));
    $read = \iterator_to_array(FetchRedirects::fromStored($redirects->toStored()));
    self::assertSame(['https://example.com/b', 'https://example.com/ü?a=1&b=2'], \array_column($read, 'url'));
    self::assertSame([301, NULL], \array_column($read, 'status'));
    self::assertEquals([$time, NULL], [$read[0]->time, $read[1]->time]);
    self::assertSame('2026-01-01T00:00:00.250', $read[0]->time?->format('Y-m-d\TH:i:s.v'));
    self::assertEquals(FetchRedirect::of('https://example.com/ü?a=1&b=2'), $redirects->last());
    // The microseconds of a time are not stored.
    $micro = FetchRedirect::of('https://example.com/b', 301, \DateTimeImmutable::createFromFormat('U.u', '1767225600.250999') ?: NULL);
    self::assertSame(1767225600250, $micro->toStored()['time'] ?? NULL);
    // A time before 1970 is not stored.
    self::assertSame(['url' => 'https://example.com/b'], FetchRedirect::of('https://example.com/b', time: \DateTimeImmutable::createFromTimestamp(-1))->toStored());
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
      self::assertNull($redirects->last());
      self::assertNull($redirects->toStored());
    }
  }

  /**
   * Tests that a stored value that is not a JSON list of redirects gives no redirects.
   */
  #[Attributes\TestWith([''])]
  #[Attributes\TestWith(['not json'])]
  #[Attributes\TestWith(['"https://example.com/b"'])]
  #[Attributes\TestWith(['{"a":"https://example.com/b"}'])]
  #[Attributes\TestWith(['null'])]
  #[Attributes\TestWith(['[]'])]
  #[Attributes\TestWith(['[1, null, ["https://example.com/b"], {"status":301}, {"url":1}]'])]
  public function testInvalidStored(string $stored): void {
    self::assertTrue(FetchRedirects::fromStored($stored)->isEmpty());
  }

  /**
   * Tests that an entry of a stored list without a URL is skipped, and the order of the other entries is kept.
   *
   * An entry that is text is the URL of a redirect without a status and a time.
   */
  public function testMixedStored(): void {
    $redirects = FetchRedirects::fromStored('[1, "https://example.com/b", null, {"url":"https://example.com/c","status":302}]');
    self::assertEquals([FetchRedirect::of('https://example.com/b'), FetchRedirect::of('https://example.com/c', 302)], \iterator_to_array($redirects));
    self::assertSame('https://example.com/c', $redirects->finalUrl());
  }

  /**
   * Tests that a stored status or time that is not valid is read as NULL, and the redirect keeps the URL.
   */
  #[Attributes\TestWith(['{"url":"https://example.com/b","status":"301","time":"1767225600000"}'])]
  #[Attributes\TestWith(['{"url":"https://example.com/b","time":-1}'])]
  #[Attributes\TestWith(['{"url":"https://example.com/b","status":99,"time":1.5}'])]
  #[Attributes\TestWith(['{"url":"https://example.com/b","status":600,"time":null}'])]
  public function testInvalidMetadata(string $stored): void {
    self::assertEquals([FetchRedirect::of('https://example.com/b')], \iterator_to_array(FetchRedirects::fromStored('[' . $stored . ']')));
  }

}

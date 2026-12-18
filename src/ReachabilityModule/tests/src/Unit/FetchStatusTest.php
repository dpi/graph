<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Unit;

use Drupal\reachability\Report\FetchStatus;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the classes of the last fetch status of a URL.
 */
#[Attributes\CoversClass(FetchStatus::class)]
#[Attributes\Group('reachability')]
final class FetchStatusTest extends TestCase {

  /**
   * Tests the class, colour and range of each status.
   *
   * @phpstan-param array{int, int}|null $range
   */
  #[Attributes\TestWith([NULL, FetchStatus::NotFetched, 'neutral', NULL])]
  #[Attributes\TestWith([0, FetchStatus::NoResponse, 'error', NULL])]
  #[Attributes\TestWith([101, FetchStatus::Informational, 'info', [100, 199]])]
  #[Attributes\TestWith([204, FetchStatus::Success, 'success', [200, 299]])]
  #[Attributes\TestWith([301, FetchStatus::Redirect, 'info', [300, 399]])]
  #[Attributes\TestWith([404, FetchStatus::ClientError, 'warning', [400, 499]])]
  #[Attributes\TestWith([503, FetchStatus::ServerError, 'error', [500, 599]])]
  public function testOf(?int $status, FetchStatus $class, string $tone, ?array $range): void {
    self::assertSame($class, FetchStatus::of($status));
    self::assertSame($tone, $class->tone());
    self::assertSame($range, $class->range());
    self::assertNotSame('', $class->label()->getUntranslatedString());
  }

  /**
   * Tests the order of the classes from the worst: no response or a server error, then a client error, a redirect, not
   * fetched, and a success.
   */
  public function testSeverity(): void {
    $classes = FetchStatus::cases();
    \usort($classes, static fn(FetchStatus $a, FetchStatus $b): int => $b->severity() <=> $a->severity());
    $tones = \array_values(\array_unique(\array_map(static fn(FetchStatus $class): string => $class->tone(), $classes)));
    self::assertSame(['error', 'warning', 'info', 'neutral', 'success'], $tones);
  }

}

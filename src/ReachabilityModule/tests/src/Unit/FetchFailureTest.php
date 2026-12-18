<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Unit;

use Drupal\reachability\Fetch\Fetcher\FetchFailure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\InvalidArgumentException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\TooManyRedirectsException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

#[Attributes\CoversClass(FetchFailure::class)]
#[Attributes\Group('reachability')]
final class FetchFailureTest extends TestCase {

  #[Attributes\TestWith([6, 'The host name does not resolve.'])]
  #[Attributes\TestWith([7, 'The host refused the connection, or cannot be reached.'])]
  #[Attributes\TestWith([35, 'The secure connection failed, such as a certificate that is not valid.'])]
  #[Attributes\TestWith([60, 'The secure connection failed, such as a certificate that is not valid.'])]
  #[Attributes\TestWith([3, 'The URL is not valid.'])]
  #[Attributes\TestWith([56, 'The connection closed before the response was complete.'])]
  #[Attributes\TestWith([999, 'The connection to the host failed.'])]
  #[Attributes\TestWith([NULL, 'The connection to the host failed.'])]
  public function testCurlError(?int $curlError, string $error): void {
    self::assertSame($error, FetchFailure::describe(new ConnectException('A message of the handler', self::request()), $curlError));
  }

  public function testByClass(): void {
    $request = self::request();
    self::assertSame('Too many redirects: more than 10.', FetchFailure::describe(new TooManyRedirectsException('Will not follow more than 10 redirects', $request, new Response(301))));
    self::assertSame('The URL is not valid.', FetchFailure::describe(new InvalidArgumentException('Unable to parse URI')));
    self::assertSame('The request failed.', FetchFailure::describe(new RequestException('The scheme \'ftp\' is not supported.', $request)));
    self::assertSame('The request failed.', FetchFailure::describe(new \RuntimeException('Broken')));
  }

  /**
   * Tests the exceptions of Guzzle 8, which Guzzle 7 does not have.
   *
   * The classes are named as strings, so the test loads, and is analysed, with Guzzle 7.
   */
  #[Attributes\TestWith(['GuzzleHttp\\Exception\\ConnectTimeoutException', 28, 'The connection to the host timed out.'])]
  #[Attributes\TestWith(['GuzzleHttp\\Exception\\NetworkTimeoutException', 28, 'The response timed out.'])]
  #[Attributes\TestWith(['GuzzleHttp\\Exception\\NetworkException', NULL, 'The connection closed before the response was complete.'])]
  public function testGuzzle8Class(string $class, ?int $curlError, string $error): void {
    if (!\is_a($class, \Throwable::class, TRUE)) {
      self::markTestSkipped(\sprintf('Guzzle 7 has no %s.', $class));
    }
    $e = (new \ReflectionClass($class))->newInstance('A message of the handler', self::request());
    self::assertSame($error, FetchFailure::describe($e, $curlError));
  }

  private static function request(): Request {
    return new Request('GET', 'https://example.org/');
  }

}

<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use GuzzleHttp\TransferStats;
use Psr\Http\Message\ResponseInterface;

/**
 * The HTTP request of a fetch of either kind: the timeouts, how many redirects are followed, and why a request failed.
 *
 * @internal
 */
final class FetchRequest {

  /**
   * How long a fetch waits for a response, in seconds.
   */
  public const TIMEOUT = 30;

  /**
   * How long a fetch waits to connect, in seconds.
   */
  public const CONNECT_TIMEOUT = 10;

  /**
   * How many redirects a fetch follows.
   */
  public const MAX_REDIRECTS = 10;

  private function __construct() {
  }

  /**
   * Sends the request of a fetch, and gets the last response, after redirects.
   *
   * The $method is an HTTP method, such as GET or HEAD. With $headersOnly, the transfer ends once the headers of the
   * last response are read, and the body of the response is empty.
   *
   * @phpstan-param array<string, string> $headers
   *
   * @throws \Drupal\reachability\Fetch\Fetcher\FetchFailedException
   *   When there is no response.
   */
  public static function send(
    ClientInterface $httpClient,
    string $url,
    string $method = 'GET',
    array $headers = [],
    bool $headersOnly = FALSE,
  ): ResponseInterface {
    $curlError = NULL;
    $last = NULL;
    $options = [
      RequestOptions::TIMEOUT => self::TIMEOUT,
      RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
      RequestOptions::ALLOW_REDIRECTS => ['max' => self::MAX_REDIRECTS],
      RequestOptions::HTTP_ERRORS => FALSE,
      RequestOptions::HEADERS => $headers,
      RequestOptions::ON_STATS => static function (TransferStats $stats) use (&$curlError): void {
        $error = $stats->getHandlerErrorData();
        if (\is_int($error) && $error !== 0) {
          $curlError = $error;
        }
      },
    ];
    if ($headersOnly) {
      // The redirect middleware follows a 3xx response with a Location header after the handler ends, so the
      // transfer of a redirect is not ended.
      $options[RequestOptions::ON_HEADERS] = static function (ResponseInterface $response) use (&$last): void {
        if (\intdiv($response->getStatusCode(), 100) === 3 && $response->hasHeader('Location')) {
          return;
        }
        $last = $response;
        throw new \RuntimeException('The headers are read.');
      };
    }

    try {
      return $httpClient->request(method: $method, uri: $url, options: $options);
    }
    catch (GuzzleException | \InvalidArgumentException $e) {
      // The transfer ended once the headers were read.
      if ($last instanceof ResponseInterface) {
        return $last;
      }
      throw FetchFailedException::of($e, FetchFailure::describe($e, $curlError));
    }
  }

}

<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\reachability\Fetch\FetchRedirect;
use Drupal\reachability\Fetch\FetchRedirects;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use GuzzleHttp\TransferStats;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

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
   * Sends the request of a fetch, and gets the last response, after redirects, with each redirect.
   *
   * The $method is an HTTP method, such as GET or HEAD. With $headersOnly, the transfer ends once the headers of the
   * last response are read, and the body of the response is empty. Each redirect has the URL that the redirect led to
   * and the status of the response that sent the redirect. Each redirect also has the time of that response, to the
   * millisecond, when $time is given.
   *
   * @phpstan-param array<string, string> $headers
   *
   * @throws \Drupal\reachability\Fetch\Fetcher\FetchFailedException
   *   When there is no response. The exception has the redirects that the request followed before the failure.
   */
  public static function send(
    ClientInterface $httpClient,
    string $url,
    string $method = 'GET',
    array $headers = [],
    bool $headersOnly = FALSE,
    ?TimeInterface $time = NULL,
  ): FetchResponse {
    $curlError = NULL;
    $last = NULL;
    $redirects = [];
    $options = [
      RequestOptions::TIMEOUT => self::TIMEOUT,
      RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
      RequestOptions::ALLOW_REDIRECTS => [
        'max' => self::MAX_REDIRECTS,
        // The redirect middleware calls the callback before the middleware follows a redirect. $response is the
        // response that sent the redirect, and $uri is the URL of the next request. The `track_redirects` option is
        // not used, because the middleware adds the URLs to the last response, and a transfer that ends at the headers
        // never gives the last response to the middleware.
        'on_redirect' => static function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) use (&$redirects, $time): void {
          $redirects[] = FetchRedirect::of(
            url: (string) $uri,
            status: \clamp($response->getStatusCode(), 100, 599),
            time: $time === NULL ? NULL : \DateTimeImmutable::createFromTimestamp($time->getCurrentMicroTime()),
          );
        },
      ],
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
      $response = $httpClient->request(method: $method, uri: $url, options: $options);
    }
    catch (GuzzleException | \InvalidArgumentException $e) {
      // The transfer ended once the headers were read.
      if ($last instanceof ResponseInterface) {
        return FetchResponse::of($last, FetchRedirects::of($redirects));
      }
      throw FetchFailedException::of($e, FetchFailure::describe($e, $curlError), FetchRedirects::of($redirects));
    }

    return FetchResponse::of($response, FetchRedirects::of($redirects));
  }

}

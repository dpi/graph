<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\reachability\Fetch\FetchResult;
use GuzzleHttp\ClientInterface;

/**
 * Fetches the page of a link and gets the HTTP status of the response.
 *
 * - A GET request, as some sites answer HEAD requests wrongly.
 * - Only the headers are read: the transfer ends once the headers of the last
 *   response are read, so the body is never downloaded.
 * - Redirects are followed, so the status is of the last response. Each
 *   redirect is recorded with the URL that the redirect led to, and the
 *   status and the time of the response that sent the redirect. A fetch that
 *   fails after a redirect records the redirects that the fetch followed.
 * - A request that fails, or a URL the HTTP client rejects, is a fetch
 *   without a response, not an exception.
 *
 * @internal
 */
final readonly class LinkFetcher {

  public function __construct(
    private ClientInterface $httpClient,
    private TimeInterface $time,
  ) {
  }

  public function fetch(string $url): FetchResult {
    try {
      $response = FetchRequest::send($this->httpClient, $url, method: 'GET', headersOnly: TRUE, time: $this->time);
    }
    catch (FetchFailedException $e) {
      return FetchResult::threw($e);
    }

    return FetchResult::response(
      status: \clamp($response->response->getStatusCode(), 0, 599),
      redirects: $response->redirects,
    );
  }

}

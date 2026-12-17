<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Drupal\reachability\Fetch\FetchResult;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

/**
 * Fetches the page of a link and gets the HTTP status of the response.
 *
 * - A GET request, as some sites answer HEAD requests wrongly.
 * - Only the headers are read: the body is streamed, and closed unread.
 * - Redirects are followed, so the status is of the last response.
 * - A request that fails, or a URL the HTTP client rejects, is a fetch
 *   without a response, not an exception.
 *
 * @internal
 */
final readonly class LinkFetcher {

  public function __construct(
    private ClientInterface $httpClient,
  ) {
  }

  public function fetch(string $url): FetchResult {
    try {
      $response = $this->httpClient->request(
        method: 'GET',
        uri: $url,
        options: [
          RequestOptions::TIMEOUT => FetchRequest::TIMEOUT,
          RequestOptions::CONNECT_TIMEOUT => FetchRequest::CONNECT_TIMEOUT,
          RequestOptions::ALLOW_REDIRECTS => ['max' => FetchRequest::MAX_REDIRECTS],
          RequestOptions::HTTP_ERRORS => FALSE,
          RequestOptions::STREAM => TRUE,
        ],
      );
    }
    catch (GuzzleException | \InvalidArgumentException $e) {
      return FetchResult::failed($e->getMessage());
    }
    $response->getBody()->close();

    return FetchResult::response(status: \clamp($response->getStatusCode(), 0, 599));
  }

}

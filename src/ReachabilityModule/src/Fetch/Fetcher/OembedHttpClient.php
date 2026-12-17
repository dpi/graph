<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Embera\Http\HttpClientInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;

/**
 * Makes the oEmbed requests of Embera with the Drupal HTTP client.
 *
 * - The timeouts and redirects of a fetch of a link (FetchRequest).
 * - A response other than 2xx throws OembedStatusException, with the status.
 * - A request that fails throws the exception of the HTTP client.
 *
 * @internal
 */
final class OembedHttpClient implements HttpClientInterface {

  public function __construct(
    private readonly ClientInterface $httpClient,
  ) {
  }

  /**
   * @phpstan-param array<mixed> $config
   */
  public function setConfig(array $config = []): void {
  }

  /**
   * @phpstan-param string $url
   * @phpstan-param array<mixed> $params
   *
   * @throws \Drupal\reachability\Fetch\Fetcher\OembedStatusException
   *   When the status of the response is not 2xx.
   * @throws \GuzzleHttp\Exception\GuzzleException
   *   When the request fails.
   */
  public function fetch($url, array $params = []): string {
    $response = $this->httpClient->request(
      method: 'GET',
      uri: $url,
      options: [
        RequestOptions::TIMEOUT => FetchRequest::TIMEOUT,
        RequestOptions::CONNECT_TIMEOUT => FetchRequest::CONNECT_TIMEOUT,
        RequestOptions::ALLOW_REDIRECTS => ['max' => FetchRequest::MAX_REDIRECTS],
        RequestOptions::HTTP_ERRORS => FALSE,
        RequestOptions::HEADERS => ['Accept' => 'application/json'],
      ],
    );
    $status = $response->getStatusCode();
    if ($status < 200 || $status >= 300) {
      throw OembedStatusException::of(\clamp($status, 0, 599));
    }

    return (string) $response->getBody();
  }

}

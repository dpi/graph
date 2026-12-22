<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Embera\Http\HttpClientInterface;
use GuzzleHttp\ClientInterface;

/**
 * Makes the oEmbed requests of Embera with the Drupal HTTP client.
 *
 * - The timeouts and redirects of a fetch of a link (FetchRequest).
 * - A response other than 2xx throws OembedStatusException, with the status.
 * - A request that fails throws FetchFailedException, with why there was no
 *   response.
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
   * @throws \Drupal\reachability\Fetch\Fetcher\FetchFailedException
   *   When there is no response.
   */
  public function fetch($url, array $params = []): string {
    $response = FetchRequest::send($this->httpClient, $url, headers: ['Accept' => 'application/json'])->response;
    $status = $response->getStatusCode();
    if ($status < 200 || $status >= 300) {
      throw OembedStatusException::of(\clamp($status, 0, 599));
    }

    return (string) $response->getBody();
  }

}

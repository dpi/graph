<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Drupal\reachability\Fetch\FetchResult;
use Embera\Embera;
use Embera\Http\OembedClient;
use Embera\ProviderCollection\DefaultProviderCollection;

/**
 * Fetches the oEmbed response of a remote media URL, with Embera, and gets the HTTP status of the response.
 *
 * - Embera finds the oEmbed provider of the URL, such as YouTube, and builds
 *   the request to the provider's oEmbed endpoint. The request is made by the
 *   Drupal HTTP client (OembedHttpClient).
 * - The status is of the oEmbed endpoint, not of the page of the URL: a
 *   removed or private video answers 404 or 401 there.
 * - Embera's fake responses are disabled, so a URL is never reachable without
 *   a response from the endpoint.
 * - A URL without a provider, a request that fails, or a 2xx response that is
 *   not an oEmbed object is a fetch without a response, not an exception.
 * - The result has no redirects. A redirect of the request is a redirect of
 *   the oEmbed endpoint, not of the URL.
 *
 * @internal
 */
final readonly class MediaFetcher {

  private const CONFIG = [
    'fake_responses' => Embera::DISABLE_FAKE_RESPONSES,
  ];

  public function __construct(
    private OembedHttpClient $httpClient,
  ) {
  }

  /**
   * Fetches the oEmbed response of a URL.
   *
   * @param string $url
   *   The URL of the remote media, such as a YouTube video.
   */
  public function fetch(string $url): FetchResult {
    $provider = (new DefaultProviderCollection(self::CONFIG))->findProviders([$url])[$url] ?? NULL;
    if ($provider === NULL) {
      return FetchResult::failed('No oEmbed provider matches the URL.');
    }

    try {
      $response = (new OembedClient(self::CONFIG, $this->httpClient))->getResponseFrom($provider);
    }
    catch (OembedStatusException $e) {
      return FetchResult::response($e->status);
    }
    catch (FetchFailedException $e) {
      return FetchResult::failed($e->getMessage(), $e->getPrevious()?->getMessage());
    }
    catch (\InvalidArgumentException $e) {
      return FetchResult::threw($e);
    }

    return isset($response['type'])
      ? FetchResult::response(200)
      : FetchResult::failed('The oEmbed response is not an oEmbed object.');
  }

}

<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Drupal\reachability\Fetch\FetchRedirects;
use Psr\Http\Message\ResponseInterface;

/**
 * The last response of a fetch request, and the redirects that the request followed.
 *
 * @internal
 */
final readonly class FetchResponse {

  private function __construct(
    public ResponseInterface $response,
    public FetchRedirects $redirects,
  ) {
  }

  public static function of(ResponseInterface $response, FetchRedirects $redirects): self {
    return new self(
      response: $response,
      redirects: $redirects,
    );
  }

}

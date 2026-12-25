<?php

declare(strict_types=1);

namespace Drupal\graph_dev\UrlEmbed;

use Drupal\url_embed\UrlEmbed as UrlEmbedBase;
use Embed\Extractor;

/**
 * The URL Embed service, with a placeholder of the dev site in place of a request to the URL.
 *
 * The site build, locally and in CI, makes no request to the site of an embedded URL.
 */
final class UrlEmbed extends UrlEmbedBase {

  /**
   * @phpstan-param array<string, mixed> $config
   */
  public function getEmbed(string $url, array $config = []): Extractor {
    return new PlaceholderExtractor($url);
  }

}

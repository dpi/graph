<?php

declare(strict_types=1);

namespace Drupal\graph_dev\UrlEmbed;

use Drupal\Component\Utility\Html;
use Embed\EmbedCode;
use Embed\Extractor;

/**
 * Makes up the embed code of a URL for the dev site.
 *
 * The embed code is a placeholder with the URL. The other values of an Extractor are not set, because each value
 * comes from a request to the URL.
 */
final class PlaceholderExtractor extends Extractor {

  /**
   * Builds the extractor without the parent constructor, which needs a response of the URL.
   */
  public function __construct(
    private readonly string $embedUrl,
  ) {
  }

  /**
   * Gets the embed code for `code`, and NULL for every other value.
   */
  public function __get(string $name): mixed {
    return $name === 'code'
      ? new EmbedCode(\sprintf('<div class="graph-dev-url-embed" data-url="%1$s"><p>%1$s</p><p>An embedded URL, a placeholder of the dev site</p></div>', Html::escape($this->embedUrl)), 640, 360)
      : NULL;
  }

}
